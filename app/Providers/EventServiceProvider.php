<?php

namespace App\Providers;

use App\Events\Account\{
    CustomerReferralCodeUsed, CustomerRegistered, CustomerRegisteredAtPos, CustomerStatusChanged, DeliveryManApplicationReviewed,
    DeliveryManCashCollected, DeliveryManCashPaidOnline, DeliveryManLoyaltyPointsChanged, DeliveryManReferralBonusCredited,
    DeliveryManReferralCodeUsed, DeliveryManRegistered, DeliveryManStatusChanged, DeliveryManSuspendedForCashLimit,
    DeliveryManWithdrawRequestReviewed, DeliveryManWithdrawRequested, MonthlyOrderReminderDue, ProSubscriptionActivated,
    ProSubscriptionCanceled, ProSubscriptionExpired, ProSubscriptionExpiringSoon,
};
use App\Events\Order\{
    DeliveryManAssignedToOrder, OrderAcceptedByDeliveryMan, OrderDeliveryOtpRequested, OrderOfflinePaymentReviewed,
    OrderOfflinePaymentSubmitted, OrderOfflinePaymentUpdated, OrderPaidOnline, OrderPlaced, OrderRefundRequestReviewed,
    OrderRefundRequested, OrderStatusChanged, OrderSwitchedToCashOnDelivery, ParcelDeliveryChargeRefunded, PosOrderPaidFromWallet,
    RepeatOrderRescheduled,
};
use App\Events\Promotion\{
    BundleCreatedByAdmin, PromotionEnrollmentWentLive, PromotionEnrollmentWithdrawn, PromotionInvitationDeclined, PromotionInvitationSent,
    PromotionJoinRequestReviewed, PromotionJoinRequested, PromotionStoreRemoved,
};
use App\Events\Store\{
    AdvertisementCreatedByAdmin, AdvertisementRequested, AdvertisementStatusChanged, CampaignJoinRequestReviewed, CampaignJoinRequested,
    ProductRequestReviewed, StoreApplicationReviewed, StoreRegistered, StoreStatusChanged, StoreSubscriptionCanceled,
    StoreSubscriptionPurchased, StoreVerifiedBadgeChanged, StoreWithdrawRequestReviewed, StoreWithdrawRequested,
    SubscriptionPackageUpdated, VendorAccountReviewed,
};
use App\Events\Wallet\{
    CashbackCredited, LoyaltyPointsEarned, LoyaltyPointsTransferredToWallet, ReferralBonusCredited, WalletFundAddedByAdmin,
    WalletFundAddedByPayment,
};
use App\Events\MapApiCalled;
use App\Events\Pharmacy\PharmacyItemRestocked;
use App\Events\Prescription\{PrescriptionOfferSubmitted, PrescriptionRequestAssigned, PrescriptionRequestCancelled, PrescriptionRequestCreated};
use App\Events\Zone\ZoneDeactivated;
use App\Listeners\HandleClientMessage;
use App\Listeners\System\RecordMapApiUsage;
use App\Listeners\Notifications\{
    SendAdvertisementCreatedNotification, SendAdvertisementRequestNotification, SendAdvertisementStatusNotification,
    SendBundleCreatedByAdminNotification, SendCampaignJoinRequestNotification, SendCampaignJoinReviewNotification,
    SendCashOnDeliverySwitchNotification, SendCashbackNotification, SendCustomerPosRegistrationNotification,
    SendCustomerReferralCodeUsedNotification, SendCustomerRegistrationNotification, SendCustomerStatusNotification,
    SendDeliveryManApplicationReviewNotification, SendDeliveryManAssignmentNotification, SendDeliveryManCashCollectedNotification,
    SendDeliveryManCashLimitSuspensionNotification, SendDeliveryManCashPaidOnlineNotification, SendDeliveryManLoyaltyPointsNotification,
    SendDeliveryManReferralBonusNotification, SendDeliveryManReferralCodeUsedNotification, SendDeliveryManRegistrationNotification,
    SendDeliveryManStatusNotification, SendDeliveryManWithdrawRequestNotification, SendDeliveryManWithdrawReviewNotification,
    SendLoyaltyPointsNotification, SendMonthlyOrderReminderNotification, SendOfflinePaymentReviewNotification,
    SendOfflinePaymentSubmittedNotification, SendOfflinePaymentUpdatedNotification, SendOrderAcceptedByDeliveryManNotification,
    SendOrderDeliveryOtpNotification, SendOrderPaidOnlineNotification, SendOrderPlacedNotification, SendOrderStatusNotification,
    SendParcelRefundNotification, SendPosWalletPaymentNotification, SendProSubscriptionNotification, SendProductReviewNotification,
    SendPromotionEnrollmentLiveNotification, SendPromotionInvitationDeclinedNotification, SendPromotionInvitationNotification,
    SendPromotionJoinRequestNotification, SendPromotionJoinReviewNotification, SendPromotionStoreRemovedNotification,
    SendPromotionWithdrawalNotification, SendReferralBonusNotification, SendRefundRequestNotification, SendRefundRequestReviewNotification,
    SendStoreApplicationReviewNotification, SendStoreRegistrationNotification, SendStoreStatusNotification, SendVendorAccountReviewNotification,
    SendStoreSubscriptionCanceledNotification, SendStoreSubscriptionNotification, SendStoreWithdrawRequestNotification,
    SendStoreWithdrawReviewNotification, SendSubscriptionPlanUpdateNotification, SendVerifiedSellerNotification,
    SendWalletFundAddedNotification, SendZoneDeactivatedNotification, SendPrescriptionRequestNotification,
    SendPrescriptionCancelledNotification, SendPrescriptionOfferNotification, SendPrescriptionAssignedNotification,
    SendPharmacyRestockNotification, SendRepeatOrderRescheduledNotification,
};
use App\Models\{Category, DeliveryMan, Item, Order, Refund, Store};
use App\Observers\{CategoryObserver, ItemObserver, OrderObserver, StoreObserver};
use App\Observers\Erp\{DeliveryManObserver, RefundObserver, StoreObserver as ErpStoreObserver};
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Laravel\Reverb\Events\MessageReceived;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event listener mappings for the application.
     *
     * @var array
     */
    protected $listen = [
        MessageReceived::class => [
            HandleClientMessage::class,
        ],
        ReferralBonusCredited::class => [
            SendReferralBonusNotification::class,
            SendWalletFundAddedNotification::class,
        ],
        LoyaltyPointsEarned::class => [
            SendLoyaltyPointsNotification::class,
        ],
        CashbackCredited::class => [
            SendCashbackNotification::class,
        ],
        WalletFundAddedByAdmin::class => [
            SendWalletFundAddedNotification::class,
        ],
        WalletFundAddedByPayment::class => [
            SendWalletFundAddedNotification::class,
        ],
        LoyaltyPointsTransferredToWallet::class => [
            SendWalletFundAddedNotification::class,
        ],
        CustomerRegistered::class => [
            SendCustomerRegistrationNotification::class,
        ],
        CustomerRegisteredAtPos::class => [
            SendCustomerPosRegistrationNotification::class,
        ],
        CustomerReferralCodeUsed::class => [
            SendCustomerReferralCodeUsedNotification::class,
        ],
        CustomerStatusChanged::class => [
            SendCustomerStatusNotification::class,
        ],
        DeliveryManRegistered::class => [
            SendDeliveryManRegistrationNotification::class,
        ],
        DeliveryManStatusChanged::class => [
            SendDeliveryManStatusNotification::class,
        ],
        DeliveryManReferralCodeUsed::class => [
            SendDeliveryManReferralCodeUsedNotification::class,
        ],
        DeliveryManApplicationReviewed::class => [
            SendDeliveryManApplicationReviewNotification::class,
        ],
        DeliveryManSuspendedForCashLimit::class => [
            SendDeliveryManCashLimitSuspensionNotification::class,
        ],
        StoreRegistered::class => [
            SendStoreRegistrationNotification::class,
        ],
        StoreApplicationReviewed::class => [
            SendStoreApplicationReviewNotification::class,
        ],
        VendorAccountReviewed::class => [
            SendVendorAccountReviewNotification::class,
        ],
        StoreStatusChanged::class => [
            SendStoreStatusNotification::class,
        ],
        StoreWithdrawRequested::class => [
            SendStoreWithdrawRequestNotification::class,
        ],
        StoreWithdrawRequestReviewed::class => [
            SendStoreWithdrawReviewNotification::class,
        ],
        DeliveryManWithdrawRequested::class => [
            SendDeliveryManWithdrawRequestNotification::class,
        ],
        DeliveryManWithdrawRequestReviewed::class => [
            SendDeliveryManWithdrawReviewNotification::class,
        ],
        CampaignJoinRequested::class => [
            SendCampaignJoinRequestNotification::class,
        ],
        CampaignJoinRequestReviewed::class => [
            SendCampaignJoinReviewNotification::class,
        ],
        ProductRequestReviewed::class => [
            SendProductReviewNotification::class,
        ],
        AdvertisementRequested::class => [
            SendAdvertisementRequestNotification::class,
        ],
        AdvertisementCreatedByAdmin::class => [
            SendAdvertisementCreatedNotification::class,
        ],
        AdvertisementStatusChanged::class => [
            SendAdvertisementStatusNotification::class,
        ],
        StoreSubscriptionPurchased::class => [
            SendStoreSubscriptionNotification::class,
        ],
        StoreSubscriptionCanceled::class => [
            SendStoreSubscriptionCanceledNotification::class,
        ],
        SubscriptionPackageUpdated::class => [
            SendSubscriptionPlanUpdateNotification::class,
        ],
        OrderStatusChanged::class => [
            SendOrderStatusNotification::class,
        ],
        OrderPlaced::class => [
            SendOrderStatusNotification::class,
            SendOrderPlacedNotification::class,
        ],
        OrderPaidOnline::class => [
            SendOrderStatusNotification::class,
            SendOrderPaidOnlineNotification::class,
        ],
        OrderSwitchedToCashOnDelivery::class => [
            SendOrderStatusNotification::class,
            SendCashOnDeliverySwitchNotification::class,
        ],
        OrderOfflinePaymentSubmitted::class => [
            SendOfflinePaymentSubmittedNotification::class,
        ],
        OrderOfflinePaymentUpdated::class => [
            SendOfflinePaymentUpdatedNotification::class,
        ],
        OrderOfflinePaymentReviewed::class => [
            SendOfflinePaymentReviewNotification::class,
        ],
        OrderRefundRequested::class => [
            SendRefundRequestNotification::class,
        ],
        OrderRefundRequestReviewed::class => [
            SendRefundRequestReviewNotification::class,
        ],
        RepeatOrderRescheduled::class => [
            SendRepeatOrderRescheduledNotification::class,
        ],
        ParcelDeliveryChargeRefunded::class => [
            SendParcelRefundNotification::class,
        ],
        DeliveryManAssignedToOrder::class => [
            SendDeliveryManAssignmentNotification::class,
        ],
        OrderAcceptedByDeliveryMan::class => [
            SendOrderAcceptedByDeliveryManNotification::class,
        ],
        OrderDeliveryOtpRequested::class => [
            SendOrderDeliveryOtpNotification::class,
        ],
        PosOrderPaidFromWallet::class => [
            SendPosWalletPaymentNotification::class,
        ],
        DeliveryManCashCollected::class => [
            SendDeliveryManCashCollectedNotification::class,
        ],
        DeliveryManCashPaidOnline::class => [
            SendDeliveryManCashPaidOnlineNotification::class,
        ],
        DeliveryManLoyaltyPointsChanged::class => [
            SendDeliveryManLoyaltyPointsNotification::class,
        ],
        DeliveryManReferralBonusCredited::class => [
            SendDeliveryManReferralBonusNotification::class,
        ],
        PromotionJoinRequested::class => [
            SendPromotionJoinRequestNotification::class,
        ],
        PromotionInvitationSent::class => [
            SendPromotionInvitationNotification::class,
        ],
        PromotionJoinRequestReviewed::class => [
            SendPromotionJoinReviewNotification::class,
        ],
        PromotionEnrollmentWentLive::class => [
            SendPromotionEnrollmentLiveNotification::class,
        ],
        PromotionInvitationDeclined::class => [
            SendPromotionInvitationDeclinedNotification::class,
        ],
        PromotionEnrollmentWithdrawn::class => [
            SendPromotionWithdrawalNotification::class,
        ],
        PromotionStoreRemoved::class => [
            SendPromotionStoreRemovedNotification::class,
        ],
        BundleCreatedByAdmin::class => [
            SendBundleCreatedByAdminNotification::class,
        ],
        ZoneDeactivated::class => [
            SendZoneDeactivatedNotification::class,
        ],
        StoreVerifiedBadgeChanged::class => [
            SendVerifiedSellerNotification::class,
        ],
        ProSubscriptionActivated::class => [
            SendProSubscriptionNotification::class,
        ],
        ProSubscriptionCanceled::class => [
            SendProSubscriptionNotification::class,
        ],
        ProSubscriptionExpiringSoon::class => [
            SendProSubscriptionNotification::class,
        ],
        ProSubscriptionExpired::class => [
            SendProSubscriptionNotification::class,
        ],
        MonthlyOrderReminderDue::class => [
            SendMonthlyOrderReminderNotification::class,
        ],
        MapApiCalled::class => [
            RecordMapApiUsage::class,
        ],
        PrescriptionRequestCreated::class => [
            SendPrescriptionRequestNotification::class,
        ],
        PrescriptionRequestCancelled::class => [
            SendPrescriptionCancelledNotification::class,
        ],
        PrescriptionOfferSubmitted::class => [
            SendPrescriptionOfferNotification::class,
        ],
        PrescriptionRequestAssigned::class => [
            SendPrescriptionAssignedNotification::class,
        ],
        PharmacyItemRestocked::class => [
            SendPharmacyRestockNotification::class,
        ],
    ];

    /**
     * Register any events for your application.
     *
     * @return void
     */
    public function boot()
    {
        Order::observe(OrderObserver::class);
        Item::observe(ItemObserver::class);
        Category::observe(CategoryObserver::class);
        Store::observe(StoreObserver::class);
        Store::observe(ErpStoreObserver::class);
        DeliveryMan::observe(DeliveryManObserver::class);
        Refund::observe(RefundObserver::class);
    }
}
