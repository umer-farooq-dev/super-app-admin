<?php

namespace App\Http\Controllers;

use App\Rules\EmailAddress;
use App\Rules\StrongPassword;
 use App\Models\Module;
use App\Services\Auth\RecaptchaService;
use App\Services\System\BusinessSettingService;
use App\Services\System\DataSettingService;
use App\Services\Customer\PhoneVerificationService;
use App\Services\Vendor\VendorEmployeeService;
use App\Services\Vendor\VendorService;
use App\Services\Admin\AdminService;
use App\Services\Vendor\VendorApprovalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Services\System\MaintenanceModeService;
use App\Services\Auth\PasswordResetService;
use App\Services\Vendor\PanelStoreService;
use App\Navigation\VendorNav;
use App\Support\Vendor\StoreContext;
use Illuminate\Support\Carbon;
 use Illuminate\Support\Facades\DB;
 use Gregwar\Captcha\CaptchaBuilder;
use Illuminate\Support\Facades\App;
use App\Http\Controllers\Controller;
use App\Mail\AdminPasswordResetMail;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Support\Facades\Crypt;
use App\Mail\PasswordResetRequestMail;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use App\Jobs\Notification\SendMailNotification;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\Sms;
use Illuminate\Support\Facades\Log;

class LoginController extends Controller
{

    public function __construct()
    {
        // The two captcha utilities are exempt alongside logout: they are stateless helpers the
        // captcha partial calls from whatever page it sits on -- including the public contact
        // form, which a signed-in admin can perfectly well be looking at. Behind `guest` they
        // answer such a visitor with a redirect to the dashboard, and the page's JSON parse of
        // that redirect fails silently.
        $this->middleware('guest:admin,vendor', [
            'except' => ['logout', 'reloadCaptcha', 'recaptchaPreflight'],
        ]);
    }

    public function login($login_url)
    {
        $language = app(BusinessSettingService::class)->firstRowByKey('system_language');
        if ($language) {
            foreach (json_decode($language->value, true) as $key => $data) {
                if ($data['default']) {
                    $lang = $data['code'];
                    $direction = $data['direction'];
                }
            }
        }
        $data = app(DataSettingService::class)->loginUrlSettings();

        $loginTypes = [
            'admin' => 'admin_login_url',
            'admin_employee' => 'admin_employee_login_url',
            'vendor' => 'store_login_url',
            'vendor_employee' => 'store_employee_login_url'
        ];
        $siteDirections = [
            'admin' => session()?->get('site_direction') ?? $direction ?? 'ltr',
            'admin_employee' => session()?->get('site_direction') ?? $direction ?? 'ltr',
            'vendor' => session()?->get('vendor_site_direction') ?? $direction ?? 'ltr',
            'vendor_employee' => session()?->get('vendor_site_direction') ?? $direction ?? 'ltr'
        ];
        $locals = [
            'admin' => session()?->get('local') ?? $lang ?? 'en',
            'admin_employee' => session()?->get('local') ?? $lang ?? 'en',
            'vendor' => session()?->get('vendor_local') ?? $lang ?? 'en',
            'vendor_employee' => session()?->get('vendor_local') ?? $lang ?? 'en'
        ];
        $role = null;

        $user_type = array_search($login_url, $data);
        abort_if(!$user_type, 404);
        $role = array_search($user_type, $loginTypes, true);

        abort_if($role == null, 404);

        if (in_array($role, ['vendor', 'vendor_employee']) && app(MaintenanceModeService::class)->vendorPanelActive()) {
            return to_route('maintenance_mode');
        }

        $site_direction = $siteDirections[$role];
        $locale = $locals[$role];
        App::setLocale($locale);
        $custome_recaptcha = new CaptchaBuilder;
        $custome_recaptcha->build();
        Session::put('six_captcha', $custome_recaptcha->getPhrase());
        $email = null;
        $password = null;
        if (Cookie::has('p_token') && Cookie::has('e_token') && Cookie::has('role') && Cookie::get('role') == $role) {
            $email = Crypt::decryptString(Cookie::get('e_token'));
            $password = Crypt::decryptString(Cookie::get('p_token'));
        }

        $captcha = app(RecaptchaService::class)->viewData($custome_recaptcha);

        return view('auth.login', compact('captcha', 'email', 'password', 'role', 'site_direction', 'locale'));
    }

