<?php

namespace App\Http\Controllers;

use App\Events\Account\DeliveryManRegistered;
use App\Events\Account\DeliveryManReferralCodeUsed;
use App\Rules\PhoneNumber;
use App\Rules\EmailAddress;
use App\Rules\StrongPassword;
use App\Models\DeliveryMan;
use Illuminate\Http\Request;
use App\Services\Auth\RecaptchaService;
use Gregwar\Captcha\CaptchaBuilder;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Support\Facades\Session;
use Modules\RideShare\Entities\RiderDetail;
use Modules\RideShare\Services\User\DriverLevelService;
use App\Support\Storage\FileStorage;
use Illuminate\Support\Facades\Log;
use App\Services\System\DataSettingService;
use App\Services\DeliveryMan\DeliveryManService;

class RiderRegistrationController extends Controller
{
    public function create()
    {
        if (!addon_published_status('RideShare')) {
            abort(404);
        }

        $settings = app(DataSettingService::class)->findByTypeAndKey('ride_share_business_settings', 'toggle_rider_registration');

        if (!isset($settings) || $settings->value == '0') {
            Toastr::error(translate('messages.Rider registration is disabled'));
            return back();
        }

        $custome_recaptcha = new CaptchaBuilder;
        $custome_recaptcha->build();
        Session::put('six_captcha', $custome_recaptcha->getPhrase());

        $captcha = app(RecaptchaService::class)->viewData($custome_recaptcha, '');

        return view('rider-registration', compact('captcha'));
    }

    public function store(Request $request)
    {
        if (!addon_published_status('RideShare')) {
            abort(404);
        }

        $settings = app(DataSettingService::class)->findByTypeAndKey('ride_share_business_settings', 'toggle_rider_registration');

        if (!isset($settings) || $settings->value == '0') {
            Toastr::error(translate('messages.Rider registration is disabled'));
            return back();
        }

        if ($request->referral_code) {
            $referal_user = app(DeliveryManService::class)->findRiderByRefCode($request->referral_code);
            if (!$referal_user || !$referal_user->status) {
                Toastr::error(translate('Referer code not found'));
                return back()->withInput();
            }
            DeliveryManReferralCodeUsed::dispatch($referal_user);
        }

        // One gate for every captcha-bearing form; see RecaptchaService::guard().
        if ($captchaError = app(RecaptchaService::class)->guard($request)) {
            Toastr::error($captchaError);
            return back()->withInput();
        }

        $request->validate([
            'f_name' => 'required|max:100',
            'l_name' => 'nullable|max:100',
            'identity_number' => 'required|max:30',
            'email' => EmailAddress::rules('required', 'delivery_men'),
            'phone' => PhoneNumber::rules('required', 'delivery_men'),
            'zone_id' => 'required',
            'password' => StrongPassword::rules('required'),
        ], [
            'f_name.required' => translate('messages.First name is required'),
            'zone_id.required' => translate('messages.Select a zone'),
            'vehicle_id.required' => translate('messages.Select a vehicle'),
        ]);

        if ($request->has('image')) {
            $image_name = FileStorage::upload('delivery-man/', $request->file('image'));
        } else {
            $image_name = 'def.png';
        }

        $id_img_names = [];
        if (!empty($request->file('identity_image'))) {
            foreach ($request->identity_image as $img) {
                $identity_image = FileStorage::upload('delivery-man/', $img);
                array_push($id_img_names, ['img' => $identity_image, 'storage' => FileStorage::getDisk()]);
            }
            $identity_image = json_encode($id_img_names);
        } else {
            $identity_image = json_encode([]);
        }

        $firstLevel = app(DriverLevelService::class)->firstLevel();
        if (!$firstLevel) {
            Toastr::error(translate('messages.Rider level not found'));
            return back()->withInput();
        }

        $dm = new DeliveryMan();
        $dm->f_name = $request->f_name;
        $dm->l_name = $request->l_name;
        $dm->email = $request->email;
        $dm->phone = $request->phone;
        $dm->identity_number = $request->identity_number;
        $dm->identity_type = $request->identity_type;
        $dm->vehicle_id = $request->vehicle_id;
        $dm->zone_id = $request->zone_id;
        $dm->identity_image = $identity_image;
        $dm->image = $image_name;
        $dm->active = 0;
        $dm->earning = 1;
        $dm->is_ride = 1;
        $dm->is_delivery = 0;
        $dm->password = bcrypt($request->password);
        $dm->application_status = 'pending';
        $dm->ref_by = $referal_user?->id ?? null;
        $dm->ref_code = app(DeliveryManService::class)->newReferralCode();
        $dm->save();

        $riderDetails = new RiderDetail();
        $riderDetails->user_id = $dm->id;
        $riderDetails->user_level_id = $firstLevel->id;
        $riderDetails->is_online = false;
        $riderDetails->availability_status = 'unavailable';
        $riderDetails->save();

        try {
            DeliveryManRegistered::dispatch($dm);
        } catch (\Exception $ex) {
            Log::error('rider_registration_controller.store_failed', [
                'error' => $ex->getMessage(),
                'file' => $ex->getFile().':'.$ex->getLine(),
            ]);
        }

        Toastr::success(translate('messages.Application placed successfully'));
        return redirect()->route('home');
    }
}
