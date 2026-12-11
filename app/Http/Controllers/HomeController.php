<?php

namespace App\Http\Controllers;

use App\Rules\EmailAddress;
use App\Models\Contact;
use Illuminate\Http\Request;
use App\Services\System\MaintenanceModeService;
use App\Services\System\PdfService;
use App\Support\Storage\FileStorage;
use App\Services\DeliveryMan\DeliveryManService;
use App\Services\Order\OrderTransactionService;
use App\Services\Order\OrderService;
use App\Services\Payment\SubscriptionTransactionService;
use App\Services\Marketing\AdminTestimonialService;
use App\Services\Marketing\AdminSpecialCriteriaService;
use App\Services\Marketing\AdminPromotionalBannerService;
use App\Services\Marketing\AdminFeatureService;
use App\Services\Zone\ZoneService;
use App\Services\System\BusinessSettingService;
use App\Services\System\DataSettingService;
use Illuminate\Support\Carbon;
use App\Services\Auth\RecaptchaService;
use Gregwar\Captcha\CaptchaBuilder;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use App\Traits\System\ActivationTrait;
use FontLib\Table\Type\name;
use Illuminate\Support\Facades\Session;

class HomeController extends Controller
{
      use ActivationTrait;

    /**
     * Show the application dashboard.
     *
     * @return \Illuminate\Contracts\Support\Renderable
     */
    public function index()
    {
        $datas =  app(DataSettingService::class)->adminLandingRows();
        $data = [];
        foreach ($datas as $key => $value) {
            if (count($value->translations) > 0) {
                $cred = [
                    $value->key => $value->translations[0]['value'],
                ];
                array_push($data, $cred);
            } else {
                $cred = [
                    $value->key => $value->value,
                ];
                array_push($data, $cred);
            }
            if (count($value->storage) > 0) {
                $cred = [
                    $value->key . '_storage' => $value->storage[0]['value'],
                ];
                array_push($data, $cred);
            } else {
                $cred = [
                    $value->key . '_storage' => 'public',
                ];
                array_push($data, $cred);
            }
        }
        $settings = [];
        foreach ($data as $single_data) {
            foreach ($single_data as $key => $single_value) {
                $settings[$key] = $single_value;
            }
        }

        $opening_time =app(BusinessSettingService::class)->value('opening_time');
        $closing_time = app(BusinessSettingService::class)->value('closing_time');
        $opening_day =   app(BusinessSettingService::class)->value('opening_day');
        $closing_day = app(BusinessSettingService::class)->value('closing_day');
        $promotional_banners = app(AdminPromotionalBannerService::class)->activeForLanding()->toArray();
        $features = app(AdminFeatureService::class)->activeForLanding()->toArray();
        $criterias = app(AdminSpecialCriteriaService::class)->activeForLanding();
        $testimonials = app(AdminTestimonialService::class)->activeForLanding();

        $zones = app(ZoneService::class)->getActiveWithModules();

        $landing_data = [
            'fixed_header_title' => (isset($settings['fixed_header_title']))  ? $settings['fixed_header_title'] : null,
            'fixed_header_sub_title' => (isset($settings['fixed_header_sub_title']))  ? $settings['fixed_header_sub_title'] : null,
            'fixed_module_title' => (isset($settings['fixed_module_title']))  ? $settings['fixed_module_title'] : null,
            'fixed_module_sub_title' => (isset($settings['fixed_module_sub_title']))  ? $settings['fixed_module_sub_title'] : null,
            'fixed_referal_title' => (isset($settings['fixed_referal_title']))  ? $settings['fixed_referal_title'] : null,
            'fixed_referal_sub_title' => (isset($settings['fixed_referal_sub_title']))  ? $settings['fixed_referal_sub_title'] : null,
            'fixed_newsletter_title' => (isset($settings['fixed_newsletter_title']))  ? $settings['fixed_newsletter_title'] : null,
            'fixed_newsletter_sub_title' => (isset($settings['fixed_newsletter_sub_title']))  ? $settings['fixed_newsletter_sub_title'] : null,
            'fixed_footer_article_title' => (isset($settings['fixed_footer_article_title']))  ? $settings['fixed_footer_article_title'] : null,
            'feature_title' => (isset($settings['feature_title']))  ? $settings['feature_title'] : null,
            'feature_short_description' => (isset($settings['feature_short_description']))  ? $settings['feature_short_description'] : null,
            'earning_title' => (isset($settings['earning_title']))  ? $settings['earning_title'] : null,
            'earning_sub_title' => (isset($settings['earning_sub_title']))  ? $settings['earning_sub_title'] : null,

            'why_choose_title' => (isset($settings['why_choose_title']))  ? $settings['why_choose_title'] : null,
            'download_user_app_title' => (isset($settings['download_user_app_title']))  ? $settings['download_user_app_title'] : null,
            'download_user_app_sub_title' => (isset($settings['download_user_app_sub_title']))  ? $settings['download_user_app_sub_title'] : null,
            'download_user_app_image' => (isset($settings['download_user_app_image']))  ? $settings['download_user_app_image'] : null,
            'download_user_app_image_storage' => (isset($settings['download_user_app_image_storage']))  ? $settings['download_user_app_image_storage'] : 'public',
            'testimonial_title' => (isset($settings['testimonial_title']))  ? $settings['testimonial_title'] : null,
            'contact_us_title' => (isset($settings['contact_us_title']))  ? $settings['contact_us_title'] : null,
            'contact_us_sub_title' => (isset($settings['contact_us_sub_title']))  ? $settings['contact_us_sub_title'] : null,
            'contact_us_image' => (isset($settings['contact_us_image']))  ? $settings['contact_us_image'] : null,
            'contact_us_image_storage' => (isset($settings['contact_us_image_storage']))  ? $settings['contact_us_image_storage'] : 'public',
            'opening_time' => $opening_time ,
            'closing_time' => $closing_time ,
            'opening_day' => $opening_day ,
            'closing_day' => $closing_day ,
            'promotional_banners' => (isset($promotional_banners))  ? $promotional_banners : null,
            'features' => (isset($features))  ? $features : [],
            'criterias' => (isset($criterias))  ? $criterias : null,
            'testimonials' => (isset($testimonials))  ? $testimonials : null,

            'counter_section' => (isset($settings['counter_section']))  ? json_decode($settings['counter_section'], true) : null,
            'seller_app_earning_links' => (function() use ($settings) {
                $links = isset($settings['seller_app_earning_links']) ? json_decode($settings['seller_app_earning_links'], true) : [];
                $links['playstore_url_status'] = (int)($links['playstore_url_status'] ?? 0);
                $links['apple_store_url_status'] = (int)($links['apple_store_url_status'] ?? 0);
                $links['playstore_url'] = app(BusinessSettingService::class)->value('app_url_android_store', false);
                $links['apple_store_url'] = app(BusinessSettingService::class)->value('app_url_ios_store', false);
                return $links;
            })(),
            'dm_app_earning_links' => (function() use ($settings) {
                $links = isset($settings['dm_app_earning_links']) ? json_decode($settings['dm_app_earning_links'], true) : [];
                $links['playstore_url_status'] = (int)($links['playstore_url_status'] ?? 0);
                $links['apple_store_url_status'] = (int)($links['apple_store_url_status'] ?? 0);
                $links['playstore_url'] = app(BusinessSettingService::class)->value('app_url_android_deliveryman', false);
                $links['apple_store_url'] = app(BusinessSettingService::class)->value('app_url_ios_deliveryman', false);
                return $links;
            })(),
            'rider_app_earning_links' => (function() use ($settings) {
                $links = isset($settings['rider_app_earning_links']) ? json_decode($settings['rider_app_earning_links'], true) : [];
                $links['playstore_url_status'] = (int)($links['playstore_url_status'] ?? 0);
                $links['apple_store_url_status'] = (int)($links['apple_store_url_status'] ?? 0);
                $links['playstore_url'] = app(BusinessSettingService::class)->value('app_url_android_rider', false);
                $links['apple_store_url'] = app(BusinessSettingService::class)->value('app_url_ios_rider', false);
                return $links;
            })(),
            'download_user_app_links' => (function() use ($settings) {
                $links = isset($settings['download_user_app_links']) ? json_decode($settings['download_user_app_links'], true) : [];
                $links['playstore_url_status'] = (int)($links['playstore_url_status'] ?? 0);
                $links['apple_store_url_status'] = (int)($links['apple_store_url_status'] ?? 0);
                $links['playstore_url'] = app(BusinessSettingService::class)->value('app_url_android', false);
                $links['apple_store_url'] = app(BusinessSettingService::class)->value('app_url_ios', false);
                return $links;
            })(),
            'fixed_link' => (isset($settings['fixed_link']))  ? json_decode($settings['fixed_link'], true) : null,

            'available_zone_status' => (int)((isset($settings['available_zone_status'])) ? $settings['available_zone_status'] : 0),
            'available_zone_title' => (isset($settings['available_zone_title'])) ? $settings['available_zone_title'] : null,
            'available_zone_short_description' => (isset($settings['available_zone_short_description'])) ? $settings['available_zone_short_description'] : null,
            'available_zone_image' => (isset($settings['available_zone_image'])) ? $settings['available_zone_image'] : null,
            'available_zone_image_full_url' => FileStorage::fullUrl('available_zone_image', (isset($settings['available_zone_image'])) ? $settings['available_zone_image'] : null, (isset($settings['available_zone_image_storage'])) ? $settings['available_zone_image_storage'] : 'public'),
            'available_zone_list' => $zones,

            'seller_card_title' => (isset($settings['seller_app_earning_title'])) ? $settings['seller_app_earning_title'] : null,
            'seller_card_subtitle' => (isset($settings['seller_app_earning_sub_title'])) ? $settings['seller_app_earning_sub_title'] : null,
            'seller_card_image' => (isset($settings['seller_app_earning_image'])) ? FileStorage::fullUrl('seller_app_earning_image', $settings['seller_app_earning_image'], (isset($settings['seller_app_earning_image_storage'])) ? $settings['seller_app_earning_image_storage'] : 'public', 'aspect_1') : null,
            'dm_card_title' => (isset($settings['dm_app_earning_title'])) ? $settings['dm_app_earning_title'] : null,
            'dm_card_subtitle' => (isset($settings['dm_app_earning_sub_title'])) ? $settings['dm_app_earning_sub_title'] : null,
            'dm_card_image' => (isset($settings['dm_app_earning_image'])) ? FileStorage::fullUrl('dm_app_earning_image', $settings['dm_app_earning_image'], (isset($settings['dm_app_earning_image_storage'])) ? $settings['dm_app_earning_image_storage'] : 'public', 'aspect_1') : null,
            'rider_card_title' => (isset($settings['rider_app_earning_title'])) ? $settings['rider_app_earning_title'] : null,
            'rider_card_subtitle' => (isset($settings['rider_app_earning_sub_title'])) ? $settings['rider_app_earning_sub_title'] : null,
            'rider_card_image' => (isset($settings['rider_app_earning_image'])) ? FileStorage::fullUrl('rider_app_earning_image', $settings['rider_app_earning_image'], (isset($settings['rider_app_earning_image_storage'])) ? $settings['rider_app_earning_image_storage'] : 'public', 'aspect_1') : null,
        ];


        $config = app(BusinessSettingService::class)->value('landing_page');
        $landing_integration_type = app(BusinessSettingService::class)->value('landing_integration_type');
        $redirect_url = app(BusinessSettingService::class)->value('landing_page_custom_url');

        $new_user = request()?->new_user ?? null;

        if (isset($config) && $config) {

            return view('home', compact('landing_data', 'new_user'));
        } elseif ($landing_integration_type == 'file_upload' && File::exists('resources/views/layouts/landing/custom/index.blade.php')) {
            return view('layouts.landing.custom.index');
        } elseif ($landing_integration_type == 'url') {
            return redirect($redirect_url);
        } else {
            abort(404);
        }
    }

