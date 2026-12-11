<?php

namespace App\Support\Notification;

use App\Traits\Notification\SmsGatewayTrait;
use Illuminate\Support\Facades\Log;
use Modules\Gateways\Traits\SmsGateway;

class Sms
{
    use SmsGatewayTrait;

    public static function deliver(mixed $phone, mixed $token): string
    {
        return self::gatewayPublished()
            ? SmsGateway::send($phone, $token)
            : self::send($phone, $token);
    }

    public static function delivered(mixed $phone, mixed $token): bool
    {
        return self::deliver($phone, $token) === 'success';
    }

    public static function gatewayPublished(): bool
    {
        if ((int) (config('get_payment_publish_status')[0]['is_published'] ?? 0) !== 1) {
            return false;
        }

        if (trait_exists(SmsGateway::class)) {
            return true;
        }

        Log::channel(NotificationConfig::logChannel())->warning('sms.gateways_addon_incomplete');

        return false;
    }
}
