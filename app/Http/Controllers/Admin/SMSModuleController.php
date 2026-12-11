<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SmsTestSendRequest;
use App\Services\Payment\SettingService;
use App\Services\System\BusinessSettingService;
use App\Support\Notification\Sms;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The admin's SMS gateway setup (Phase 4 slice 13, doc section 54).
 *
 * **Nothing under `Modules/Gateways/` was touched.** The credential rows live in core's
 * `addon_settings` table and are written through `SettingService`; the addon's own SMS setup page is
 * only *linked to*, via `smsSetupAddonUrl()`.
 *
 * `sms_test_send`'s delivery branches are untouched on purpose — this slice moved its validation
 * into a FormRequest and nothing else, so no probe had to attempt a real send.
 */
class SMSModuleController extends Controller
{
    public function __construct(
        protected SettingService $settingService,
        protected BusinessSettingService $businessSettingService,
    ) {
    }

    public function sms_index(): View
    {
        return view('admin-views.business-settings.sms-index', [
            'data_values' => $this->settingService->adminSmsGatewayRows(),
            'published_status' => addon_published_status('Gateways'),
            'payment_url' => $this->settingService->smsSetupAddonUrl(),
        ]);
    }

    public function sms_test(): View
    {
        return view('admin-views.business-settings.sms-test', [
            'published_status' => addon_published_status('Gateways'),
            'active_gateway' => $this->settingService->activeSmsGateway(),
        ]);
    }

    public function sms_test_send(SmsTestSendRequest $request): RedirectResponse
    {
        if (getEnvMode() == 'demo') {
            Toastr::info(translate('messages.Update option is disable for demo'));

            return back();
        }

        $code = (string) random_int(100000, 999999);
        $response = Sms::deliver($request['phone'], $code);

        if ($response === 'success') {
            Toastr::success(translate('The gateway accepted the test SMS. The message carries this code').': '.$code);
        } elseif ($response === 'not_found') {
            Toastr::warning(translate('No SMS gateway is active. Switch one on before sending a test SMS.'));
        } elseif ($reason = Sms::lastSmsFailure()) {
            Toastr::error(translate('The gateway refused the test SMS').': '.$reason);
        } else {
            Toastr::error(translate('The gateway did not send the test SMS. Check its credentials and the notification log.'));
        }

        return back();
    }

    public function sms_update(Request $request, string $module): RedirectResponse
    {
        if ($refusal = $this->loginSetupRefusal($request)) {
            return $refusal;
        }

        // The original's last branch tested `$request['gateway']` where the other four tested
        // `$module`, so `alphanet_sms` only worked when the form also posted that field and 500'd
        // when it did not. One source of truth now — the route's own module (§54.1).
        $credentials = $this->settingService->smsCredentialPayload($module, $request->all());

        // An unknown module used to reach `array_merge()` with an undefined variable and answer 500.
        if ($credentials === null) {
            Toastr::error(translate('messages.Invalid gateway'));

            return back();
        }

        $this->settingService->saveSmsGateway($module, $credentials, $request->all());

        return back();
    }

    /**
     * SMS cannot be switched off while OTP login or phone verification depends on it, unless
     * Firebase OTP is carrying that instead.
     */
    private function loginSetupRefusal(Request $request): ?RedirectResponse
    {
        if ($request['status'] != 0) {
            return null;
        }

        if ($this->businessSettingService->value('firebase_otp_verification') ?? 0) {
            return null;
        }

        if ($this->businessSettingService->value('otp_login_status') ?? 0) {
            Toastr::warning(translate('Otp login status is enabled in login setup. First disable from login setup.'));

            return redirect()->back();
        }

        if ($this->businessSettingService->value('phone_verification_status') ?? 0) {
            Toastr::warning(translate('Phone verification status is enabled in login setup. First disable from login setup.'));

            return redirect()->back();
        }

        return null;
    }
}