    public function login_attemp($role, $email, $password, $ip, $remember = false)
    {
        $auth = ($role == 'admin_employee' ? 'admin' : $role);
        if (auth($auth)->attempt(['email' => $email, 'password' => $password], $remember)) {
            $user = auth($auth)->user();
            $newToken = $user?->login_remember_token ?? Str::random(60);
            $user->login_remember_token = $newToken;
            $user->save();
            session(['login_remember_token' => $newToken]);
            if ($remember) {
                Cookie::queue('role', $role, 120);
                Cookie::queue('e_token', Crypt::encryptString($email), 120);
                Cookie::queue('p_token', Crypt::encryptString($password), 120);
            }
            if ($auth == 'admin') {
                RateLimiter::clear('login-attempts:' . $ip);
                return 'admin';
            } else {
                RateLimiter::clear('login-attempts:' . $ip);
                return 'vendor';
            }
        }
        return false;
    }


    public function submit(Request $request)
    {
        $request->validate([
            'email' => EmailAddress::rules(),
            'password' => 'required|min:6',
            'role' => 'required'
        ]);

        // One gate for every captcha-bearing form; see RecaptchaService::guard().
        if ($captchaError = app(RecaptchaService::class)->guard($request)) {
            Toastr::error($captchaError);
            return back()->withInput($request->only('email', 'remember'));
        }

        $ip = $request->ip();
        $key = 'login-attempts:' . $ip;
        $maxAttempts = 5;
        $decayMinutes = 2;

        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            $seconds = RateLimiter::availableIn($key);
            $time = $seconds > 60
                ? ceil($seconds / 60) . ' minutes'
                : $seconds . ' seconds';

            return redirect()->back()
                ->withInput($request->only('email', 'remember'))
                ->withErrors(['Too many login attempts. Try again in ' . $time . '.']);
        }


        if ($request->role == 'admin_employee') {
            $data = app(AdminService::class)->superAdminEmailExists($request->email);
            if ($data) {
                RateLimiter::hit($key, $decayMinutes * 60);
                return redirect()->back()->withInput($request->only('email', 'remember'))
                    ->withErrors(['Email does not match.']);
            }
        }
        elseif ($request->role == 'admin') {
            $data = app(AdminService::class)->superAdminEmailExists($request->email);
            if (!$data) {
                RateLimiter::hit($key, $decayMinutes * 60);
                return redirect()->back()->withInput($request->only('email', 'remember'))
                    ->withErrors(['Email does not match.']);
            }
        }
        elseif ($request->role == 'vendor') {
            $vendor = app(VendorService::class)->firstByEmail($request->email);
            if ($vendor) {
                // The store the panel will open on — the vendor's first approved one.
                $approval = app(VendorApprovalService::class);
                $loginStore = $approval->loginStore($vendor);

                if($loginStore?->module?->module_type == 'rental'){
                    if(!addon_published_status('Rental')){
                        return redirect()->back()->withInput($request->only('email', 'remember'))
                        ->withErrors([translate('messages.Rental module is not available')]);
                    }
                }
                // A store still waiting for its plan is finished from the Business level now, not
                // on a payment page in front of the login.
                $refusal = $approval->loginRefusal($vendor, $loginStore, storeRequired: false);
                if ($refusal !== null) {
                    return redirect()->back()->withInput($request->only('email', 'remember'))
                        ->withErrors([$refusal]);
                }
            }else{
                RateLimiter::hit($key, $decayMinutes * 60);
                return redirect()->back()->withInput($request->only('email', 'remember'))
                ->withErrors(['Email does not match.']);
            }
        } elseif ($request->role == 'vendor_employee') {
            $employee = app(VendorEmployeeService::class)->findByEmailForLogin($request->email);
            if (!$employee) {
                RateLimiter::hit($key, $decayMinutes * 60);
                return redirect()->back()->withInput($request->only('email', 'remember'))
                    ->withErrors(['Email does not match.']);
            }

            if ($employee->store?->module?->module_type === 'rental' && !addon_published_status('Rental')) {
                return redirect()->back()->withInput($request->only('email', 'remember'))
                    ->withErrors([translate('messages.Rental module is not available')]);
            }

            // Employees are vendor-wide: store_id is only their default landing store. One
            // inactive, pending or unsubscribed store must not lock them out of every other
            // store the vendor owns. Apply the same account-level gate as the owner login and
            // let VendorMiddleware/StoreContext gate whichever store they open afterwards.
            $approval = app(VendorApprovalService::class);
            $vendor = $employee->vendor;
            $refusal = $vendor
                ? $approval->loginRefusal($vendor, $approval->loginStore($vendor), storeRequired: false)
                : 'Email does not match.';

            if ($refusal !== null) {
                return redirect()->back()->withInput($request->only('email', 'remember'))
                    ->withErrors([$refusal]);
            }
        }