    public function terms_and_conditions(Request $request)
    {
        $data = self::get_settings('terms_and_conditions');
        $config = app(BusinessSettingService::class)->value('landing_page');
        $landing_integration_type = app(BusinessSettingService::class)->value('landing_integration_type');
        $redirect_url = app(BusinessSettingService::class)->value('landing_page_custom_url');

        if (isset($config) && $config) {
            return view('terms-and-conditions', compact('data'));
        } elseif ($landing_integration_type == 'file_upload' && File::exists('resources/views/layouts/landing/custom/index.blade.php')) {
            return view('layouts.landing.custom.index');
        } elseif ($landing_integration_type == 'url') {
            return redirect($redirect_url);
        } else {
            abort(404);
        }
    }

    public function about_us(Request $request)
    {
        $data = self::get_settings('about_us');
        $data_title = self::get_settings('about_title');

        $config = app(BusinessSettingService::class)->value('landing_page');
        $landing_integration_type = app(BusinessSettingService::class)->value('landing_integration_type');
        $redirect_url = app(BusinessSettingService::class)->value('landing_page_custom_url');

        if (isset($config) && $config) {
            return view('about-us', compact('data', 'data_title'));
        } elseif ($landing_integration_type == 'file_upload' && File::exists('resources/views/layouts/landing/custom/index.blade.php')) {
            return view('layouts.landing.custom.index');
        } elseif ($landing_integration_type == 'url') {
            return redirect($redirect_url);
        } else {
            abort(404);
        }
    }

