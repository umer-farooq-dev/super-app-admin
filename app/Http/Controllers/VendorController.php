<?php

namespace App\Http\Controllers;

use App\Events\Store\StoreRegistered;
use App\Rules\ImageFile;
use App\Rules\PhoneNumber;
use App\Rules\EmailAddress;
use App\Rules\StrongPassword;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Gregwar\Captcha\CaptchaBuilder;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Support\Facades\Session;
use MatanYadaev\EloquentSpatial\Objects\Point;
use App\Services\Auth\RecaptchaService;
use App\Services\Vendor\VendorService;
use App\Services\Vendor\VendorManagementService;
use App\Services\Vendor\VendorRegistrationOtpService;
use App\Services\System\BusinessSettingService;
use App\Services\Zone\ZoneService;
use App\Services\System\ModuleService;

class VendorController extends Controller
{
    /**
     * The public sign-up form creates a vendor ACCOUNT only (multi-store plan, decision #1):
     * owner name, phone, operating zone and address, sign-in. Stores are added after the
     * admin approves the account, each with its own review.
     */
    public function create()
    {
        $status = app(BusinessSettingService::class)->value('toggle_store_registration');
        if(!isset($status) || $status == '0')
        {
            Toastr::error(translate('messages.Store self registration disabled'));
            return back();
        }
        $custome_recaptcha = new CaptchaBuilder;
        $custome_recaptcha->build();
        Session::put('six_captcha', $custome_recaptcha->getPhrase());

        $zones = app(ZoneService::class)->activeZonesWithDisplayName();
        $default_location = app(BusinessSettingService::class)->firstRowByKey('default_location');
        $default_location = $default_location?->value ? json_decode($default_location->value, true) : 0;

        $captcha = app(RecaptchaService::class)->viewData($custome_recaptcha, '');
        $otpLength = VendorRegistrationOtpService::LENGTH;

        return view('vendor-views.auth.vendor-registration', compact('captcha', 'zones', 'default_location', 'otpLength'));
    }

    /**
     * Registration closed answers in the app's own words -- `Store self registration disabled`, the
     * string `VendorRegistrationRequest` and `StoreRegistrationRequest` already use -- so web and app
     * no longer disagree about why. The web shape stays a message and a redirect rather than the
     * app's 403: for a browser that beats a 404, and the form is never served either way.
     */
    public function store(Request $request)
    {
        $status = app(BusinessSettingService::class)->value('toggle_store_registration');
        if(!isset($status) || $status == '0')
        {
            Toastr::error(translate('messages.Store self registration disabled'));
            return back();
        }

        // No captcha check here: sendOtp() already ran it, and a reCAPTCHA token is single-use
        // at Google, so verifying it a second time would fail a submit that did nothing wrong.
        // What guards this route is the code below -- and the only way to hold one is to have
        // got through the captcha on the step that issued it.
        $validated = $request->validate($this->registrationRules(), $this->registrationMessages());

        if (! $this->coordinatesInZone($request)) {
            Toastr::error(translate('messages.Please select a location within the selected zone.'));
            return back()->withInput($request->except('password', 'confirm_password'));
        }

        // The phone is proved here, not at the step that sent the code: the code the browser
        // collected means nothing until the server has matched it against what it issued.
        $otp = app(VendorRegistrationOtpService::class)->verify($validated['phone'], $request->input('otp'));
        if (! $otp['verified']) {
            Toastr::error($otp['message']);
            return back()->withInput($request->except('password', 'confirm_password'));
        }

        [$firstName, $lastName] = app(VendorManagementService::class)->splitName($validated['name']);
        $vendor = app(VendorService::class)->registerVendor([
            'f_name' => $firstName,
            'l_name' => $lastName,
            'image' => $request->file('image'),
        ] + $validated);

        StoreRegistered::dispatch($vendor, null);

        return redirect()->route('home')->with('registration_success', [
            'title' => translate('Registration submitted successfully!'),
            'body' => translate('Your vendor registration was submitted. Check your email; once approved, you will get panel access.'),
        ]);
    }

