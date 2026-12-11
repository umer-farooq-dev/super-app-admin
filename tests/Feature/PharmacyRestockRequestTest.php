<?php

namespace Tests\Feature;

use App\Events\Pharmacy\PharmacyItemRestocked;
use App\Listeners\Notifications\SendPharmacyRestockNotification;
use App\Models\PharmacyRestockRequest;
use App\Models\PharmacyStoreItem;
use App\Models\User;
use App\Services\System\BusinessSettingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PharmacyRestockRequestTest extends TestCase
{
    use DatabaseTransactions;

    private ?PharmacyStoreItem $listing = null;

    private ?User $user = null;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        app(BusinessSettingService::class)->saveValue('pharmacy_restock_notification_status', 1);
        $this->listing = PharmacyStoreItem::withoutGlobalScopes()->where('status', 1)->whereHas('store.module', fn ($module) => $module->where('module_type', 'pharmacy'))->first();
        $this->user = User::first();
    }

    private function ask(): mixed
    {
        if (! $this->listing || ! $this->user) {
            $this->markTestSkipped('an active pharmacy listing and a customer must exist');
        }

        return $this->actingAs($this->user, 'api')->postJson('api/v1/customer/restock-requests', [
            'item_id' => $this->listing->item_id,
            'store_id' => $this->listing->store_id,
        ], ['moduleId' => (string) $this->listing->store->module_id, 'zoneId' => json_encode([$this->listing->store->zone_id])]);
    }

    public function test_out_of_stock_item_can_be_requested_once(): void
    {
        $this->listing?->update(['stock' => 0]);

        $this->ask()->assertStatus(201);
        $this->ask()->assertStatus(409);
        $this->assertSame(1, PharmacyRestockRequest::where('user_id', $this->user->id)->count());
    }

    public function test_in_stock_item_is_rejected(): void
    {
        $this->listing?->update(['stock' => 5]);

        $this->ask()->assertStatus(422);
    }

    public function test_restock_fires_only_when_stock_leaves_zero(): void
    {
        $this->listing?->update(['stock' => 0]);
        Event::fake([PharmacyItemRestocked::class]);

        $this->listing->update(['stock' => 0]);
        $this->listing->update(['stock' => 3]);
        $this->listing->update(['stock' => 5]);

        Event::assertDispatchedTimes(PharmacyItemRestocked::class, 1);
    }

    public function test_notifying_clears_the_request_so_the_customer_asks_again(): void
    {
        $this->listing?->update(['stock' => 0]);
        $this->ask()->assertStatus(201);

        $this->listing->update(['stock' => 3]);
        app(SendPharmacyRestockNotification::class)->handle(new PharmacyItemRestocked($this->listing));

        $this->assertSame(0, PharmacyRestockRequest::where('user_id', $this->user->id)->count());
    }
}
