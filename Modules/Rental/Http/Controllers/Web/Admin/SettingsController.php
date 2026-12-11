<?php

namespace Modules\Rental\Http\Controllers\Web\Admin;

use App\Models\DataSetting;
use App\Rules\ImageFile;
use App\Services\System\BusinessSettingService;
use App\Services\System\DataSettingService;
use App\Services\System\EmailTemplateService;
use App\Support\Storage\FileStorage;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Rental\Entities\RentalEmailTemplate;
use Modules\Rental\Http\Requests\Admin\RentalBookingSettingRequest;
use Modules\Rental\Services\Trip\TripCancelReasonService;
use Modules\Rental\Support\RentalCustomerDocuments;
use Modules\Rental\Support\RentalTripTypes;

/**
 * This module's own Business Settings screens: the Booking Setup tab, the two module landing-page
 * sections, and the email formats.
 *
 * The email save and its per-locale writes are in `App\Services\System\EmailTemplateService`,
 * which documents the three different rules the six text fields are written under; the Service
 * module's screen already runs on it, and core `Admin/BusinessSettingsController` still holds the
 * third copy. What stays here is this module's own three maps -- the blade per tab, the stored
 * `email_type` per tab, and the business-settings key per tab -- because the three surfaces offer
 * different events.
 */
class SettingsController extends Controller
{
    /** The format screens this module ships a blade for. A tab outside this map is a 404. */
    private const VIEWS = [
        'new-order' => 'place-order-format',
        'provider-registration' => 'provider-registration-format',
        'registration' => 'registration-format',
        'approve' => 'approve-format',
        'deny' => 'deny-format',
        'withdraw-request' => 'withdraw-request-format',
        'withdraw-approve' => 'withdraw-approve-format',
        'withdraw-deny' => 'withdraw-deny-format',
        'refund-request' => 'refund-request-format',
        'suspend' => 'suspend-format',
        'registration-otp' => 'registration-otp-format',
        'refund-request-deny' => 'refund-request-deny-format',
        'refund-order' => 'refund-order-format',
        'unsuspend' => 'unsuspend-format',
        'subscription-successful' => 'subscription-successful-format',
        'subscription-renew' => 'subscription-renew-format',
        'subscription-shift' => 'subscription-shift-format',
        'subscription-cancel' => 'subscription-cancel-format',
        'subscription-deadline' => 'subscription-deadline-format',
        'subscription-plan_upadte' => 'subscription-plan_upadte-format',
    ];

    /** The `email_type` written on the template row, per tab. */
    private const EMAIL_TYPES = [
        'new-order' => 'new_order',
        'forget-password' => 'forget_password',
        'provider-registration' => 'provider_registration',
        'dm-registration' => 'dm_registration',
        'registration' => 'registration',
        'approve' => 'approve',
        'deny' => 'deny',
        'withdraw-request' => 'withdraw_request',
        'withdraw-approve' => 'withdraw_approve',
        'withdraw-deny' => 'withdraw_deny',
        'campaign-request' => 'campaign_request',
        'campaign-approve' => 'campaign_approve',
        'campaign-deny' => 'campaign_deny',
        'refund-request' => 'refund_request',
        'login' => 'login',
        'suspend' => 'suspend',
        'cash-collect' => 'cash_collect',
        'registration-otp' => 'registration_otp',
        'login-otp' => 'login_otp',
        'order-verification' => 'order_verification',
        'refund-request-deny' => 'refund_request_deny',
        'add-fund' => 'add_fund',
        'refund-order' => 'refund_order',
        'product-deny' => 'product_deny',
        'product-approved' => 'product_approved',
        'offline-payment-deny' => 'offline_payment_deny',
        'offline-payment-approve' => 'offline_payment_approve',
        'pos-registration' => 'pos_registration',
        'unsuspend' => 'unsuspend',
        'subscription-successful' => 'subscription-successful',
        'subscription-renew' => 'subscription-renew',
        'subscription-shift' => 'subscription-shift',
        'subscription-cancel' => 'subscription-cancel',
        'subscription-deadline' => 'subscription-deadline',
        'subscription-plan_upadte' => 'subscription-plan_upadte',
        'new-advertisement' => 'new_advertisement',
        'update-advertisement' => 'update_advertisement',
        'advertisement-pause' => 'advertisement_pause',
        'advertisement-approved' => 'advertisement_approved',
        'advertisement-create' => 'advertisement_create',
        'advertisement-deny' => 'advertisement_deny',
        'advertisement-resume' => 'advertisement_resume',
    ];