    /**
     * Step one of the sign-up: check the whole form, then text a code to the phone on it.
     *
     * The form is validated here as well as on submit so the vendor is told about a taken email
     * or a weak password BEFORE being asked for a code -- being sent an SMS and only then
     * learning the form was wrong is the worst order to do this in.
     */
    public function sendOtp(Request $request): JsonResponse
    {
        $status = app(BusinessSettingService::class)->value('toggle_store_registration');
        if (! isset($status) || $status == '0') {
            return response()->json(['sent' => false, 'message' => translate('messages.Store self registration disabled')], 403);
        }

        if ($captchaError = app(RecaptchaService::class)->guard($request)) {
            return response()->json(['sent' => false, 'errors' => ['captcha' => [$captchaError]]], 422);
        }

        $validated = $request->validate($this->registrationRules(), $this->registrationMessages());

        if (! $this->coordinatesInZone($request)) {
            return response()->json([
                'sent' => false,
                'errors' => ['latitude' => [translate('messages.Please select a location within the selected zone.')]],
            ], 422);
        }

        $result = app(VendorRegistrationOtpService::class)->send($validated['phone']);

        return response()->json($result, $result['sent'] ? 200 : 429);
    }

    /**
     * Is the code the vendor typed the right one? Answered without spending it, so the submit
     * that follows is the thing that consumes it.
     */
    public function checkOtp(Request $request): JsonResponse
    {
        $request->validate(['phone' => 'required', 'otp' => 'required']);

        $result = app(VendorRegistrationOtpService::class)->check($request->input('phone'), $request->input('otp'));

        return response()->json($result, $result['verified'] ? 200 : 422);
    }

    /** The fields the sign-up form carries, shared by the OTP step and the submit. */
    private function registrationRules(): array
    {
        return [
            // A name has to contain a letter: '12345' and '@@@###' passed before. Unicode
            // aware, so any script counts -- the form already takes Arabic and Bengali names.
            'name' => ['required', 'max:191', 'regex:/\p{L}/u'],
            'phone' => PhoneNumber::rules('required', 'vendors'),
            'zone_id' => 'required|exists:zones,id',
            'address' => 'required|max:1000',
            'latitude' => 'required|numeric',
            'longitude' => 'required|numeric',
            'email' => EmailAddress::rules('required', 'vendors'),
            'password' => StrongPassword::rules('required'),
            'confirm_password' => 'required|same:password',
            'image' => ImageFile::rules('required', requiredMessage: translate('messages.Profile image is required')),
        ];
    }

    private function registrationMessages(): array
    {
        return [
            'name.required' => translate('messages.Owner full name is required'),
            'name.regex' => translate('messages.The owner name must include letters'),
            'email.unique' => translate('messages.This email is already registered'),
            'phone.unique' => translate('messages.This phone number is already registered'),
            'latitude.required' => translate('messages.Pick the location on the map'),
            'confirm_password.same' => translate('messages.Password does not match the confirm password'),
        ];
    }

    /** The pin has to land inside the zone the vendor says they operate in. */
    private function coordinatesInZone(Request $request): bool
    {
        return app(ZoneService::class)->zoneContainsPoint(new Point($request->latitude, $request->longitude, POINT_SRID), $request->zone_id);
    }

    public function get_all_modules(Request $request){
        return response()->json(app(ModuleService::class)->searchForRegistration($request->zone_id, $request->q));
    }

    /**
     * The module's type, which is what the caller switches its time and pickup fields on.
     *
     * It used to return a rendered subscription-package picker alongside it, for the
     * registration step that chose a plan. Sign-up no longer picks a plan -- the store
     * and its plan are set up from the panel -- so only the type is left.
     */
    public function get_modules_type(Request $request): JsonResponse
    {
        $module = app(ModuleService::class)->find($request->id);

        return response()->json(['module_type' => $module?->module_type ?? '']);
    }


    public function check_module_type(Request $request): JsonResponse
    {
        $module = app(ModuleService::class)->find($request->id);
        $moduleZone= null;
        if ($module) {
            if($request->zone_id){
            $moduleZone=  app(ModuleService::class)->moduleServesZone($module->id, $request->zone_id);
            }

        }
        return response()->json(['module_zone' => $moduleZone]);
    }

}
