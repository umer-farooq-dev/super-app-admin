<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Support\Notification\NotificationMessages;
use Tests\TestCase;

class NotificationMessagesTest extends TestCase
{
    public function test_static_messages_keep_their_exact_shape(): void
    {
        $this->assertSame(
            ['title', 'description', 'order_id', 'image', 'type'],
            array_keys(NotificationMessages::verifiedSeller()),
        );

        $this->assertSame('verified_badge', NotificationMessages::verifiedSeller()['type']);
        $this->assertSame('unblock', NotificationMessages::accountActivated()['type']);
        $this->assertSame('block', NotificationMessages::accountSuspended()['type']);
    }

    public function test_the_two_account_activation_translation_keys_stay_separate(): void
    {
        $this->assertSame(translate('messages.Account activation'), NotificationMessages::accountActivated()['title']);
        $this->assertSame(translate('Account activation'), NotificationMessages::storeAccountActivated()['title']);
    }

    public function test_the_id_key_is_not_forced_to_order_id(): void
    {
        $this->assertSame(
            ['title', 'description', 'trip_id', 'image', 'type'],
            array_keys(NotificationMessages::referralWalletCredit(50, 'Jane Doe', ['trip_id' => 1])),
            'A trip notification must not gain a spurious order_id key.',
        );

        $this->assertSame(
            ['title', 'description', 'order_id', 'image', 'type'],
            array_keys(NotificationMessages::loyaltyPointsEarned(10, ['order_id' => 3])),
        );
    }

    public function test_referral_amounts_are_currency_formatted(): void
    {
        $message = NotificationMessages::referralWalletCredit(50, 'Jane Doe', ['order_id' => 1]);

        $this->assertStringContainsString(Helpers::format_currency(50), $message['description']);
    }

    public function test_delivery_man_referral_bonus_uses_data_id_not_order_id(): void
    {
        $this->assertSame(
            ['title', 'description', 'data_id', 'image', 'type'],
            array_keys(NotificationMessages::deliveryManReferralBonus(50, 7)),
        );
    }
}