    public function contact_us()
    {
        $config = app(BusinessSettingService::class)->value('landing_page');
        $landing_integration_type = app(BusinessSettingService::class)->value('landing_integration_type');
        $redirect_url = app(BusinessSettingService::class)->value('landing_page_custom_url');

        $custome_recaptcha = new CaptchaBuilder;
        $custome_recaptcha->build();
        Session::put('six_captcha', $custome_recaptcha->getPhrase());

        if (isset($config) && $config) {
            $captcha = app(RecaptchaService::class)->viewData($custome_recaptcha, '');

            return view('contact-us', compact('captcha'));
        } elseif ($landing_integration_type == 'file_upload' && File::exists('resources/views/layouts/landing/custom/index.blade.php')) {
            return view('layouts.landing.custom.index');
        } elseif ($landing_integration_type == 'url') {
            return redirect($redirect_url);
        } else {
            abort(404);
        }
    }

    public function send_message(Request $request)
    {
        $request->validate([
            'name' => 'required',
            'email' => EmailAddress::rules('required'),
            'subject' => 'required',
            'message' => 'required',
        ]);

        // One gate for every captcha-bearing form; see RecaptchaService::guard().
        if ($captchaError = app(RecaptchaService::class)->guard($request)) {
            Toastr::error($captchaError);
            return back()->withInput();
        }

        $contact = new Contact;
        $contact->name = $request->name;
        $contact->email = $request->email;
        $contact->subject = $request->subject;
        $contact->message = $request->message;
        $contact->save();

        Toastr::success('Message sent successfully!');
        return back();
    }

