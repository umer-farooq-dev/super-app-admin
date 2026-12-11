<?php

namespace App\Services\System;

use App\Models\UserNotification;
use App\Services\BaseService;
use App\Support\Notification\NotificationConfig;
use App\Support\Notification\NotificationGate;
use Illuminate\Support\Facades\Log;

class UserNotificationService extends BaseService
{
    public function feedQuery(mixed $ownerColumn, mixed $ownerId, mixed $dateColumn, mixed $cutoff, mixed $sourceFlag): mixed
    {
        return UserNotification::where($ownerColumn, $ownerId)
            ->where($dateColumn, '>=', $cutoff)
            ->selectRaw('id, ' . $sourceFlag . ' as feed_source, ' . $dateColumn . ' as feed_at');
    }

    /**
     * One of a vendor's own notifications, or null.
     *
     * The `vendor_id` filter is the authorization — the id arrives from the URL.
     */
    public function findForVendor(mixed $id, mixed $vendorId): ?UserNotification
    {
        return UserNotification::where('vendor_id', $vendorId)->find($id);
    }

    public function getByIds(array $ids, array $columns): mixed
    {
        return UserNotification::whereIn('id', $ids)->select($columns)->get()->keyBy('id');
    }

    public function record(mixed $userId, array $data, ?string $orderType = null, mixed $occurrence = null): void
    {
        $this->save(owner: ['user_id' => $userId], data: $data, orderType: $orderType, occurrence: $occurrence);
    }

    public function recordForDeliveryMan(mixed $deliveryManId, array $data, ?string $orderType = null, mixed $occurrence = null): void
    {
        $this->save(owner: ['delivery_man_id' => $deliveryManId], data: $data, orderType: $orderType, occurrence: $occurrence);
    }

    public function recordForVendor(mixed $vendorId, array $data, ?string $orderType = null, mixed $occurrence = null): void
    {
        // The store it is about, when it is about one, so the feed can be read per store.
        $this->save(owner: ['vendor_id' => $vendorId], data: $data, orderType: $orderType, occurrence: $occurrence,
            extra: ['store_id' => $data['store_id'] ?? null]);
    }

    public function recordForServiceman(mixed $servicemanId, array $data, ?string $orderType = null, mixed $occurrence = null): void
    {
        $this->save(owner: ['serviceman_id' => $servicemanId], data: $data, orderType: $orderType, occurrence: $occurrence);
    }

    private function save(array $owner, array $data, ?string $orderType, mixed $occurrence, array $extra = []): void
    {
        $ownerId = reset($owner);

        if (blank($ownerId) || is_bool($ownerId) || (is_numeric($ownerId) && (int) $ownerId <= 0)) {
            return;
        }

        if (! NotificationGate::isFirstSend('feed:'.json_encode($owner), sha1($orderType.'|'.json_encode($data).'|'.$occurrence), ['owner' => array_key_first($owner), 'kind' => 'feed_row'])) {
            return;
        }

        try {
            UserNotification::create(array_filter(
                $owner + $extra + [
                    'data' => json_encode($data),
                    'order_type' => $orderType,
                ],
                fn ($value) => $value !== null,
            ));
        } catch (\Throwable $exception) {
            Log::channel(NotificationConfig::logChannel())->error('user_notification.write_failed', [
                'owner' => array_key_first($owner),
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