    /** The business-settings flag behind each tab; the audience is appended to it. */
    private const STATUS_KEYS = [
        'place-order' => 'rental_place_order_mail_status_',
        'forgot-password' => 'rental_forget_password_mail_status_',
        'provider-registration' => 'rental_provider_registration_mail_status_',
        'registration' => 'rental_registration_mail_status_',
        'approve' => 'rental_approve_mail_status_',
        'deny' => 'rental_deny_mail_status_',
        'withdraw-request' => 'rental_withdraw_request_mail_status_',
        'withdraw-approve' => 'rental_withdraw_approve_mail_status_',
        'withdraw-deny' => 'rental_withdraw_deny_mail_status_',
        'refund-request' => 'rental_refund_request_mail_status_',
        'login' => 'rental_login_mail_status_',
        'suspend' => 'rental_suspend_mail_status_',
        'cash-collect' => 'rental_cash_collect_mail_status_',
        'registration-otp' => 'rental_registration_otp_mail_status_',
        'refund-request-deny' => 'rental_refund_request_deny_mail_status_',
        'refund-order' => 'rental_refund_order_mail_status_',
        'unsuspend' => 'rental_unsuspend_mail_status_',
        'subscription-successful' => 'rental_subscription_successful_mail_status_',
        'subscription-renew' => 'rental_subscription_renew_mail_status_',
        'subscription-shift' => 'rental_subscription_shift_mail_status_',
        'subscription-cancel' => 'rental_subscription_cancel_mail_status_',
        'subscription-deadline' => 'rental_subscription_deadline_mail_status_',
        'subscription-plan_upadte' => 'rental_subscription_plan_upadte_mail_status_',
    ];

    public function __construct(
        private DataSetting $settings,
        private readonly BusinessSettingService $businessSettings,
        private readonly DataSettingService $dataSettings,
        private readonly EmailTemplateService $templates,
    ) {
    }

    /** Rental Booking Setup tab of Business Settings: flows, trip types, self-driven documents and trip cancellation reasons. */
    public function booking(Request $request)
    {
        return view('rental::admin.business-settings.booking', [
            'settings' => RentalTripTypes::platform(),
            'documents' => RentalCustomerDocuments::settings(),
            'depositProcessingTime' => app(\Modules\Rental\Services\Trip\TripDepositService::class)->processingTime(),
            'reasons' => app(TripCancelReasonService::class)->adminList($request->query('type'), $request->query('search')),
            'language' => getWebConfig('language'),
        ]);
    }

    public function updateBooking(RentalBookingSettingRequest $request)
    {
        if ($this->demoBlocked()) {
            return back();
        }

        $this->businessSettings->saveJsonValues($request->settings());
        RentalTripTypes::forget();

        Toastr::success(translate('messages.successfully_updated'));
        return back();
    }

    public function homePageDownApp()
    {
        return view('rental::admin.home-page-setup.download-app', [
            'title_data' => $this->settings->where('key', 'module_home_page_data_title')->withoutGlobalScope('translate')->with('translations')->first(),
            'sub_title_data' => $this->settings->where('key', 'module_home_page_data_sub_title')->withoutGlobalScope('translate')->with('translations')->first(),
            'image' =>  $this->settings->withStorage()->where('key', 'module_home_page_data_image')->first(),
            'language'=> getWebConfig('language'),
        ]);
    }

    public function homePageDownAppUpdate(Request $request)
    {
        $request->validate([
            'title.*' => 'max:30',
            'title.0' => 'required',
            'sub_title.*' => 'max:110',
            'sub_title.0' => 'required',
            'image' => ImageFile::rules('nullable'),
        ],
        [
            'title.0.required'=>translate('Default title is required'),
            'sub_title.0.required'=>translate('Default subtitle is required'),
            'title.*.max'=>translate('Title is too long.') . ' ' . translate('Character limit') . ': 30',
            'sub_title.*.required'=>translate('Subtitle is too long.') . ' ' . translate('Character limit') . ': 120',
        ]);

        $type = 'module_home_page_data';
        foreach (['title', 'sub_title'] as $field) {
            $this->dataSettings->saveTranslatedValue($request, "{$type}_{$field}", $type, $field, $request->lang, 'DataSetting');
        }

        if ($request->hasFile('image')) {
            $this->updateImageSetting($request->file('image'), 'module_home_page_data_image', 'react_landing/', $type);
        }

        Toastr::success(translate('Updated successfully'));
        return back();
    }