    public function privacy_policy(Request $request)
    {
        $data = self::get_settings('privacy_policy');

        $config = app(BusinessSettingService::class)->value('landing_page');
        $landing_integration_type = app(BusinessSettingService::class)->value('landing_integration_type');
        $redirect_url = app(BusinessSettingService::class)->value('landing_page_custom_url');

        if (isset($config) && $config) {
            return view('privacy-policy', compact('data'));
        } elseif ($landing_integration_type == 'file_upload' && File::exists('resources/views/layouts/landing/custom/index.blade.php')) {
            return view('layouts.landing.custom.index');
        } elseif ($landing_integration_type == 'url') {
            return redirect($redirect_url);
        } else {
            abort(404);
        }
    }

    public function refund_policy(Request $request)
    {
        $data = self::get_settings('refund_policy');
        $status = self::get_settings_status('refund_policy_status');
        abort_if($status == 0, 404);
        $config = app(BusinessSettingService::class)->value('landing_page');
        $landing_integration_type = app(BusinessSettingService::class)->value('landing_integration_type');
        $redirect_url = app(BusinessSettingService::class)->value('landing_page_custom_url');

        if (isset($config) && $config) {
            return view('refund', compact('data'));
        } elseif ($landing_integration_type == 'file_upload' && File::exists('resources/views/layouts/landing/custom/index.blade.php')) {
            return view('layouts.landing.custom.index');
        } elseif ($landing_integration_type == 'url') {
            return redirect($redirect_url);
        } else {
            abort(404);
        }
    }

