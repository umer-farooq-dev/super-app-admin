<?php

namespace App\Services\System;

use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * The checks on the admin's business-settings screens, moved out of `BusinessSettingsController` (doc section 135).
 *
 * Each method returns the validator UNEVALUATED, and the controller keeps asking it where it always did. That is the point of a service
 * here and not a FormRequest: every one of these runs behind something that must come first (the demo-mode refusal and the request
 * clean-up before the units, the empty-language branch before the ride-share messages, the landing-page switch before the three landing
 * checks), and one of them has the controller add its own error to the same validator. The bodies, comments and messages are the
 * controller's, moved verbatim.
 */
class BusinessSettingsValidation
{
    private const NOTIFICATION_MESSAGE_MAX = 255;

    /** The units a business-info save must name (TC_02). */
    public function units(Request $request): ValidatorContract
    {
        return Validator::make($request->all(), [
            'distance_unit' => 'required|in:km,mi',
            'weight_unit' => 'required|in:kg,lb',
            'dimension_unit' => 'required|in:cm,in',
        ], [
            'distance_unit.required' => translate('messages.Please_select_a_distance_unit'),
            'distance_unit.in' => translate('messages.Please_select_a_distance_unit'),
            'weight_unit.required' => translate('messages.Please_select_a_weight_unit'),
            'weight_unit.in' => translate('messages.Please_select_a_weight_unit'),
            'dimension_unit.required' => translate('messages.Please_select_a_dimension_unit'),
            'dimension_unit.in' => translate('messages.Please_select_a_dimension_unit'),
        ]);
    }

    /** The ride-share notification texts: the rules are built from the notification list, and the default-language text of every switched-on one is required. */
    public function rideShareMessages(Request $request, array $notificationUserTypes, mixed $defaultLangIndex): ValidatorContract
    {
        $messageRules = [];
        $messageAttributes = [];
        $enabledKeys = [];

        foreach ($notificationUserTypes as $userType => $notificationsArray) {
            foreach ($notificationsArray as $notificationConfig) {
                $inputKey = $userType.'_'.$notificationConfig['key'];

                $messageRules[$inputKey.'_message'] = ['nullable', 'array'];
                $messageRules[$inputKey.'_message.*'] = ['nullable', 'string', 'max:'.self::NOTIFICATION_MESSAGE_MAX];
                $messageAttributes[$inputKey.'_message.*'] = translate($notificationConfig['value']);

                if ($request->has($inputKey.'_status')) {
                    $enabledKeys[$inputKey] = translate($notificationConfig['value']);
                }
            }
        }

        $validator = Validator::make($request->all(), $messageRules, [], $messageAttributes);

        $validator->after(function ($validator) use ($request, $enabledKeys, $defaultLangIndex) {
            foreach ($enabledKeys as $inputKey => $label) {
                $message = $request->input($inputKey.'_message')[$defaultLangIndex] ?? null;

                if (trim((string) $message) !== '') {
                    continue;
                }

                $validator->errors()->add(
                    $inputKey.'_message.'.$defaultLangIndex,
                    translate('Write a message for :name or switch it off', ['name' => $label]),
                );
            }
        });

        return $validator;
    }

    /** How the custom landing page is integrated. */
    public function landingMode(Request $request): ValidatorContract
    {
        return Validator::make($request->all(), [
            'landing_integration_via' => 'required|in:url,file_upload,none',
        ]);
    }

    /** The redirect URL of a landing page integrated by URL. */
    public function landingUrl(Request $request): ValidatorContract
    {
        return Validator::make($request->all(), [
            'redirect_url' => 'required|url',
        ]);
    }

    /** The zip of a landing page integrated by file upload; the controller adds its own error when no zip exists yet. */
    public function landingZip(Request $request): ValidatorContract
    {
        return Validator::make($request->all(), [
            'file_upload' => 'required_if:file_exist,0|mimes:zip',
        ],[
            'file_upload.required_if' => translate('messages.Zip file is required'),
        ]);
    }
}