    public function vendorsRegistration()
    {
        return view('rental::admin.home-page-setup.vendor-registration', [
            'title_data' => $this->settings->where('key', 'module_vendor_registration_data_title')->withoutGlobalScope('translate')->with('translations')->first(),
            'sub_title_data' => $this->settings->where('key', 'module_vendor_registration_data_sub_title')->withoutGlobalScope('translate')->with('translations')->first(),
            'button_title_data' => $this->settings->where('key', 'module_vendor_registration_data_button_title')->withoutGlobalScope('translate')->with('translations')->first(),
            'image' =>  $this->settings->withStorage()->where('key', 'module_vendor_registration_data_image')->first(),
            'language'=> getWebConfig('language'),
        ]);
    }

    public function vendorsRegistrationUpdate(Request $request)
    {
        $request->validate([
            'title.*' => 'max:30',
            'title.0' => 'required',
            'sub_title.*' => 'max:110',
            'sub_title.0' => 'required',
            'button_title.*' => 'max:110',
            'button_title.0' => 'required',
            'image' => ImageFile::rules('nullable'),
        ],
        [
            'title.0.required'=>translate('Default title is required'),
            'sub_title.0.required'=>translate('Default subtitle is required'),
            'button_title.0.required'=>translate('Default button title is required'),
            'title.*.max'=>translate('Title is too long.') . ' ' . translate('Character limit') . ': 30',
            'sub_title.*.required'=>translate('Subtitle is too long.') . ' ' . translate('Character limit') . ': 120',
            'button_title.*.required'=>translate('Button title is too long.') . ' ' . translate('Character limit') . ': 20',
        ]);

        $type = 'module_vendor_registration_data';
        foreach (['title', 'sub_title', 'button_title'] as $field) {
            $this->dataSettings->saveTranslatedValue($request, "{$type}_{$field}", $type, $field, $request->lang, 'DataSetting');
        }

        if ($request->hasFile('image')) {
            $this->updateImageSetting($request->file('image'), 'module_vendor_registration_data_image', 'react_landing/', $type);
        }

        Toastr::success(translate('Updated successfully'));
        return back();
    }

    private function updateImageSetting($imageFile, $key, $path, $type)
    {
        $imageSetting = $this->settings->where('key', $key)->firstOrNew();
        $imageSetting->type = $type;
        $imageSetting->key = $key;

        if (empty($imageSetting->value)) {
            $imageSetting->value = FileStorage::upload($path, $imageFile);
        } else {
            $imageSetting->value = FileStorage::update($path, $imageSetting->value, $imageFile);
        }
        $imageSetting->save();
        return true;
    }

    public function email_index(Request $request, $type, $tab)
    {
        if (! isset(self::VIEWS[$tab])) {
            abort(404);
        }

        return view("rental::admin.business-settings.email-format-setting.$type-email-formats.".self::VIEWS[$tab], [
            'template' => $request->query('template', null),
        ]);
    }

    public function update_email_index(Request $request, $type, $tab)
    {
        if ($this->demoBlocked()) {
            return back();
        }

        $request->validate([
            'title.*' => 'nullable|max:255',
            'button_name.*' => 'nullable|max:255',
            'footer_text.*' => 'nullable|max:255',
            'copyright_text.*' => 'nullable|max:255',
        ], [
            'title.*.max' => 'The title may not be greater than 255 characters.',
            'button_name.*.max' => 'The button_name may not be greater than 255 characters.',
            'footer_text.*.max' => 'The footer_text may not be greater than 255 characters.',
            'copyright_text.*.max' => 'The copyright_text may not be greater than 255 characters.',
        ]);

        $emailType = self::EMAIL_TYPES[$tab] ?? null;

        if (! $emailType) {
            Toastr::error(translate('Invalid email template type.'));
            return back();
        }

        $d = $request->all();

        if ($d['title'][$this->templates->defaultIndex($d['lang'])] == '') {
            Toastr::error(translate('Default data is required'));
            return back();
        }

        $template = $this->templates->findOrNew(RentalEmailTemplate::class, $type, $emailType);
        $this->templates->save($template, $d, $request->allFiles(), $type, $emailType);
        $this->templates->syncTranslations($template, $d, RentalEmailTemplate::class);

        Toastr::success(translate('Added successfully'));
        return back();
    }

    public function update_email_status(Request $request, $type, $tab, $status)
    {
        if ($this->demoBlocked()) {
            return back();
        }

        if (! isset(self::STATUS_KEYS[$tab])) {
            Toastr::error(translate('messages.Invalid email status update'));

            return back();
        }

        $this->templates->updateStatus(self::STATUS_KEYS[$tab].$type, $status);
        Toastr::success(translate('messages.Email status updated'));

        return back();
    }

    /** The demo site shows the screens but refuses every write. */
    private function demoBlocked(): bool
    {
        if (getEnvMode() != 'demo') {
            return false;
        }

        Toastr::info(translate('messages.Update option is disable for demo'));

        return true;
    }
}
