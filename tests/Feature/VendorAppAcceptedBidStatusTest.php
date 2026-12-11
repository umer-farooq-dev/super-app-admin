<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\Vendor;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Service\Entities\CustomServiceBiddingOffer;
use Modules\Service\Entities\CustomServiceRequest;
use Modules\Service\Services\CustomServiceBiddingService;
use Tests\TestCase;

/**
 * Once the customer accepts a provider's bid, the vendor app's request details say so (2026-11-18).
 * Before, the details had no status and no "selected" flag, so the app kept showing Withdraw and
 * the provider only got "A selected bid cannot be withdrawn" when pressing it.
 */
class VendorAppAcceptedBidStatusTest extends TestCase
{
    use DatabaseTransactions;

    private Store $store;

    private array $headers;

    private CustomServiceRequest $request;

    private CustomServiceBiddingOffer $offer;

    protected function setUp(): void
    {
        parent::setUp();

        if (! addon_published_status('Service') || ! \Modules\Service\Services\ServiceSettings::enabled('service_bidding_system')) {
            $this->markTestSkipped('needs the Service addon with bidding on');
        }

        $this->store = Store::withoutGlobalScopes()->approved()->where('status', 1)->whereNotNull('vendor_id')
            ->whereHas('module', fn ($q) => $q->where('module_type', 'service'))
            ->whereHas('vendor', fn ($q) => $q->where('status', 1))->orderBy('id')->first()
            ?? $this->markTestSkipped('needs an approved service provider');
        $vendor = Vendor::findOrFail($this->store->vendor_id);
        $vendor->forceFill(['auth_token' => $token = Str::random(40)])->save();
        $this->headers = ['Authorization' => 'Bearer '.$token, 'vendorType' => 'owner', 'Accept' => 'application/json', StoreContext::HEADER => $this->store->id];

        $raw = (array) (DB::table('custom_service_requests')->orderBy('id')->first() ?? $this->markTestSkipped('needs a custom request to copy'));
        unset($raw['id']);
        $id = DB::table('custom_service_requests')->insertGetId(array_merge($raw, [
            'status' => 'open_for_bidding', 'selected_offer_id' => null, 'booking_id' => null, 'bid_count' => 0,
            'booking_date' => '2026-12-01', 'booking_time' => '10:30:00',
            'created_at' => now(), 'updated_at' => now(),
        ]));
        $this->request = CustomServiceRequest::findOrFail($id);
        $this->offer = CustomServiceBiddingOffer::forceCreate([
            'custom_service_request_id' => $id, 'provider_id' => $this->store->id, 'offer_price' => 20, 'note' => 'probe',
            'is_selected' => false, 'is_denied' => false,
        ]);
    }

    public function test_before_acceptance_the_bid_is_not_selected(): void
    {
        $this->getJson('/api/v1/vendor/service/custom-requests/'.$this->request->id, $this->headers)->assertOk()
            ->assertJsonPath('content.status', 'open_for_bidding')
            ->assertJsonPath('content.bid.is_bid_selected', false);
    }

    public function test_the_list_and_details_carry_the_service_time(): void
    {
        $this->getJson('/api/v1/vendor/service/custom-requests/'.$this->request->id, $this->headers)->assertOk()
            ->assertJsonPath('content.service_time', '2026-12-01 10:30:00');

        $row = collect($this->getJson('/api/v1/vendor/service/custom-requests?type=my-bids&limit=100', $this->headers)->assertOk()->json('content.data'))
            ->firstWhere('id', $this->request->id);
        $this->assertNotNull($row, 'my-bids list has the request');
        $this->assertSame('2026-12-01 10:30:00', $row['service_time']);

        $this->request->forceFill(['booking_time' => null])->save();
        $this->getJson('/api/v1/vendor/service/custom-requests/'.$this->request->id, $this->headers)
            ->assertJsonPath('content.service_time', '2026-12-01');
    }

    public function test_after_the_customer_accepts_the_details_show_it_and_withdraw_is_refused(): void
    {
        app(CustomServiceBiddingService::class)->select($this->request, $this->offer);

        $this->getJson('/api/v1/vendor/service/custom-requests/'.$this->request->id, $this->headers)->assertOk()
            ->assertJsonPath('content.status', 'bid_selected')
            ->assertJsonPath('content.bid.is_bid_selected', true)
            ->assertJsonPath('content.bid.is_bid_denied', false);

        $this->deleteJson('/api/v1/vendor/service/bids/'.$this->offer->id, [], $this->headers)->assertStatus(422);
    }
}
