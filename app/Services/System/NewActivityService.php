<?php

namespace App\Services\System;

use App\Models\Order;
use App\Services\BaseService;
use Modules\Rental\Entities\Trips;
use Modules\RideShare\Entities\RideRequest;
use Modules\Service\Entities\ServiceBooking;

/**
 * The newest not-yet-seen record of each kind, for the admin bell that polls for new activity.
 */
class NewActivityService extends BaseService
{

    /** The newest order nobody has looked at yet, with its type and module. */
    public function latestUncheckedOrder()
    {
        return Order::where(['checked' => 0])
            ->orderByDesc('id')
            ->first(['order_type', 'module_id']);
    }

    /** The newest rental trip nobody has looked at yet. */
    public function latestUncheckedTrip()
    {
        return Trips::where(['checked' => 0])->orderByDesc('id')->first(['module_id']);
    }

    /** The newest service booking nobody has looked at yet. */
    public function latestUncheckedBooking()
    {
        return ServiceBooking::where(['notification_checked' => 0])->orderByDesc('id')->first(['module_id']);
    }

    /** The newest ride request nobody has looked at yet. */
    public function latestUncheckedRide()
    {
        return RideRequest::where(['checked' => 0])->orderByDesc('id')->first(['module_id']);
    }
}