        $data = $this->login_attemp($request->role, $request->email, $request->password, $request->ip(), $request->remember);

        if($request->remember){
            $forgetCookies = [];
        }else{
            $forgetCookies = [
                Cookie::forget('role'),
                Cookie::forget('e_token'),
                Cookie::forget('p_token'),
            ];
        }


        if ($data == 'admin') {
            $admin = auth('admin')->user();
            $admin->is_logged_in = 1;
            $admin->save();
            $modules = Module::Active()->get();
            if (isset($modules) && ($modules->count() > 0)) {

                return redirect(app(AdminService::class)->landingUrl() ?? route('admin.dashboard'))->withCookies($forgetCookies);
            }
            return redirect()->route('admin.business-settings.business-setup')->withCookies($forgetCookies);
        }
        if ($data == 'vendor') {
            if ($request->role === 'vendor_employee') {
                $employee = app(VendorEmployeeService::class)->findByEmail($request->email);
                $employee->is_logged_in = 1;
                $employee->save();
            }
            // A login always opens at the Business level (all stores), not on one store. An
            // employee without that level keeps the store landing below.
            StoreContext::forget();
            if (StoreContext::selectBusiness() && $businessLanding = VendorNav::businessLandingUrl()) {
                return redirect($businessLanding)->withCookies($forgetCookies);
            }
            $employee_landing = VendorNav::landingUrl();
            if ($employee_landing) {
                return redirect($employee_landing)->withCookies($forgetCookies);
            }
            if(app(PanelStoreService::class)->storeData()?->module_type == 'rental' && addon_published_status('Rental')){
                return redirect()->route('vendor.providerDashboard')->withCookies($forgetCookies);
            }
            if(app(PanelStoreService::class)->storeData()?->module_type == 'service' && addon_published_status('Service')){
                return redirect()->route('vendor.service.dashboard')->withCookies($forgetCookies);
            }
            return redirect()->route('vendor.dashboard')->withCookies($forgetCookies);
        }
        RateLimiter::hit($key, $decayMinutes * 60);
        return redirect()->back()->withInput($request->only('email', 'remember'))
            ->withErrors(['Password does not match.']);
    }

    /**
     * Settles whether this install's reCAPTCHA keys can actually verify, before anyone submits
     * anything. The page calls it on load with a freshly minted token; a configuration verdict
     * is recorded install-wide so every later page render already knows, and this visitor is
     * shown the image captcha straight away rather than a rejection after the fact.
     */
    public function recaptchaPreflight(Request $request): JsonResponse
    {
        $service = app(RecaptchaService::class);

        if (!$service->isEnabled()) {
            return response()->json(['usable' => false]);
        }

        if ($service->verify($request->input('token'), $request->ip()) === RecaptchaService::UNAVAILABLE) {
            $service->fallBackToBuiltIn();

            return response()->json(['usable' => false]);
        }

        $service->markVerified();

        return response()->json(['usable' => true]);
    }

    public function reloadCaptcha()
    {
        $custome_recaptcha = new CaptchaBuilder;
        $custome_recaptcha->build();
        Session::put('six_captcha', $custome_recaptcha->getPhrase());

        $captcha = app(RecaptchaService::class)->viewData($custome_recaptcha);

        // `image` and `prefill` are what the captcha partial swaps in: replacing just the
        // picture leaves the surrounding markup -- and whatever classes the host page styled
        // its inputs with -- exactly as rendered. `view` stays for anything still grafting in
        // a whole block.
        return response()->json([
            'image' => $captcha['image'],
            'prefill' => $captcha['prefill'],
            'view' => view('auth.custom-captcha', compact('captcha'))->render(),
        ], 200);
    }

    public function reset_password_request(Request $request)
    {
        $ip = $request->ip();
        $key = 'admin-reset-password:' . $ip;
        $maxAttempts = 2;
        $decayMinutes = 60;

        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            $seconds = RateLimiter::availableIn($key);
            $time = $seconds > 60 ? ceil($seconds / 60) . ' minutes' : $seconds . ' seconds';
            Toastr::error(translate('Too many reset requests. Try again in') . ' ' . $time . '.');
            return back();
        }
        RateLimiter::hit($key, $decayMinutes * 60);

        $admin = app(AdminService::class)->findSuperAdmin();

        if (isset($admin)) {
            DB::table('password_resets')->where(['email' => $admin['email'], 'created_by' => 'admin'])->delete();
            $token = app(PasswordResetService::class)->newToken();
            DB::table('password_resets')->insert([
                'email' => $admin['email'],
                'token' => $token,
                'created_by' => 'admin',
                'created_at' => now(),
            ]);
            $url = url('/') . '/password-reset?token=' . $token;
            try {
                if (NotificationGate::canSendMail('forget_password_mail_status_admin', 'admin', 'forget_password') && $admin['email']) {
                    SendMailNotification::to($admin?->getRawOriginal('email'), new AdminPasswordResetMail($url, $admin['f_name']));
                    session()->put('log_email_succ', 1);
                } else {
                    Toastr::error(translate('messages.Failed to send mail'));
                }
            } catch (\Throwable $th) {
                Log::error('login_controller.reset_password_request_failed', [
                    'error' => $th->getMessage(),
                    'file' => $th->getFile().':'.$th->getLine(),
                ]);
                Toastr::error(translate('messages.Failed to send mail'));
            }
            return back();
        }
        Toastr::error(translate('messages.credential_doesnt_match'));
        return back();
    }

    public function vendor_reset_password_request(Request $request)
    {
        $request->validate([
            'email' => EmailAddress::rules()
        ]);

        $ip = $request->ip();
        $key = 'vendor-reset-password:' . $ip;
        $maxAttempts = 3;
        $decayMinutes = 60;

        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            $seconds = RateLimiter::availableIn($key);
            $time = $seconds > 60 ? ceil($seconds / 60) . ' minutes' : $seconds . ' seconds';
            Toastr::error(translate('Too many reset requests. Try again in') . ' ' . $time . '.');
            return back();
        }
        RateLimiter::hit($key, $decayMinutes * 60);

        $vendor = app(VendorService::class)->firstByEmail($request['email']);

        if (isset($vendor)) {
            DB::table('password_resets')->where(['email' => $vendor['email'], 'created_by' => 'vendor'])->delete();
            $token = app(PasswordResetService::class)->newToken();
            DB::table('password_resets')->insert([
                'email' => $vendor['email'],
                'token' => $token,
                'created_by' => 'vendor',
                'created_at' => now(),
            ]);
            $url = url('/') . '/password-reset?token=' . $token;

            try {
                if (config('mail.status') && $vendor['email']) {
                    SendMailNotification::to($vendor?->getRawOriginal('email'), new PasswordResetRequestMail($url, $vendor['f_name']));
                    session()->put('log_email_succ', 1);
                } else {
                    Toastr::error(translate('messages.Failed to send mail'));
                }
            } catch (\Throwable $th) {
                Log::error('login_controller.vendor_reset_password_request_failed', [
                    'error' => $th->getMessage(),
                    'file' => $th->getFile().':'.$th->getLine(),
                ]);
                Toastr::error(translate('messages.Failed to send mail'));
            }
            return back();
        }
        Toastr::error(translate('messages.Email does not exists'));
        return back();
    }

    public function reset_password(Request $request)
    {
        $language = app(BusinessSettingService::class)->firstRowByKey('system_language');
        if ($language) {
            foreach (json_decode($language->value, true) as $key => $data) {
                if ($data['default']) {
                    $lang = $data['code'];
                    $direction = $data['direction'];
                }
            }
        }
        $data = DB::table('password_resets')->where(['token' => $request['token']])->first();
        if (!$data || Carbon::parse($data->created_at)->diffInMinutes(Carbon::now()) >= 60) {
            Toastr::error(translate('messages.link_expired'));
            return redirect()->route('home');
        }
        $token = $request['token'];
        if ($data->created_by == 'admin') {
            $admin = app(AdminService::class)->findSuperAdminByEmail($data->email);
            $otp = rand(10000, 99999);
            DB::table('phone_verifications')->updateOrInsert(['phone' => $admin['phone']],
                [
                    'token' => $otp,
                    'otp_hit_count' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

            $response = null;
            if (NotificationGate::allows('admin', 'forget_password', 'sms_status')) {
                $response = Sms::deliver($admin['phone'], $otp);
            }

            $site_direction = session()?->get('site_direction') ?? $direction ?? 'ltr';
            $locale = session()?->get('local') ?? $lang ?? 'en';
            App::setLocale($locale);
            if ($response == 'success') {
                return view('auth.verify-otp', compact('token', 'admin', 'site_direction', 'locale'));
            }
            return view('auth.reset-password', compact('token', 'admin', 'site_direction', 'locale'));
        } else {
            $site_direction = session()?->get('vendor_site_direction') ?? $direction ?? 'ltr';
            $locale = session()?->get('vendor_local') ?? $lang ?? 'en';
            App::setLocale($locale);
            return view('auth.reset-password', compact('token', 'site_direction', 'locale'));
        }


    }

    public function verify_token(Request $request)
    {
        $request->validate([
            'reset_token' => 'required',
            'opt-value' => 'required',
        ]);
        $language = app(BusinessSettingService::class)->firstRowByKey('system_language');
        if ($language) {
            foreach (json_decode($language->value, true) as $key => $data) {
                if ($data['default']) {
                    $lang = $data['code'];
                    $direction = $data['direction'];
                }
            }
        }
        $token = $request['reset_token'];
        $admin = app(AdminService::class)->findSuperAdminByPhone($request['phone']);

        $data = app(PhoneVerificationService::class)->firstByPhoneAndToken($request['phone'], $request['opt-value']);

        if (isset($data)) {
            $data?->delete();
            $site_direction = session()?->get('site_direction') ?? $direction ?? 'ltr';
            $locale = session()?->get('local') ?? $lang ?? 'en';
            App::setLocale($locale);
            return view('auth.reset-password', compact('token', 'admin', 'site_direction', 'locale'));
        }

        Toastr::error(translate('messages.otp_doesnt_match'));
        return back();
    }

    public function reset_password_submit(Request $request)
    {
        $request->validate([
            'reset_token' => 'required',
            'password' => StrongPassword::rules('required'),
            'confirm_password' => 'required|same:password',
        ]);
        $data = DB::table('password_resets')->where(['token' => $request['reset_token']])->first();
        if (isset($data)) {
            if ($request['password'] == $request['confirm_password']) {
                $newRememberToken = Str::random(60);
                if ($data->created_by == 'admin') {
                    DB::table('admins')->where(['email' => $data->email])->update([
                        'password' => bcrypt($request['confirm_password']),
                        'login_remember_token' => $newRememberToken,
                    ]);
                    $user_link = app(DataSettingService::class)->findLoginUrlKey('admin_login_url');
                } else {
                    DB::table('vendors')->where(['email' => $data->email])->update([
                        'password' => bcrypt($request['confirm_password']),
                        'login_remember_token' => $newRememberToken,
                    ]);
                    $user_link = app(DataSettingService::class)->findLoginUrlKey('store_login_url');
                }
                DB::table('password_resets')->where(['token' => $request['reset_token']])->delete();
                Toastr::success(translate('messages.Password changed successfully.'));
                return redirect()->route('login', [$user_link]);
            }
        }
        Toastr::error(translate('messages.Something went wrong'));
        return back();

    }

    public function logout()
    {
        if (auth('vendor')?->check()) {
            $user_link = app(DataSettingService::class)->findLoginUrlKey('store_login_url');
            auth()->guard('vendor')->logout();
            session()->forget('subscription_free_trial_close_btn');
            session()->forget('subscription_renew_close_btn');
            session()->forget('subscription_cancel_close_btn');

        } elseif (auth('vendor_employee')?->check()) {
            $user_link = app(DataSettingService::class)->findLoginUrlKey('store_employee_login_url');
            auth()->guard('vendor_employee')->logout();
            session()->forget('subscription_free_trial_close_btn');
            session()->forget('subscription_renew_close_btn');
            session()->forget('subscription_cancel_close_btn');
        } else {
            if (auth()?->guard('admin')?->user()?->role_id == 1) {
                    $user_link = app(DataSettingService::class)->findLoginUrlKey('admin_login_url');
                } else {
                $user_link = app(DataSettingService::class)->findLoginUrlKey('admin_employee_login_url');
            }
            auth()?->guard('admin')?->logout();
        }
        return redirect()->route('login', [$user_link]);
    }

    public function otp_resent(Request $request)
    {
        $data = DB::table('password_resets')->where(['token' => $request['token']])->first();
        if (!$data || Carbon::parse($data->created_at)->diffInMinutes(Carbon::now()) >= 60) {
            return response()->json(['errors' => 'link_expired']);
        }

        if (NotificationGate::allows('admin', 'forget_password', 'sms_status') != 1) {
            return response()->json(['otp_fail' => 'otp_fail']);
        }

        if ($data->created_by == 'admin') {
            $admin = app(AdminService::class)->findSuperAdminByEmail($data->email);
            $otp = rand(10000, 99999);
            DB::table('phone_verifications')->updateOrInsert(['phone' => $admin['phone']],
                [
                    'token' => $otp,
                    'otp_hit_count' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);


            $response = Sms::deliver($admin['phone'], $otp);


            if ($response != 'success') {
                return response()->json(['otp_fail' => 'otp_fail']);
            }
            return response()->json(['success' => 'otp_send']);

        }
    }
}
