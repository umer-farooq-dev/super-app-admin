<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Models\Conversation;
use App\Models\EmployeeRole;
use App\Models\Message;
use App\Models\Store;
use App\Models\User;
use App\Models\UserInfo;
use App\Models\Vendor;
use App\Models\VendorEmployee;
use App\Broadcasting\ConversationChannel;
use App\Services\Chat\ConversationService;
use App\Services\Chat\UserInfoService;
use App\Support\Notification\NotificationPayload;
use App\Support\Notification\Reverb\ReverbChannels;
use App\Support\Notification\VendorAudience;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 6 of the multi-store plan: each store chats as itself, the vendor talks to the admin as
 * themselves, and vendor-side notifications name their store and reach its employees
 * (decisions #27, #33).
 */
class VendorChatPerStoreTest extends TestCase
{
    use DatabaseTransactions;

    private Vendor $vendor;

    private Store $first;

    private Store $second;

    private User $customer;

    private UserInfoService $identities;

    protected function setUp(): void
    {
        parent::setUp();

        $template = Store::withoutGlobalScopes()
            ->whereHas('module', fn ($q) => $q->whereIn('module_type', ['grocery', 'food', 'pharmacy']))
            ->approved()->orderBy('id')->first();
        $customer = User::query()->first();

        if (! $template || ! $customer) {
            $this->markTestSkipped('dataset needs an approved store and a customer');
        }

        $this->customer = $customer;
        $this->vendor = Vendor::forceCreate([
            'f_name' => 'Chat', 'l_name' => 'Owner', 'email' => 'chat-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999), 'password' => bcrypt('Secret#12345'),
            'approval_status' => Vendor::APPROVAL_APPROVED, 'status' => 1, 'zone_id' => $template->zone_id,
            'login_remember_token' => Str::random(40), 'auth_token' => Str::random(40), 'firebase_token' => 'vendor-token-'.Str::random(8),
        ]);
        $this->first = $this->copyStore($template, 'Alpha');
        $this->second = $this->copyStore($template, 'Beta');
        $this->identities = app(UserInfoService::class);
    }

    protected function tearDown(): void
    {
        Helpers::clearBusinessSettingsCache();
        parent::tearDown();
    }

    public function test_each_store_has_its_own_chat_identity_and_the_vendor_one_more(): void
    {
        $alpha = $this->identities->findForStore($this->first->id);
        $beta = $this->identities->findForStore($this->second->id);
        $own = $this->identities->findVendorLevel($this->vendor->id);

        $this->assertNotSame($alpha->id, $beta->id);
        $this->assertSame([$this->first->id, $this->vendor->id], [(int) $alpha->store_id, (int) $alpha->vendor_id]);
        $this->assertNull($own->store_id);
        $this->assertSame($alpha->id, $this->identities->findForStore($this->first->id)->id, 'found again, not duplicated');
        $this->assertEqualsCanonicalizing([$alpha->id, $beta->id, $own->id], $this->identities->vendorIdentityIds($this->vendor->id));

        // A caller that only knows the vendor has not said which store it means, and this vendor
        // has two -- guessing one put the customer in the other branch's thread (Part 1 B7).
        $this->assertNull($this->identities->findByOwner(UserInfoService::TYPE_VENDOR, $this->vendor->id));
        $this->assertNull($this->identities->idForOwner(UserInfoService::TYPE_VENDOR, $this->vendor->id));
    }

    public function test_a_vendor_with_one_store_still_answers_a_caller_that_names_only_the_vendor(): void
    {
        // Nothing is guessed when there is only one store, so the clients that predate `store_id`
        // keep working for the vendors who have never had more than one (Part 1 B7).
        $this->second->forceDelete();

        $this->assertSame(
            $this->identities->findForStore($this->first->id)->id,
            $this->identities->findByOwner(UserInfoService::TYPE_VENDOR, $this->vendor->id)?->id
        );
    }

    public function test_a_push_to_a_store_names_it_and_opens_its_panel_topic(): void
    {
        $target = $this->identities->getPushTarget($this->identities->findForStore($this->second->id));
        $this->assertSame("store_panel_{$this->second->id}_message", $target['web_topic']);
        $this->assertSame($this->second->id, $target['store_id']);
        $this->assertSame($this->vendor->firebase_token, $target['token']);

        $admin = $this->identities->getPushTarget($this->identities->findVendorLevel($this->vendor->id));
        $this->assertNull($admin['web_topic']);
        $this->assertNull($admin['store_id']);
    }

    public function test_the_panel_inbox_is_the_selected_stores(): void
    {
        $this->thread($this->identities->findForStore($this->first->id), 'alpha-only');

        $this->asVendor($this->first)->get(route('vendor.message.list'))->assertOk()->assertSee($this->customer->f_name);
        $this->asVendor($this->second)->get(route('vendor.message.list'))->assertOk()->assertDontSee('alpha-only');
    }

    public function test_the_app_speaks_as_the_store_and_to_the_admin_as_the_vendor(): void
    {
        $this->thread($this->identities->findForStore($this->second->id), 'beta-thread');
        $headers = ['Authorization' => 'Bearer '.$this->vendor->auth_token, 'vendorType' => 'owner', 'Accept' => 'application/json'];

        $beta = $this->getJson('/api/v1/vendor/message/list', $headers + [StoreContext::HEADER => $this->second->id])->assertOk()->json('content.data');
        $alpha = $this->getJson('/api/v1/vendor/message/list', $headers + [StoreContext::HEADER => $this->first->id])->assertOk()->json('content.data');

        $this->assertCount(1, $beta);
        $this->assertCount(0, $alpha);
    }

    public function test_m8_moves_a_vendors_admin_threads_to_their_own_identity(): void
    {
        // A vendor as they were before Phase 6: one store-less identity, with an admin thread.
        $legacy = UserInfo::forceCreate(['vendor_id' => $this->vendor->id, 'f_name' => 'Alpha']);
        $thread = Conversation::forceCreate(['sender_id' => $legacy->id, 'sender_type' => 'vendor', 'receiver_id' => 0, 'receiver_type' => 'admin', 'last_message_time' => now()]);
        $mine = Message::forceCreate(['conversation_id' => $thread->id, 'sender_id' => $legacy->id, 'message' => 'hello admin']);
        $customerThread = $this->thread($legacy, 'customer-thread');

        // The backfill is a migration now, not a command. Requiring it returns the anonymous
        // Migration instance, so up() runs the same M8 steps (and the verification with them).
        (require database_path('migrations/2026_10_08_100001_backfill_multi_store_vendor_data.php'))->up();

        $this->assertSame($this->first->id, (int) $legacy->fresh()->store_id, 'the old identity is now the first store\'s');
        $own = UserInfo::where('vendor_id', $this->vendor->id)->whereNull('store_id')->firstOrFail();
        $this->assertSame($own->id, (int) $thread->fresh()->sender_id);
        $this->assertSame($own->id, (int) $mine->fresh()->sender_id);
        $this->assertSame($legacy->id, (int) $customerThread->fresh()->receiver_id, 'customer threads stay with the store');
    }

    public function test_a_store_notification_names_the_store_and_reaches_its_employees(): void
    {
        $role = EmployeeRole::forceCreate(['name' => 'Desk '.Str::random(4), 'modules' => json_encode(['order']), 'store_id' => $this->first->id, 'vendor_id' => $this->vendor->id]);
        $inAlpha = $this->employee($role, $this->first, 'alpha-employee');
        $this->employee($role, $this->second, 'beta-employee');

        // Every employee of the vendor works in every one of its stores (decision #25), so a
        // store's notification reaches all of them, not a subset assigned to that store.
        $this->assertEqualsCanonicalizing(
            ['alpha-employee', 'beta-employee'],
            VendorAudience::employeeTokens($this->first->id)
        );

        $data = VendorAudience::tag(['title' => 'New order', 'description' => 'x'], $this->first);
        $payload = NotificationPayload::data($data, NotificationPayload::FIREBASE, 'n1');
        $this->assertSame((string) $this->first->id, $payload['store_id']);
        $this->assertSame('Alpha store', $payload['store_name']);

        // Re-tagging for another store replaces it — listeners loop over stores.
        $this->assertSame($this->second->id, VendorAudience::tag($data, $this->second)['store_id']);
        $this->assertArrayNotHasKey('store_id', NotificationPayload::data(['title' => 't'], NotificationPayload::FIREBASE, 'n2'));
        $this->assertNotNull($inAlpha);
    }

    public function test_an_employee_may_listen_to_any_of_their_vendors_threads(): void
    {
        // The socket authorised the owner's login only, so an employee saw no live message at
        // all; and the chat page built its feed name from `auth('vendor')->id()`, null for them
        // (Part 1 D6).
        $role = EmployeeRole::forceCreate(['name' => 'Desk '.Str::random(4), 'modules' => json_encode(['chat']), 'store_id' => $this->first->id, 'vendor_id' => $this->vendor->id]);
        $employee = $this->employee($role, $this->first, 'chat-employee');

        $mine = $this->thread($this->identities->findForStore($this->first->id), 'to Alpha');
        $theirs = $this->thread($this->identities->findForStore($this->second->id), 'to Beta');

        $this->be($employee, 'vendor_employee');
        StoreContext::forget();

        $channel = new ConversationChannel();
        // Both stores are this vendor's, and an employee works in every one of them (decision
        // #25), so either thread is theirs to listen to. Another vendor's store stays out of
        // reach through StoreContext — see MultiStoreIsolationTest.
        $this->assertTrue($channel->join($employee, $mine->id), 'the store they were created against');
        $this->assertTrue($channel->join($employee, $theirs->id), 'another store of the same vendor');

        // The feed every store of the vendor broadcasts on is the vendor's, not the employee's.
        $this->assertSame(
            'chat-list.vendor.'.$this->vendor->id,
            ReverbChannels::chatList(ReverbChannels::VENDOR, StoreContext::vendor()?->id)
        );
    }

    private function thread(UserInfo $storeIdentity, string $text): Conversation
    {
        $customer = $this->identities->findByOwner(UserInfoService::TYPE_CUSTOMER, $this->customer->id);
        $conversation = app(ConversationService::class)->openThread($customer->id, 'customer', $storeIdentity->id, 'vendor');
        $message = Message::forceCreate(['conversation_id' => $conversation->id, 'sender_id' => $customer->id, 'message' => $text]);
        app(ConversationService::class)->registerMessage($conversation, $message->id);

        return $conversation->fresh();
    }

    private function employee(EmployeeRole $role, Store $store, string $token): VendorEmployee
    {
        $employee = VendorEmployee::forceCreate([
            'f_name' => 'Emp', 'l_name' => Str::random(4), 'email' => 'emp-'.Str::random(6).'@example.test', 'phone' => '+8801'.random_int(100000000, 999999999),
            'password' => bcrypt('Secret#12345'), 'employee_role_id' => $role->id, 'vendor_id' => $this->vendor->id, 'store_id' => $store->id,
            'firebase_token' => $token,
        ]);

        return $employee;
    }

    private function asVendor(Store $store): self
    {
        return $this->actingAs($this->vendor, 'vendor')
            ->withSession(['login_remember_token' => $this->vendor->login_remember_token, StoreContext::SESSION_KEY => $store->id]);
    }

    private function copyStore(Store $from, string $name): Store
    {
        $raw = (array) DB::table('stores')->where('id', $from->id)->first();
        unset($raw['id']);
        $raw = array_merge($raw, [
            'vendor_id' => $this->vendor->id,
            'name' => $name.' store',
            'phone' => '+8801'.random_int(100000000, 999999999),
            'email' => strtolower($name).'-'.Str::random(6).'@example.test',
            'slug' => 'chat-store-'.Str::random(8),
            'approval_status' => Store::APPROVAL_APPROVED,
            'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return Store::withoutGlobalScopes()->findOrFail(DB::table('stores')->insertGetId($raw));
    }
}
