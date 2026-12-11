<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Models\BogoOffer;
use App\Models\Bundle;
use App\Models\BundleItem;
use App\Services\Promotion\BundleService;
use App\Support\Promotion\BundleSettings;
use App\Models\BogoOfferItem;
use App\Models\BogoOfferStore;
use App\Models\PharmacyStoreItem;
use App\Models\Store;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Pharmacy checkout posts its cart in the request. cart/list returns a BOGO as ONE group entry
 * (item_id null, the group id under bogo_details), and a storefront that posts it back as-is was
 * refused with "Each cart item needs an item_id and a quantity of at least 1".
 */
class PharmacyPromotionCartGroupTest extends TestCase
{
    use DatabaseTransactions;

    private ?Store $store = null;

    private int $guestId = 0;

    private ?BogoOfferStore $enrollment = null;

    private $listings;

    protected function tearDown(): void
    {
        Helpers::clearBusinessSettingsCache();
        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Mail::fake();
        Notification::fake();

        $listings = PharmacyStoreItem::withoutGlobalScopes()
            ->where('status', 1)->where('stock', '>', 0)
            // No variants, like the reported Buy 2 Get 2 cart: its lines were frozen with none.
            ->where(fn ($q) => $q->whereNull('variations')->orWhereJsonLength('variations', 0))
            ->whereHas('store', fn ($q) => $q->withoutGlobalScopes()->where('status', 1)->where('active', 1)
                ->whereNotNull('vendor_id')->whereNotNull('zone_id'))
            ->whereIn('item_id', DB::table('items')->whereNull('store_id')->where('status', 1)->select('id'))
            ->whereNotIn('item_id', DB::table('pharmacy_item_details')->where('is_prescription_required', 1)->whereNotNull('item_id')->select('item_id'))
            ->get()->groupBy('store_id')->first(fn ($rows) => $rows->count() >= 2);

        if (! $listings) {
            $this->markTestSkipped('dataset has no open pharmacy store with two sellable master items');
        }

        $this->listings = $listings->take(2)->values();
        [$buy, $get] = [$this->listings[0], $this->listings[1]];
        $this->store = Store::withoutGlobalScopes()->find($buy->store_id);

        DB::table('store_schedule')->insert([
            'store_id' => $this->store->id,
            'day' => (int) now()->format('w'),
            'opening_time' => '00:00:01',
            'closing_time' => '23:59:59',
        ]);

        $offer = BogoOffer::create([
            'module_id' => $this->store->module_id,
            'title' => 'pharmacy cart group regression',
            'buy_qty' => 1,
            'get_qty' => 1,
            'start_date' => now()->subDay(),
            'end_date' => now()->addWeek(),
            'status' => 1,
        ]);

        $this->enrollment = BogoOfferStore::create([
            'bogo_offer_id' => $offer->id,
            'store_id' => $this->store->id,
            'status' => BogoOfferStore::STATUS_APPROVED,
            'requested_by' => 'store',
            'joined_at' => now(),
            'bundle_price' => $buy->price,
            'combination_signature' => hash('sha256', 'pharmacy-cart-group-regression'),
        ]);

        foreach ([['buy', $buy], ['get', $get]] as [$type, $listing]) {
            BogoOfferItem::create([
                'bogo_offer_store_id' => $this->enrollment->id,
                'item_id' => $listing->item_id,
                'type' => $type,
                'quantity' => 1,
                'item_name' => (string) DB::table('items')->where('id', $listing->item_id)->value('name'),
                'price' => $type === 'buy' ? $listing->price : 0,
                'original_price' => $listing->price,
            ]);
        }

        $this->guestId = (int) DB::table('guests')->insertGetId(['created_at' => now(), 'updated_at' => now()]);
    }

