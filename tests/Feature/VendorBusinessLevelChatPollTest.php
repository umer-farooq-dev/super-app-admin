<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\Vendor;
use App\Services\Vendor\VendorLayoutService;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use ReflectionClass;
use Tests\TestCase;

/**
 * Chat is one store's inbox. `vendor.message.list` is not among the routes VendorMiddleware lets
 * through with no store selected, so the vendor layout's unconditional `conversationList()` call
 * -- which used to run on every page load regardless of level -- answered "Select a store first"
 * (409) on every single visit to the Business Overview page (settled 2026-10-18, found via the
 * literal failing request in the browser's network tab).
 *
 * `VendorLayoutService::build()` now folds the Business-level check into `showChatPoll`, and the
 * layout calls `conversationList()` only when that is true -- which also moved the permission
 * check for it out of the Blade file and into the service, per the no-PHP-logic-in-Blade rule.
 */
class VendorBusinessLevelChatPollTest extends TestCase
{
    use DatabaseTransactions;

    private function onStore(?Store $store): void
    {
        $memo = (new ReflectionClass(StoreContext::class))->getProperty('memo');
        $memo->setAccessible(true);
        $memo->setValue(null, ['store' => $store]);
    }

    public function test_the_chat_poll_is_off_at_the_business_level(): void
    {
        $vendor = Vendor::whereHas('stores')->first();

        if (! $vendor) {
            $this->markTestSkipped('dataset needs a vendor with a store');
        }

        auth('vendor')->setUser($vendor);
        $this->onStore(null);

        $this->assertFalse(
            app(VendorLayoutService::class)->build()['showChatPoll'],
            'there is no one store’s inbox to poll for at the Business level'
        );
    }

    public function test_the_chat_poll_stays_on_at_the_store_level(): void
    {
        // A store that may open chat: approved and on commission. A store under review or on a plan
        // without chat is refused by vendor.message.list, so the poll is (rightly) off there.
        $store = Store::withoutGlobalScopes()->whereNotNull('module_id')->whereNotNull('vendor_id')
            ->where('approval_status', Store::APPROVAL_APPROVED)
            ->where('store_business_model', 'commission')
            ->first();

        if (! $store) {
            $this->markTestSkipped('dataset needs an approved commission store');
        }

        auth('vendor')->setUser(Vendor::findOrFail($store->vendor_id));
        $this->onStore($store);

        $this->assertTrue(
            app(VendorLayoutService::class)->build()['showChatPoll'],
            'the fix must not switch chat off for a normal store page'
        );
    }
}