    public function shipping_policy(Request $request)
    {
        $data = self::get_settings('shipping_policy');
        $status = self::get_settings_status('shipping_policy_status');

        abort_if($status == 0, 404);
        $config = app(BusinessSettingService::class)->value('landing_page');
        $landing_integration_type = app(BusinessSettingService::class)->value('landing_integration_type');
        $redirect_url = app(BusinessSettingService::class)->value('landing_page_custom_url');

        if (isset($config) && $config) {
            return view('shipping-policy', compact('data'));
        } elseif ($landing_integration_type == 'file_upload' && File::exists('resources/views/layouts/landing/custom/index.blade.php')) {
            return view('layouts.landing.custom.index');
        } elseif ($landing_integration_type == 'url') {
            return redirect($redirect_url);
        } else {
            abort(404);
        }
    }

    public function cancelation(Request $request)
    {
        $data = self::get_settings('cancellation_policy');
        $status = self::get_settings_status('cancellation_policy_status');
        abort_if($status == 0, 404);
        $config = app(BusinessSettingService::class)->value('landing_page');
        $landing_integration_type = app(BusinessSettingService::class)->value('landing_integration_type');
        $redirect_url = app(BusinessSettingService::class)->value('landing_page_custom_url');

        if (isset($config) && $config) {
            return view('cancelation', compact('data'));
        } elseif ($landing_integration_type == 'file_upload' && File::exists('resources/views/layouts/landing/custom/index.blade.php')) {
            return view('layouts.landing.custom.index');
        } elseif ($landing_integration_type == 'url') {
            return redirect($redirect_url);
        } else {
            abort(404);
        }
    }

    public static function get_settings($name)
    {
        $config = null;
        $data = app(DataSettingService::class)->firstByKey($name);
        return $data ? $data->value : '';
    }

    public static function get_settings_localization($name, $lang)
    {
        $data = app(DataSettingService::class)->firstByKeyForLocale($name, $lang);
        if ($data && count($data->translations) > 0) {
            $data = $data->translations[0]['value'];
        } else {
            $data = $data ? $data->value : '';
        }
        return $data;
    }

    public static function get_settings_status($name)
    {
        $data = app(DataSettingService::class)->firstByKey($name)?->value;
        return $data;
    }

    public function lang($local)
    {
        $direction = app(BusinessSettingService::class)->value('site_direction', false) ?? 'ltr';
        $language = app(BusinessSettingService::class)->firstRowByKey('system_language');
        foreach (json_decode($language['value'], true) as $key => $data) {
            if ($data['code'] == $local) {
                $direction = isset($data['direction']) ? $data['direction'] : 'ltr';
            }
        }
        session()->forget('landing_language_settings');
        app(BusinessSettingService::class)->findSystemLanguage('landing_language_settings');
        session()->put('landing_site_direction', $direction);
        session()->put('landing_local', $local);
        return redirect()->back();
    }


    public function maintenanceMode()
    {
        if (!app(MaintenanceModeService::class)->vendorPanelActive()) {
            return to_route('home');
        }

        $maintenance_mode_data = app(DataSettingService::class)->maintenanceMessageSetupDecoded();

        $selectedMaintenanceMessage = data_get($maintenance_mode_data, 'maintenance_message_setup', []);

        $email = app(BusinessSettingService::class)->value('email_address');
        $phone = app(BusinessSettingService::class)->value('phone');

        return view('maintenance-mode', compact('email', 'phone', 'selectedMaintenanceMessage'));
    }

