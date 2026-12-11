<?php

namespace Tests\Feature;

use App\Events\Promotion\PromotionEnrollmentWentLive;
use App\Models\BogoOffer;
use App\Models\BogoOfferItem;
use App\Models\BogoOfferStore;
use App\Models\Item;
use App\Models\PharmacyStoreItem;
use App\Models\Store;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * A pharmacy store approving an admin-assigned BOGO request from the vendor panel.
 *
 * Pharmacy lines point at master catalog items (items.store_id NULL). StoreScope filters items to
 * the vendor's store on vendor-panel requests, so the eager-loaded line item came back null and
 * the approval was refused with "This item is no longer on the stores menu".
 */
class VendorBogoPharmacyApproveTest extends TestCase
{
    use DatabaseTransactions;

    public function test_a_pharmacy_store_can_approve_an_admin_bogo_request_from_the_panel(): void
    {
        $listing = PharmacyStoreItem::withoutGlobalScopes()
            ->where('status', 1)
            ->whereHas('store', fn ($q) => $q->withoutGlobalScopes()->whereNotNull('vendor_id')->where('status', 1))
            ->whereIn('item_id', Item::withoutGlobalScopes()->whereNull('store_id')->select('id'))
            ->first();

        if (! $listing) {
            $this->markTestSkipped('dataset has no active pharmacy store listing a master item');
        }

        $store = Store::withoutGlobalScopes()->find($listing->store_id);
        $vendor = Vendor::find($store->vendor_id);
        $item = Item::withoutGlobalScopes()->find($listing->item_id);

        $offer = BogoOffer::create([
            'module_id' => $store->module_id,
            'title' => 'pharmacy approve regression',
            'buy_qty' => 1,
            'get_qty' => 1,
            'start_date' => now()->subDay(),
            'end_date' => now()->addWeek(),
            'status' => 1,
        ]);

        BogoOfferStore::where('store_id', $store->id)->where('bogo_offer_id', $offer->id)->delete();

        $enrollment = BogoOfferStore::create([
            'bogo_offer_id' => $offer->id,
            'store_id' => $store->id,
            'status' => BogoOfferStore::STATUS_PENDING,
            'requested_by' => 'admin',
            'joined_at' => now(),
            'combination_signature' => hash('sha256', 'pharmacy-approve-regression'),
        ]);

        foreach (['buy', 'get'] as $type) {
            BogoOfferItem::create([
                'bogo_offer_store_id' => $enrollment->id,
                'item_id' => $item->id,
                'type' => $type,
                'quantity' => 1,
                'item_name' => $item->getRawOriginal('name'),
                'price' => $type === 'buy' ? $listing->price : 0,
                'original_price' => $listing->price,
            ]);
        }

        Event::fake([PromotionEnrollmentWentLive::class]);

        $this->actingAs($vendor, 'vendor')
            ->withSession(['login_remember_token' => $vendor->login_remember_token, 'vendor_store_id' => $store->id])
            ->post(route('vendor.bogo-offer.respond', [$offer->id, BogoOfferStore::STATUS_APPROVED]))
            ->assertRedirect();

        $this->assertSame(BogoOfferStore::STATUS_APPROVED, $enrollment->fresh()->status);
        Event::assertDispatched(PromotionEnrollmentWentLive::class);
    }
}
