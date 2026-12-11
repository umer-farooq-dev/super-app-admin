<?php

namespace App\Http\Controllers\Admin;

use App\Services\Payment\SettingService;
use App\Services\System\BusinessSettingService;
use App\Support\Storage\FileStorage;
use App\Rules\PhoneNumber;
use App\Rules\EmailAddress;
use App\Rules\StrongPassword;
use App\Http\Controllers\Controller;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use App\Support\Cache\ApiCache;
use Illuminate\Support\Str;
use App\Services\System\MaintenanceModeService;
use App\Support\Notification\NotificationMessages;
use App\Services\System\NewActivityService;
use App\Services\Admin\AdminService;
use App\Services\System\DataSettingService;

class SystemController extends Controller
{

    public function store_data()
    {
        $new_order = 0;
        $type = 'store_order';
        $module_id = 0;

        $order = app(NewActivityService::class)->latestUncheckedOrder();

        if ($order) {
            $new_order = 1;
            $type = $order->order_type === 'parcel' ? 'parcel' : 'store_order';
            $module_id = $order->module_id;
        } elseif (addon_published_status('Rental') && ($trip = app(NewActivityService::class)->latestUncheckedTrip())) {
            $new_order = 1;
            $type = 'trip';
            $module_id = $trip->module_id;
        } elseif (addon_published_status('Service') && ($booking = app(NewActivityService::class)->latestUncheckedBooking())) {
            $new_order = 1;
            $type = 'service_booking';
            $module_id = $booking->module_id;
        } elseif (addon_published_status('RideShare') && ($ride = app(NewActivityService::class)->latestUncheckedRide())) {
            $new_order = 1;
            $type = 'ride_request';
            $module_id = $ride->module_id;
        }

        return response()->json([
            'success' => 1,
            'data' => [
                'new_order' => $new_order,
                'type' => $type,
                'module_id' => $module_id,
            ],
        ]);
    }

    public function settings()
    {
        return view('admin-views.settings');
    }

    public function settings_update(Request $request)
    {
        $request->validate([
            'f_name' => 'required',
            'l_name' => 'required',
            'email' => EmailAddress::rules('required', 'admins,email,' . auth('admin')->id()),
            'phone' => PhoneNumber::rules('required', 'admins,phone,' . auth('admin')->id()),
        ], [
            'f_name.required' => translate('messages.First name is required'),
            'l_name.required' => translate('messages.Last name is required'),
        ]);

        $admin = app(AdminService::class)->findWithStorage(auth('admin')->id());

        if ($request->has('image')) {
            $image_name = FileStorage::update('admin/', $admin->image, $request->file('image'));
        } else {
            $image_name = $admin['image'];
        }


        $admin->f_name = $request->f_name;
        $admin->l_name = $request->l_name;

        if($admin->email != $request->email){
            $login_remember_token= Str::random(60);
            $admin->login_remember_token =  $login_remember_token;
            session(['login_remember_token' => $login_remember_token]);
        }
        $admin->email = $request->email;
        $admin->phone = $request->phone;
        $admin->image = $image_name;
        $admin->save();
        Toastr::success(translate('Updated successfully'));
        return back();
    }

    public function settings_password_update(Request $request)
    {
        $request->validate([
            'password' => StrongPassword::rules('required', ['same:confirm_password']),
            'confirm_password' => 'required',
        ]);

        $admin = app(AdminService::class)->findWithStorage(auth('admin')->id());
        $admin->password = bcrypt($request['password']);
        $login_remember_token= Str::random(60);
        $admin->login_remember_token =  $login_remember_token;
        $admin->save();
        session(['login_remember_token' => $login_remember_token]);
        Toastr::success(translate('Updated successfully'));
        return back();
    }


