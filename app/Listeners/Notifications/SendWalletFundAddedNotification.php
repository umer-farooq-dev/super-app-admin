<?php

namespace App\Listeners\Notifications;

use App\Events\Wallet\LoyaltyPointsTransferredToWallet;
use App\Events\Wallet\ReferralBonusCredited;
use App\Events\Wallet\WalletFundAddedByAdmin;
use App\Events\Wallet\WalletFundAddedByPayment;
use App\Jobs\Notification\SendMailNotification;
use App\Mail\AddFundToWallet;
use App\Models\WalletTransaction;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;

class SendWalletFundAddedNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(ReferralBonusCredited|WalletFundAddedByAdmin|WalletFundAddedByPayment|LoyaltyPointsTransferredToWallet $event): void
    {
        $user = $event->user;
        $occurrence = $event->transaction instanceof WalletTransaction ? $event->transaction->id : null;

        if (NotificationGate::allows('customer', 'customer_add_fund_to_wallet', 'push_notification_status') && NotificationRouter::canReachCustomer($user->cm_firebase_token, $user->id)) {
            $data = NotificationMessages::fundAddedToWallet();

            NotificationRouter::toCustomer($user->cm_firebase_token, $user->id, $data, context: ['occurrence' => $occurrence]);
            $this->userNotifications->record($user->id, $data, occurrence: $occurrence);
        }

        if ($event->transaction instanceof WalletTransaction
            && NotificationGate::canSendMail('add_fund_mail_status_user', 'customer', 'customer_add_fund_to_wallet')) {
            SendMailNotification::to(
                $user->getRawOriginal('email'),
                new AddFundToWallet($event->transaction),
                context: ['event' => 'wallet.fund_added', 'user_id' => $user->id, 'occurrence' => $occurrence],
            );
        }
    }
}