    public function test_a_bogo_group_entry_posted_as_cart_list_returns_it_places_the_order(): void
    {
        $this->withHeaders($this->headers())->postJson('/api/v1/customer/cart/bogo/add', [
            'bundle_id' => $this->enrollment->id,
            'quantity' => 1,
            'guest_id' => $this->guestId,
        ])->assertSuccessful();

        $entries = $this->withHeaders($this->headers())
            ->getJson('/api/v1/customer/cart/list?guest_id='.$this->guestId.'&store_id='.$this->store->id)
            ->assertOk()->json('content.data');

        $groupEntry = collect($entries)->first(fn ($entry) => data_get($entry, 'bogo_details.bogo_group_id'));
        $this->assertNotNull($groupEntry, 'cart/list must return the BOGO as a group entry');
        $this->assertNull($groupEntry['item'] ?? null, 'the group entry carries no item of its own');

        $before = (int) DB::table('orders')->max('id');

        Event::fake();
        $response = $this->withHeaders($this->headers())->postJson('/api/v1/customer/order/place', $this->orderPayload($entries));

        $this->assertTrue($response->isSuccessful(), 'placement refused: '.substr((string) $response->getContent(), 0, 600));

        $orderId = (int) DB::table('orders')->where('id', '>', $before)->max('id');
        $bogoLines = DB::table('order_details')->where('order_id', $orderId)->whereNotNull('bogo_group_id')->get();

        $this->assertCount(2, $bogoLines, 'both the bought and the free line reach the order');
        $this->assertSame(1, $bogoLines->where('is_free_item', 1)->count(), 'one of them is the free item');
    }

    public function test_a_bundle_group_entry_posted_as_cart_list_returns_it_places_the_order(): void
    {
        $this->enableBundlesForPharmacy();

        $bundle = Bundle::create([
            'store_id' => $this->store->id,
            'module_id' => $this->store->module_id,
            'name' => 'pharmacy cart group bundle',
            'start_date' => now()->subHour(),
            'end_date' => now()->addWeek(),
            'discount_percentage' => 10,
        ]);

        $base = 0.0;
        foreach ($this->listings as $listing) {
            BundleItem::create([
                'bundle_id' => $bundle->id,
                'item_id' => $listing->item_id,
                'item_name' => (string) DB::table('items')->where('id', $listing->item_id)->value('name'),
                'unit_price' => $listing->price,
                'item_price' => $listing->price,
            ]);
            $base += (float) $listing->price;
        }
        $bundle->forceFill(app(BundleService::class)->prices($base, 10))->save();

        $this->withHeaders($this->headers())->postJson('/api/v1/customer/cart/bundle/add', [
            'bundle_id' => $bundle->id,
            'quantity' => 1,
            'guest_id' => $this->guestId,
        ])->assertSuccessful();

        $entries = $this->withHeaders($this->headers())
            ->getJson('/api/v1/customer/cart/list?guest_id='.$this->guestId.'&store_id='.$this->store->id)
            ->assertOk()->json('content.data');

        $this->assertNotNull(collect($entries)->first(fn ($entry) => data_get($entry, 'bundle_details.bundle_group_id')),
            'cart/list must return the bundle as a group entry');

        $before = (int) DB::table('orders')->max('id');

        Event::fake();
        $response = $this->withHeaders($this->headers())->postJson('/api/v1/customer/order/place', $this->orderPayload($entries));

        $this->assertTrue($response->isSuccessful(), 'placement refused: '.substr((string) $response->getContent(), 0, 600));

        $orderId = (int) DB::table('orders')->where('id', '>', $before)->max('id');
        $this->assertSame(2, DB::table('order_details')->where('order_id', $orderId)->where('bundle_id', $bundle->id)->count(),
            'every bundle member reaches the order');
    }

