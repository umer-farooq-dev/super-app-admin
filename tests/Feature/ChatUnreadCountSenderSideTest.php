<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\User;
use App\Models\Vendor;
use App\Services\Chat\ConversationService;
use App\Services\Chat\UserInfoService;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A conversation keeps one unread counter for both parties, and it belongs to whoever did not
 * send the last message (2026-11-18). The APIs returned it raw to both, so a customer who sent
 * the last message saw their own message as unread, and the badge counted it.
 */
class ChatUnreadCountSenderSideTest extends TestCase
{
    use DatabaseTransactions;

    private User $customer;

    private Store $store;

    private array $vendorHeaders;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Mail::fake();
        Http::fake();

        $this->store = Store::withoutGlobalScopes()->approved()->where('status', 1)
            ->whereHas('module', fn ($q) => $q->whereIn('module_type', ['grocery', 'food', 'pharmacy']))
            ->whereHas('vendor', fn ($q) => $q->where('status', 1))->orderBy('id')->first()
            ?? $this->markTestSkipped('needs an approved store');
        $this->customer = User::query()->where('status', 1)->orderBy('id')->first() ?? $this->markTestSkipped('needs a customer');

        $vendor = Vendor::findOrFail($this->store->vendor_id);
        $vendor->forceFill(['auth_token' => $token = Str::random(40)])->save();
        $this->vendorHeaders = ['Authorization' => 'Bearer '.$token, 'vendorType' => 'owner', 'Accept' => 'application/json', StoreContext::HEADER => $this->store->id];
    }

    public function test_the_sender_sees_zero_and_the_other_side_sees_the_count(): void
    {
        $sent = $this->actingAs($this->customer, 'api')
            ->postJson('/api/v1/customer/message/send', ['store_id' => $this->store->id, 'message' => 'Hello '.Str::random(6)])
            ->assertCreated();
        $conversationId = $sent->json('content.conversation.id');
        $this->assertSame(0, $sent->json('content.conversation.unread_message_count'), 'send response, sender side');

        $mine = collect($this->actingAs($this->customer, 'api')->getJson('/api/v1/customer/message/list')->assertOk()->json('content.data'))
            ->firstWhere('id', $conversationId);
        $this->assertSame(0, $mine['unread_message_count'], 'customer list, customer sent last');

        $theirs = collect($this->getJson('/api/v1/vendor/message/list', $this->vendorHeaders)->assertOk()->json('content.data'))
            ->firstWhere('id', $conversationId);
        $this->assertGreaterThan(0, $theirs['unread_message_count'], 'store list, customer sent last');
    }

    public function test_after_the_store_replies_the_count_moves_to_the_customer(): void
    {
        $conversationId = $this->actingAs($this->customer, 'api')
            ->postJson('/api/v1/customer/message/send', ['store_id' => $this->store->id, 'message' => 'Hi'])
            ->assertCreated()->json('content.conversation.id');

        $this->postJson('/api/v1/vendor/message/send', ['conversation_id' => $conversationId, 'receiver_type' => 'customer', 'message' => 'Reply'], $this->vendorHeaders)
            ->assertCreated();

        $mine = collect($this->actingAs($this->customer, 'api')->getJson('/api/v1/customer/message/list')->assertOk()->json('content.data'))
            ->firstWhere('id', $conversationId);
        $this->assertGreaterThan(0, $mine['unread_message_count'], 'customer list, store sent last');

        $theirs = collect($this->getJson('/api/v1/vendor/message/list', $this->vendorHeaders)->assertOk()->json('content.data'))
            ->firstWhere('id', $conversationId);
        $this->assertSame(0, $theirs['unread_message_count'], 'store list, store sent last');
    }

    public function test_the_panel_badge_skips_threads_the_store_sent_last(): void
    {
        $storeInfoId = app(UserInfoService::class)->findForStore($this->store->id)?->id ?? $this->markTestSkipped('store has no chat identity');
        $service = app(ConversationService::class);
        $before = $service->unreadCountForUser($storeInfoId);

        $conversationId = $this->actingAs($this->customer, 'api')
            ->postJson('/api/v1/customer/message/send', ['store_id' => $this->store->id, 'message' => 'Hi'])
            ->assertCreated()->json('content.conversation.id');
        $afterCustomer = $service->unreadCountForUser($storeInfoId);

        $this->postJson('/api/v1/vendor/message/send', ['conversation_id' => $conversationId, 'receiver_type' => 'customer', 'message' => 'Reply'], $this->vendorHeaders)
            ->assertCreated();

        $this->assertSame($afterCustomer - 1, $service->unreadCountForUser($storeInfoId), 'the store sent last: nothing for it to read');
        $this->assertLessThanOrEqual($before + 1, $afterCustomer);
    }
}