    public function landing_page()
    {
        $landing_page = app(BusinessSettingService::class)->findRowByKey('landing_page');
        if (isset($landing_page) == false) {
            // The old helper read only key and value, so the timestamps passed here were
            // already being discarded before this swap.
            app(BusinessSettingService::class)->saveValue('landing_page', 1);
        } else {
            app(BusinessSettingService::class)->saveValue('landing_page', $landing_page->value == 1 ? 0 : 1);
        }

        if (isset($landing_page) && $landing_page->value) {
            return response()->json(['message' => translate('Landing page is off.')]);
        }
        return response()->json(['message' => translate('Landing page is on.')]);
    }
    public function system_currency(Request $request)
    {
        $currency_check=app(SettingService::class)->checkCurrency($request['currency']);
        if( $currency_check !== true ){
        return response()->json(['data'=> payment_method_label($currency_check) ],200);
        }
        return response()->json([],200);
    }

    public function maintenance_mode(Request $request)
    {
        if (getEnvMode() === 'demo') {
            Toastr::warning('Sorry! You can not enable maintainance mode in demo!');
            return back();
        }

        $previousSystems = json_decode(
            app(DataSettingService::class)->maintenanceSystemSetupValue(),
            true
        );

        $maintenanceMode = app(BusinessSettingService::class)->firstOrNewRowByKey('maintenance_mode');

        if ($request->maintenance_mode_off == 1) {
            $maintenanceMode->value = 0;
            $maintenanceMode->save();
            ApiCache::forget('maintenance');
            ApiCache::bust('data_setting');

            app(DataSettingService::class)->clearMaintenanceSettings();

            app(MaintenanceModeService::class)->notifySystems(systems: $previousSystems, notification: NotificationMessages::maintenanceOver());

            Toastr::success(translate('messages.Maintenance is off'));
            return back();
        }

        if ($request->maintenance_duration !== 'until_change') {
            $start = Carbon::parse($request->start_date);
            $end   = Carbon::parse($request->end_date);
            if ($start->gte($end)) {
                Toastr::error(translate('Sorry! Start date cannot be greater than end date.'));
                return back();
            }
        }

        $systems = ['vendor_panel', 'user_mobile_app', 'react_website', 'deliveryman_app', 'vendor_app', 'rider_app', 'serviceman_app', 'vendor_storefront'];
        $selectedSystems = array_values(array_filter($systems, fn($s) => $request->has($s)));

        if (empty($selectedSystems)) {
            Toastr::error(translate('messages.You must select a system for maintenance'));
            return back();
        }

        $wasActive = $maintenanceMode->value == 1;
        $maintenanceMode->value = 1;
        $maintenanceMode->save();

        app(DataSettingService::class)->saveMaintenanceSetting('maintenance_system_setup', json_encode($selectedSystems));

        app(DataSettingService::class)->saveMaintenanceSetting('maintenance_duration_setup', json_encode([
                'maintenance_duration' => $request->maintenance_duration,
                'start_date'           => $request->start_date,
                'end_date'             => $request->end_date,
            ]));

        app(DataSettingService::class)->saveMaintenanceSetting('maintenance_message_setup', json_encode([
                'business_number'     => $request->has('business_number') ? 1 : 0,
                'business_email'      => $request->has('business_email') ? 1 : 0,
                'maintenance_message' => $request->maintenance_message,
                'message_body'        => $request->message_body,
            ]));

        ApiCache::put('maintenance', null, [
            'status'               => 1,
            'start_date'           => $request->start_date,
            'end_date'             => $request->end_date,
            'vendor_panel'         => in_array('vendor_panel', $selectedSystems),
            'maintenance_duration' => $request->maintenance_duration,
        ], now()->addYears(1));
        ApiCache::bust('data_setting');

        $notifySystems = $wasActive ? array_diff($selectedSystems, $previousSystems) : $selectedSystems;
        if (!empty($notifySystems)) {
            app(MaintenanceModeService::class)->notifySystems(systems: array_values($notifySystems), notification: NotificationMessages::maintenanceStarted());
        }

        $removedSystems = array_diff($previousSystems, $selectedSystems);
        if (!empty($removedSystems)) {
            app(MaintenanceModeService::class)->notifySystems(systems: array_values($removedSystems), notification: NotificationMessages::maintenanceOver());
        }

        Toastr::success(translate('messages.Maintenance mode settings updated'));
        return back();
    }
}