    /** A member with variants (e.g. Omeprazole 20 mg): its frozen variant has to reach the order. */
    public function test_a_bundle_with_a_variant_medicine_places_the_order(): void
    {
        $variant = PharmacyStoreItem::withoutGlobalScopes()
            ->where('status', 1)->where('stock', '>', 0)
            ->whereJsonLength('variations', '>', 0)
            ->whereIn('store_id', $this->listings->pluck('store_id'))
            ->whereNotIn('item_id', $this->listings->pluck('item_id'))
            ->whereNotIn('item_id', DB::table('pharmacy_item_details')->where('is_prescription_required', 1)->whereNotNull('item_id')->select('item_id'))
            ->first();

        $row = collect(Helpers::decodeJsonToArray($variant?->variations))->first(fn ($v) => (int) ($v['stock'] ?? 0) > 0);

        if (! $variant || ! $row) {
            $this->markTestSkipped('the fixture store has no in-stock medicine with variants');
        }

        $this->enableBundlesForPharmacy();

        $bundle = Bundle::create([
            'store_id' => $this->store->id,
            'module_id' => $this->store->module_id,
            'name' => 'pharmacy variant bundle',
            'start_date' => now()->subHour(),
            'end_date' => now()->addWeek(),
            'discount_percentage' => 10,
        ]);

        $members = [
            [$variant->item_id, (float) $row['price'], [['type' => $row['type'], 'price' => $row['price'], 'stock' => $row['stock']]]],
            [$this->listings[0]->item_id, (float) $this->listings[0]->price, []],
        ];

        foreach ($members as [$itemId, $price, $variations]) {
            BundleItem::create([
                'bundle_id' => $bundle->id,
                'item_id' => $itemId,
                'item_name' => (string) DB::table('items')->where('id', $itemId)->value('name'),
                'unit_price' => $price,
                'item_price' => $price,
                'variations' => $variations,
            ]);
        }
        $bundle->forceFill(app(BundleService::class)->prices(array_sum(array_column($members, 1)), 10))->save();

        $this->withHeaders($this->headers())->postJson('/api/v1/customer/cart/bundle/add', [
            'bundle_id' => $bundle->id,
            'quantity' => 1,
            'guest_id' => $this->guestId,
        ])->assertSuccessful();

        $entries = $this->withHeaders($this->headers())
            ->getJson('/api/v1/customer/cart/list?guest_id='.$this->guestId.'&store_id='.$this->store->id)
            ->assertOk()->json('content.data');

        $before = (int) DB::table('orders')->max('id');

        Event::fake();
        $response = $this->withHeaders($this->headers())->postJson('/api/v1/customer/order/place', $this->orderPayload($entries));

        $this->assertTrue($response->isSuccessful(), 'placement refused: '.substr((string) $response->getContent(), 0, 600));

        $orderId = (int) DB::table('orders')->where('id', '>', $before)->max('id');
        $variantLine = DB::table('order_details')->where('order_id', $orderId)->where('item_id', $variant->item_id)->first();

        $this->assertNotNull($variantLine, 'the variant member reaches the order');
        $this->assertStringContainsString($row['type'], (string) $variantLine->variation, 'with the variant that was frozen on the bundle');
    }

    private function enableBundlesForPharmacy(): void
    {
        $map = [];
        foreach (BundleSettings::moduleTypes() as $type) {
            $map[$type] = $type === 'pharmacy' ? 1 : 0;
        }
        Helpers::businessUpdateOrInsert(['key' => BundleSettings::STATUS_KEY], ['value' => 1]);
        Helpers::businessUpdateOrInsert(['key' => BundleSettings::MODULES_KEY], ['value' => json_encode($map)]);
        Helpers::clearBusinessSettingsCache();
    }

    public function test_a_group_id_that_is_not_in_this_customers_cart_is_refused(): void
    {
        $response = $this->withHeaders($this->headers())->postJson('/api/v1/customer/order/place', $this->orderPayload([
            ['quantity' => 1, 'item' => null, 'bogo_details' => ['bogo_group_id' => 'not-this-customers-group']],
        ]));

        $response->assertStatus(403);
        $this->assertSame('cart', $response->json('errors.0.code'));
    }

    private function orderPayload(array $cart): array
    {
        return [
            'payment_method' => 'cash_on_delivery',
            'order_type' => 'take_away',
            'store_id' => $this->store->id,
            'guest_id' => $this->guestId,
            'contact_person_name' => 'Pharmacy Group Probe',
            'contact_person_number' => '+8801812345679',
            'contact_person_email' => 'pharmacy.group.probe@example.com',
            'distance' => 0,
            'latitude' => $this->store->latitude,
            'longitude' => $this->store->longitude,
            'cart' => json_encode($cart),
        ];
    }

    private function headers(): array
    {
        return [
            'moduleId' => (string) $this->store->module_id,
            'zoneId' => json_encode([$this->store->zone_id]),
            'Accept' => 'application/json',
        ];
    }
}
