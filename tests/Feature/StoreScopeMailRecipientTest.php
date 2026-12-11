<?php

namespace Tests\Feature;

use App\Jobs\Notification\SendMailNotification;
use App\Mail\VendorCampaignRequestMail;
use App\Mail\VendorProductMail;
use App\Models\Admin;
use App\Models\Campaign;
use App\Models\Store;
use App\Models\Vendor;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A store's own notifications -- campaign join request / approved / rejected, item approved /
 * rejected -- are mailed to the store's email, as its subscription and advertisement mail are
 * (settled 2026-11-11). They used to go to the vendor's account email, a different inbox once a
 * vendor runs several stores.
 */
class StoreScopeMailRecipientTest extends TestCase
{
    use DatabaseTransactions;

    private Vendor $vendor;

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();

        $template = Store::withoutGlobalScopes()->approved()->withModuleType('food')->orderBy('id')->first()
            ?? $this->markTestSkipped('dataset needs an approved food store');

        $this->vendor = Vendor::forceCreate([
            'f_name' => 'Mail', 'l_name' => 'Owner', 'email' => 'owner-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999), 'password' => bcrypt('Secret#12345'),
            'approval_status' => Vendor::APPROVAL_APPROVED, 'status' => 1, 'login_remember_token' => Str::random(40),
        ]);

        $raw = (array) DB::table('stores')->where('id', $template->id)->first();
        unset($raw['id']);
        $this->store = Store::withoutGlobalScopes()->findOrFail(DB::table('stores')->insertGetId(array_merge($raw, [
            'vendor_id' => $this->vendor->id, 'name' => 'Mail store '.Str::random(4),
            'phone' => '+8801'.random_int(100000000, 999999999), 'email' => 'store-'.Str::random(8).'@example.test',
            'slug' => 'mail-store-'.Str::random(8), 'approval_status' => Store::APPROVAL_APPROVED, 'status' => 1,
            'store_business_model' => 'commission', 'created_at' => now(), 'updated_at' => now(),
        ])));

        // Every gate on: mail, the store templates, the store's own toggles.
        config(['mail.status' => true]);
        foreach (['campaign_request_mail_status_store', 'campaign_approve_mail_status_store', 'campaign_deny_mail_status_store', 'product_approve_mail_status_store', 'product_deny_mail_status_store'] as $key) {
            DB::table('business_settings')->updateOrInsert(['key' => $key], ['value' => '1']);
        }
        \App\CentralLogics\Helpers::clearBusinessSettingsCache();

        Queue::fake();
    }

    public function test_campaign_join_approve_and_reject_mail_the_store(): void
    {
        $campaign = Campaign::withoutGlobalScopes()->where('module_id', $this->store->module_id)->first()
            ?? $this->markTestSkipped('dataset needs a campaign of the store\'s module');

        $this->actingAs($this->vendor, 'vendor')->withSession([
            'login_remember_token' => $this->vendor->login_remember_token, StoreContext::SESSION_KEY => $this->store->id,
        ])->get(route('vendor.campaign.add-store', [$campaign->id, $this->store->id]))->assertRedirect();

        $admin = Admin::where('role_id', 1)->orderBy('id')->firstOrFail();
        foreach (['confirmed', 'rejected'] as $status) {
            $this->actingAs($admin, 'admin')->withSession(['login_remember_token' => $admin->login_remember_token])
                ->get(route('admin.campaign.store_confirmation', [$campaign->id, $this->store->id, $status]))->assertRedirect();
        }

        $this->assertSame(['pending', 'approved', 'denied'], $this->mailedStatuses(VendorCampaignRequestMail::class));
    }

    public function test_an_item_rejection_mails_the_store(): void
    {
        // Approval mails through the same listener line; rejection is the one with a light route.
        $raw = (array) (DB::table('temp_products')->first() ?? $this->markTestSkipped('dataset needs an item request to copy'));
        unset($raw['id']);
        $request = DB::table('temp_products')->insertGetId(array_merge($raw, ['store_id' => $this->store->id, 'is_rejected' => 0, 'created_at' => now(), 'updated_at' => now()]));

        $admin = Admin::where('role_id', 1)->orderBy('id')->firstOrFail();
        $this->actingAs($admin, 'admin')->withSession(['login_remember_token' => $admin->login_remember_token])
            ->get(route('admin.item.deny', ['id' => $request, 'note' => 'probe']))->assertRedirect();

        $this->assertSame(['denied'], $this->mailedStatuses(VendorProductMail::class));
    }

    /** The statuses mailed to the store, in order -- and nothing of this kind to the owner's inbox. */
    private function mailedStatuses(string $mailable): array
    {
        $jobs = collect(Queue::pushed(SendMailNotification::class))->filter(fn ($job) => $job->mailable instanceof $mailable);

        $this->assertNotEmpty($jobs, 'the mail is queued');
        $this->assertSame([$this->store->email], $jobs->pluck('recipient')->unique()->values()->all(), 'to the store, not the vendor\'s account');

        // The test transaction replays earlier after-commit callbacks, so a status can repeat.
        return $jobs->map(fn ($job) => (fn () => $this->status)->call($job->mailable))->unique()->values()->all();
    }
}
