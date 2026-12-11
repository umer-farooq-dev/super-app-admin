<?php

namespace Tests\Feature;

use App\Models\BusinessSetting;
use App\Models\NotificationSetting;
use App\Models\User;
use App\Support\Notification\Fcm\FcmTokenResolver;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationRouter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class TempNotifDiagTest extends TestCase
{
    use DatabaseTransactions;

    public function test_which_condition_is_false(): void
    {
        foreach (['customer_referral_bonus_earning', 'customer_loyalty_point_earning',
                  'customer_add_fund_to_wallet', 'customer_cashback'] as $key) {
            NotificationSetting::where('key', $key)->delete();
            NotificationSetting::create([
                'type' => 'customer', 'key' => $key, 'module_type' => 'all',
                'title' => 'diag', 'mail_status' => 'active',
                'push_notification_status' => 'active', 'sms_status' => 'inactive',
            ]);
        }
        config()->set('mail.status', 1);
        BusinessSetting::updateOrCreate(['key' => 'add_fund_mail_status_user'], ['value' => '1']);
        NotificationGate::flush();

        $user = new User;
        $user->forceFill(['id' => 7, 'f_name' => 'D', 'l_name' => 'P', 'email' => 'd@p.test',
            'cm_firebase_token' => 'a-valid-token']);

        fwrite(STDERR, sprintf("\n  gate allows(customer, customer_add_fund_to_wallet, push) = %s\n",
            var_export(NotificationGate::allows('customer', 'customer_add_fund_to_wallet', 'push_notification_status'), true)));
        fwrite(STDERR, sprintf("  FcmTokenResolver::isUsable('a-valid-token') = %s\n",
            var_export(FcmTokenResolver::isUsable('a-valid-token'), true)));
        fwrite(STDERR, sprintf("  canReachCustomer = %s\n",
            var_export(NotificationRouter::canReachCustomer('a-valid-token', 7), true)));
        fwrite(STDERR, sprintf("  canSendMail(add_fund_mail_status_user, customer, customer_add_fund_to_wallet) = %s\n",
            var_export(NotificationGate::canSendMail('add_fund_mail_status_user', 'customer', 'customer_add_fund_to_wallet'), true)));

        $row = NotificationSetting::where('type', 'customer')->where('key', 'customer_add_fund_to_wallet')->first();
        fwrite(STDERR, sprintf("  seeded row: module_type=%s push=%s mail=%s\n",
            var_export($row?->module_type, true), var_export($row?->push_notification_status, true), var_export($row?->mail_status, true)));
        fwrite(STDERR, '  how many rows share that type+key: '
            .NotificationSetting::where('type', 'customer')->where('key', 'customer_add_fund_to_wallet')->count()."\n");

        $this->assertTrue(true);
    }
}
