<?php

namespace App\Support\Notification\Messages;

trait StoreMessages
{
    /** The badge is per store, so the store is named: a vendor with several cannot tell otherwise. */
    public static function verifiedSeller(string $storeName = ''): array
    {
        return self::make(
            translate('messages.Store verified'),
            translate('messages.Congratulations! Your store is now verified').($storeName !== '' ? ': '.$storeName : ''),
            ['type' => 'verified_badge'],
        );
    }
    public static function verifiedSellerRemoved(string $storeName = ''): array
    {
        return self::make(
            translate('messages.Verified badge removed'),
            translate('messages.Your store is no longer verified').($storeName !== '' ? ': '.$storeName : ''),
            ['type' => 'verified_badge'],
        );
    }
    public static function bundleCreatedByAdmin(string $bundleName): array
    {
        return self::make(
            translate('messages.New bundle'),
            translate('messages.The admin has created a bundle for your store').': '.$bundleName,
            ['type' => 'bundle'],
        );
    }

    public static function zoneDeactivated(string $zoneName): array
    {
        return self::make(
            translate('messages.Zone deactivated'),
            translate('messages.Your store\'s zone has been deactivated and can no longer receive new orders').': '.$zoneName,
            ['type' => 'zone'],
        );
    }

    public static function storeAccountActivated(): array
    {
        return self::make(
            translate('Account activation'),
            translate('messages.Your account has been activated'),
            ['type' => 'unblock'],
        );
    }
    public static function storeApplicationReviewed(bool $approved, string $storeName): array
    {
        return $approved
            ? self::make(translate('messages.Store approved'), translate('messages.Your store has been approved by admin').': '.$storeName, ['type' => 'store_approved'])
            : self::make(translate('messages.Store denied'), translate('messages.Your store has been denied by admin').': '.$storeName, ['type' => 'store_denied']);
    }
    public static function productApproved(): array
    {
        return self::make(
            translate('Product approved'),
            translate('Product request has been approved by admin'),
            ['type' => 'product_approve', 'order_status' => ''],
        );
    }
    public static function productRejected(): array
    {
        return self::make(
            translate('Product rejected'),
            translate('Product request has been rejected by admin'),
            ['type' => 'product_rejected', 'order_status' => ''],
        );
    }
    public static function advertisementCreatedByAdmin($advertisement): array
    {
        return self::make(
            translate('New advertisement'),
            translate('Admin has added a new advertisement for your store'),
            ['type' => 'advertisement', 'advertisement_id' => $advertisement->id, 'order_status' => ''],
        );
    }
    public static function advertisementNotice($advertisement, mixed $title, mixed $description): array
    {
        return self::make(
            $title,
            $description,
            ['type' => 'advertisement', 'advertisement_id' => $advertisement->id, 'order_status' => ''],
        );
    }
    public static function campaignNotice($campaign, mixed $title, mixed $description): array
    {
        return self::make(
            $title,
            $description,
            ['type' => 'campaign', 'data_id' => $campaign->id, 'order_status' => ''],
        );
    }
    public static function subscriptionCanceled(): array
    {
        return self::make(
            translate('Subscription canceled'),
            translate('Your subscription has been canceled'),
            ['type' => 'subscription', 'order_status' => ''],
        );
    }
    public static function subscriptionPlanUpdated(): array
    {
        return self::make(
            translate('Subscription plan updated'),
            translate('Your subscription plan has been updated'),
            ['type' => 'subscription', 'order_status' => ''],
        );
    }
    public static function subscriptionSuccessful(): array
    {
        return self::make(
            translate('Subscription successful'),
            translate('You are successfully subscribed'),
            ['type' => 'subscription', 'order_status' => ''],
        );
    }
    public static function storeSubscription(string $title, string $description): array
    {
        return self::make($title, $description, ['type' => 'subscription', 'order_status' => '']);
    }
    public static function prescriptionRequestReceived(int $requestId): array
    {
        return self::make(
            translate('New prescription request'),
            translate('A customer has sent a prescription request. Send your offer.'),
            ['type' => 'prescription_request', 'prescription_status' => 'pending', 'prescription_request_id' => $requestId, 'data_id' => $requestId, 'order_status' => '', 'requestId' => $requestId, 'offerId' => ''],
        );
    }
    public static function prescriptionRequestAssigned(int $requestId): array
    {
        return self::make(
            translate('New Prescription Order Assigned'),
            translate('Please review the prescription, add the prescribed items, and send an offer to the customer.'),
            ['type' => 'prescription_store_assign', 'prescription_status' => 'assigned', 'prescription_request_id' => $requestId, 'data_id' => $requestId, 'order_status' => '', 'requestId' => $requestId, 'offerId' => ''],
        );
    }
    public static function prescriptionRequestCancelled(int $requestId, ?int $offerId = null): array
    {
        return self::make(
            translate('Prescription request cancelled'),
            translate('The customer has cancelled a prescription request you sent an offer for.'),
            ['type' => 'prescription_request', 'prescription_status' => 'cancelled', 'prescription_request_id' => $requestId, 'order_status' => '', 'requestId' => $requestId, 'offerId' => $offerId ?? ''],
        );
    }
}