    public function subscription_invoice($id)
    {
        $id = base64_decode($id);
        $BusinessData = ['admin_commission', 'business_name', 'address', 'phone', 'logo', 'email_address'];
        $transaction = app(SubscriptionTransactionService::class)->findForInvoiceOrFail($id);
        $BusinessData = app(BusinessSettingService::class)->valuesFor($BusinessData);
        $logo = app(BusinessSettingService::class)->firstRowByKey('logo');
        $mpdf_view = View::make('subscription-invoice', compact('transaction', 'BusinessData', 'logo'));
        app(PdfService::class)->download($mpdf_view, 'Subscription', $id);
        // mPDF's 'D' output writes the file and returns rather than exiting, so a redirect here
        // appended its HTML to the PDF the browser had already started saving (D-99).
        return response()->noContent();
    }
    public function order_invoice($id)
    {
        $id = base64_decode($id);
        $BusinessData = ['footer_text', 'email_address'];
        // The parcel block prints the category and both tiers; loaded here rather than left to
        // the blade to pull one at a time.
        $order = app(OrderService::class)->findForParcelInvoiceOrFail($id);
        $BusinessData = app(BusinessSettingService::class)->valuesFor($BusinessData);
        $logo = app(BusinessSettingService::class)->firstRowByKey('logo');
        $mpdf_view = View::make('order-invoice', compact('order', 'BusinessData', 'logo'));
        app(PdfService::class)->download($mpdf_view, 'OrderInvoice', $id);
        // mPDF's 'D' output writes the file and returns rather than exiting, so a redirect here
        // appended its HTML to the PDF the browser had already started saving (D-99).
        return response()->noContent();
    }

    public function earningReportInvoice(Request $request, $id)
    {
        $type       = $request->input('type', 'all');
        $startDate  = $request->start_date;
        $endDate    = $request->end_date;

        $logo = app(BusinessSettingService::class)->firstRowByKey('logo');
        $dm   = app(DeliveryManService::class)->findOrFailBasic($id);

        $businessDataKeys = ['footer_text', 'email_address', 'phone', 'app_url'];
        $businessData     = app(BusinessSettingService::class)->valuesFor($businessDataKeys);


        $date_range=$request->date_range;

        if($request->earning_type == 'referral_earning'){
            $earnings = app(DeliveryManService::class)->referralEarningsForStatement($id, $date_range, $startDate, $endDate);
            $view='invoice-pdf.referral-earning-report-invoice';
        }  elseif($request->earning_type == 'loyalty_earning'){
            $earnings = app(DeliveryManService::class)->loyaltyEarningsForStatement($id, $date_range, $startDate, $endDate);
             $view='invoice-pdf.loyalty-earning-report-invoice';
        }
        else{
            $earnings = app(OrderTransactionService::class)->earningStatementRows($dm->id, $date_range, $startDate, $endDate, $type);
            $view='invoice-pdf.deliveryman-report-invoice';
        }

        $mpdf_view = View::make($view, compact(
            'earnings', 'dm', 'logo', 'businessData', 'startDate', 'endDate'
        ));

        app(PdfService::class)->download($mpdf_view, 'Earning Statement', $id);

        // mPDF's 'D' output writes the file and returns rather than exiting, so a redirect here
        // appended its HTML to the PDF the browser had already started saving (D-99).
        return response()->noContent();
    }


    public function getActivationCheckView(Request $request)
    {
        return view('installation.activation-check');
    }

    public function activationCheck(Request $request)
    {
        $response = $this->getRequestConfig(
            name: $request['name'],
            email: $request['email'],
            username: $request['username'],
            purchaseKey: $request['purchase_key'],
            softwareType: $request->input('software_type', base64_decode('cHJvZHVjdA=='))
        );
        $this->updateActivationConfig(app: 'admin_panel', response: $response);
        return redirect(url('/'));
    }
}
