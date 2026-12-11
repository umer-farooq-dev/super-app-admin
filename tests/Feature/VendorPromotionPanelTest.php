<?php

namespace Tests\Feature;

use App\Models\BogoOffer;
use App\Models\BogoOfferItem;
use App\Models\BogoOfferStore;
use App\Models\HappyHour;
use App\Models\HappyHourStore;
use App\Models\Item;
use App\Models\Store;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsBundleFixtures;
use Tests\TestCase;

/**
 * The vendor promotion screens, rendered against real rows.
 *
 * Same reasoning as the admin sweep: what breaks here is a contract between the blade, the route
 * and the controller, and none of the three fails until the page is opened.
 */
class VendorPromotionPanelTest extends TestCase
{
    use BuildsBundleFixtures;
    use DatabaseTransactions;

    private ?Store $store = null;

    private ?Vendor $vendor = null;

    protected function setUp(): void
    {
        parent::setUp();

        // A store in a module that can actually run these, or the route guard 404s by design.
        $this->store = Store::withoutGlobalScopes()
            ->whereHas('module', fn ($q) => $q->whereIn('module_type', ['grocery', 'food', 'pharmacy', 'ecommerce']))
            ->whereNotNull('vendor_id')
            ->first();

        if (! $this->store) {
            $this->markTestSkipped('dataset has no store in a promotion-capable module');
        }

        $this->vendor = Vendor::find($this->store->vendor_id);

        if (! $this->vendor) {
            $this->markTestSkipped('the fixture store has no vendor');
        }
    }

    public function test_both_vendor_lists_render(): void
    {
        $this->fixture();

        foreach (['vendor.bogo-offer.list', 'vendor.happy-hour.list'] as $route) {
            $this->actingAsVendor()->get(route($route))->assertOk("{$route} did not render");
        }
    }

    public function test_both_detail_drawers_render(): void
    {
        [$offer, $happyHour] = $this->fixture();

        $this->actingAsVendor()->get(route('vendor.bogo-offer.detail', $offer->id))->assertOk();
        $this->actingAsVendor()->get(route('vendor.happy-hour.detail', $happyHour->id))->assertOk();
    }

    /** The picker feeds a JS renderer, so a renamed field is an empty dropdown rather than an error. */
    public function test_the_item_picker_returns_the_stores_own_menu(): void
    {
        $response = $this->actingAsVendor()->get(route('vendor.bogo-offer.store-items'))->assertOk();

        foreach ($response->json() as $row) {
            $this->assertSame(
                (int) $this->store->id,
                (int) Item::withoutGlobalScopes()->find($row['id'])->store_id,
                'the picker must only ever return this store\'s own items'
            );
        }
    }

    /**
     * "Approved" is not "running", and the vendor is told which.
     *
     * The four live states exist because a vendor shown nothing cannot tell a bundle that is
     * selling from one whose only item sold out, nor a scheduled promotion from a broken one.
     */
    public function test_the_live_state_is_shown_alongside_the_enrolment_status(): void
    {
        [$offer] = $this->fixture();

        // Approved and in date: a customer can order it now.
        $this->actingAsVendor()
            ->get(route('vendor.bogo-offer.list'))
            ->assertOk()
            ->assertSee(translate('messages.Running now'), false);

        // Approved but not yet started reads as scheduled, not as broken.
        $offer->update(['start_date' => now()->addWeek(), 'end_date' => now()->addWeeks(2)]);

        $this->actingAsVendor()
            ->get(route('vendor.bogo-offer.list'))
            ->assertOk()
            ->assertSee(translate('messages.Scheduled'), false);
    }

    /** A row nobody has answered has no customer-facing state to report, so it shows none. */
    public function test_an_unanswered_request_shows_no_live_state(): void
    {
        [$offer] = $this->fixture();

        BogoOfferStore::where('bogo_offer_id', $offer->id)->update([
            'status' => 'pending',
            'requested_by' => 'admin',
        ]);

        $this->actingAsVendor()
            ->get(route('vendor.bogo-offer.list'))
            ->assertOk()
            ->assertDontSee(translate('messages.Running now'), false)
            ->assertDontSee(translate('messages.Not visible to customers'), false);
    }

    /**
     * A denial from the admin leaves reworking the selection as the only thing the store may do,
     * so that is exactly when the button has to be there.
     *
     * It is also when every other action is off: an admin's refusal may not be cancelled -- that
     * would erase it along with its reason -- and there is nothing to leave. Asking for the
     * actions as a chain therefore reached the delete first, found it blocked, and drew a footer
     * with no way out of the state at all.
     */
    public function test_an_admin_denial_still_offers_the_rework(): void
    {
        [$offer] = $this->fixture();

        BogoOfferStore::where('bogo_offer_id', $offer->id)->update([
            'status' => 'rejected',
            'rejected_by' => 'admin',
            'rejection_reason' => 'not enough stock',
        ]);

        foreach (['vendor.bogo-offer.list', 'vendor.bogo-offer.detail'] as $route) {
            $this->actingAsVendor()
                ->get(route($route, str_contains($route, 'detail') ? [$offer->id] : []))
                ->assertOk()
                ->assertSee('edit-items', false)
                ->assertDontSee(translate('messages.Cancel Request'), false);
        }
    }

    /**
     * Edit opens on the selection already saved.
     *
     * Rebuilding it from an empty drawer is not merely tedious: the buy and get totals must EQUAL
     * the offer's quantities, so a store changing one line had to reconstruct every other line
     * exactly or the save was refused wholesale.
     */
    public function test_the_rework_carries_the_frozen_selection(): void
    {
        [$offer] = $this->fixture();

        $enrollment = BogoOfferStore::with('items')->where('bogo_offer_id', $offer->id)->firstOrFail();

        if ($enrollment->items->isEmpty()) {
            $this->markTestSkipped('the fixture store has no item to freeze');
        }

        $payload = $enrollment->pickerPayload();

        $this->assertNotEmpty($payload['buy'], 'the payload must carry the buy side');
        $this->assertArrayHasKey('get', $payload, 'both sides travel, even when one is empty');
        $this->assertSame(
            (int) $enrollment->items->firstWhere('type', 'buy')->item_id,
            $payload['buy'][0]['item_id']
        );

        $this->actingAsVendor()
            ->get(route('vendor.bogo-offer.detail', $offer->id))
            ->assertOk()
            ->assertSee('data-payload', false);
    }

    /**
     * TC_153.3 — a rework empties the carts holding the old bundle.
     *
     * The frozen selection is what a cart row was priced against, so replacing it leaves the
     * customer holding a bundle the store no longer serves. Every other path that ends an
     * arrangement cleared carts; resubmit was the one that did not.
     */
    /**
     * A rework leaves the carts holding the old selection STRANDED, not emptied.
     *
     * Deleting them silently emptied a customer's cart from the vendor's request, and Place Order
     * then reported an empty cart rather than a changed offer. The row stays; the enrolment drops
     * to pending, so the bundle is unorderable and says so.
     */
    public function test_a_rework_strands_the_carts_holding_the_old_bundle(): void
    {
        [$offer] = $this->fixture();

        $enrollment = BogoOfferStore::with('items')->where('bogo_offer_id', $offer->id)->firstOrFail();
        $item = $enrollment->items->firstWhere('type', 'buy');

        if (! $item) {
            $this->markTestSkipped('the fixture store has no frozen item');
        }

        DB::table('carts')->insert([
            'user_id' => 1,
            'module_id' => $this->store->module_id,
            'is_guest' => 0,
            'item_id' => $item->item_id,
            'store_id' => $this->store->id,
            'item_type' => \App\Models\Item::class,
            'is_free_item' => 0,
            'price' => 10,
            'quantity' => 1,
            'bogo_offer_id' => $offer->id,
            'bogo_group_id' => 'probe-group',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame(1, DB::table('carts')->where('bogo_group_id', 'probe-group')->count());

        $payload = $enrollment->pickerPayload();

        $this->actingAsVendor()->post(route('vendor.bogo-offer.resubmit', $offer->id), [
            'buy_items' => $payload['buy'],
            'get_items' => $payload['get'],
        ]);

        $this->assertSame(1, DB::table('carts')->where('bogo_group_id', 'probe-group')->count(),
            'the row stays so the customer can be told what happened to it');

        // Unorderable is what makes that safe: the rework drops the enrolment to pending, so the
        // old selection can never be checked out at the price it was frozen at.
        $this->assertNotNull(
            app(\App\Services\Promotion\BogoOrderService::class)
                ->blockingReason(['user_id' => 1, 'is_guest' => 0], (int) $this->store->id),
            'a bundle priced against a reworked selection must be refused at checkout',
        );
    }

    /** TC_153.1 — the vendor is warned before the edit drawer opens, not after saving. */
    public function test_editing_the_items_is_confirmed_first(): void
    {
        [$offer] = $this->fixture();

        // The modal's copy was rewritten: it used to say the offer is removed from every cart that
        // holds it, and now says those customers cannot order until they re-add it, plus that the
        // offer returns to pending. Asserting on the current two bullets.
        $this->actingAsVendor()
            ->get(route('vendor.bogo-offer.list'))
            ->assertOk()
            ->assertSee('editItemsModal', false)
            // Escaped, not raw: the blade prints it through `{{ }}`, so the apostrophe in "won't"
            // arrives as `&#039;`.
            ->assertSee(translate("messages.Customers who already added this BOGO offer to their cart won't be able to place an order with it until they remove it and add it again"))
            ->assertSee(translate('messages.The offer goes back to pending and stops applying until the admin approves the new selection'), false);
    }

    /** Rework runs through join's own guard, which refuses an offer that has finished. */
    public function test_the_rework_goes_with_the_offer(): void
    {
        [$offer] = $this->fixture();

        $offer->update(['start_date' => now()->subMonth(), 'end_date' => now()->subDay()]);

        $this->actingAsVendor()
            ->get(route('vendor.bogo-offer.detail', $offer->id))
            ->assertOk()
            ->assertDontSee('edit-items', false);
    }

    /** The routes are only reachable if something links to them. */
    public function test_the_sidebar_links_to_both_promotion_screens(): void
    {
        $response = $this->actingAsVendor()->get(route('vendor.happy-hour.list'))->assertOk();

        $response->assertSee(route('vendor.bogo-offer.list'), false);
        $response->assertSee(route('vendor.happy-hour.list'), false);
    }

    /**
     * TC_136.3 / TC_155.5 — an admin invitation is raised until it is ANSWERED.
     *
     * Not until the vendor opens the list. That was the first build, copied from the new-order
     * popup, and it is the wrong contract: a new order is information, an invitation is a decision
     * the admin is blocked on. Opening the list and closing it again used to silence the prompt
     * with nobody any further forward.
     */
    public function test_an_admin_invitation_is_raised_until_it_is_answered(): void
    {
        [$offer] = $this->fixture();

        // The prompt moved to the dashboard only (see layouts/vendor/app.blade.php): rendering it
        // on every screen made answering it a race against the next page load putting it back up.
        // Its title is also lower case now — `VendorPromotionInvitations::pending()` builds it.
        $title = translate('BOGO campaign request');

        // The fixture's BOGO row is the store's own request, so it must NOT prompt.
        $this->actingAsVendor()
            ->get(route('vendor.dashboard'))
            ->assertOk()
            ->assertDontSee($title, false);

        BogoOfferStore::where('bogo_offer_id', $offer->id)->update([
            'status' => 'pending',
            'requested_by' => 'admin',
            'checked' => 0,
        ]);

        // Raised on the dashboard...
        $this->actingAsVendor()
            ->get(route('vendor.dashboard'))
            ->assertOk()
            ->assertSee($title, false);

        // ...and nowhere else, which is the point of the move.
        $this->actingAsVendor()
            ->get(route('vendor.happy-hour.list'))
            ->assertOk()
            ->assertDontSee($title, false);
    }

    /** @return array{0: BogoOffer, 1: HappyHour} */
    /**
     * The three BOGO writes -- join, answer, leave -- pinned before the controller was moved onto
     * BogoOfferVendorService.
     *
     * join and resubmit answer JSON (the picker is an ajax form); respond and leave redirect.
     */
    public function test_a_store_joins_a_bogo_offer_with_its_own_selection(): void
    {
        [$offer] = $this->fixture();

        $enrollment = BogoOfferStore::with('items')->where('bogo_offer_id', $offer->id)->firstOrFail();
        $payload = $enrollment->pickerPayload();

        if (empty($payload['buy'])) {
            $this->markTestSkipped('the fixture store has no frozen item to re-offer');
        }

        // A clean slate, so this is a first join rather than a rework.
        $enrollment->items()->delete();
        $enrollment->delete();

        $response = $this->actingAsVendor()->postJson(route('vendor.bogo-offer.join', $offer->id), [
            'buy_items' => json_encode($payload['buy']),
            'get_items' => json_encode($payload['get']),
        ]);

        $this->assertSame(200, $response->getStatusCode(), 'the join must be accepted');

        $fresh = BogoOfferStore::where('bogo_offer_id', $offer->id)->where('store_id', $this->store->id)->first();

        $this->assertNotNull($fresh);
        $this->assertSame(BogoOfferStore::STATUS_PENDING, $fresh->status, 'a store join lands pending');
        $this->assertSame('store', $fresh->requested_by);
        $this->assertNotEmpty($fresh->combination_signature, 'the selection is signed so a duplicate is refused');
    }

    /** A second join is refused in the legacy panel dialect and adds no row. */
    public function test_joining_a_bogo_offer_twice_is_refused(): void
    {
        [$offer] = $this->fixture();

        $response = $this->actingAsVendor()->postJson(route('vendor.bogo-offer.join', $offer->id), [
            'buy_items' => json_encode([]),
            'get_items' => json_encode([]),
        ]);

        $this->assertSame(403, $response->getStatusCode());
        $this->assertArrayHasKey('errors', $response->json());
        $this->assertSame(
            1,
            BogoOfferStore::where('bogo_offer_id', $offer->id)->where('store_id', $this->store->id)->count(),
        );
    }

    public function test_the_store_answers_an_admin_bogo_request(): void
    {
        [$offer] = $this->fixture();

        BogoOfferStore::where('bogo_offer_id', $offer->id)->where('store_id', $this->store->id)->update([
            'status' => BogoOfferStore::STATUS_PENDING,
            'requested_by' => 'admin',
        ]);

        $this->actingAsVendor()
            ->post(route('vendor.bogo-offer.respond', [$offer->id, BogoOfferStore::STATUS_REJECTED]), [
                'rejection_reason' => 'not our menu',
            ])
            ->assertRedirect();

        $enrollment = BogoOfferStore::where('bogo_offer_id', $offer->id)
            ->where('store_id', $this->store->id)->first();

        $this->assertSame(BogoOfferStore::STATUS_REJECTED, $enrollment->status);
        $this->assertSame('not our menu', $enrollment->rejection_reason);
        $this->assertSame('store', $enrollment->rejected_by);
    }

    /** An unanswered admin request is answered, not cancelled; an approved one can be left. */
    public function test_leaving_a_bogo_offer_removes_the_enrolment_and_its_lines(): void
    {
        [$offer] = $this->fixture();

        $enrollment = BogoOfferStore::where('bogo_offer_id', $offer->id)->where('store_id', $this->store->id)->firstOrFail();
        $enrollmentId = $enrollment->id;

        $this->actingAsVendor()->delete(route('vendor.bogo-offer.leave', $offer->id))->assertRedirect();

        $this->assertNull(BogoOfferStore::find($enrollmentId), 'leaving must delete the enrolment');
        $this->assertSame(0, BogoOfferItem::where('bogo_offer_store_id', $enrollmentId)->count(),
            'and its frozen lines with it');
    }

    /** The picker endpoint is the one JSON read; it must stay an array of this store\'s items. */
    public function test_the_bogo_picker_stays_a_plain_list(): void
    {
        $rows = $this->actingAsVendor()->getJson(route('vendor.bogo-offer.store-items'))->assertOk()->json();

        $this->assertIsArray($rows);

        foreach ($rows as $row) {
            $this->assertArrayHasKey('id', $row);
            $this->assertArrayHasKey('name', $row);
        }
    }

    /**
     * Join, answer and leave -- the three happy-hour writes, which had no panel coverage at all.
     *
     * Pinned before the controller was moved onto HappyHourVendorService, so a wording or state
     * change shows up here rather than in production.
     */
    public function test_a_store_can_join_a_happy_hour_it_is_not_on(): void
    {
        [, $happyHour] = $this->fixture();

        // The fixture already enrols this store, so the join has to be offered a clean one.
        HappyHourStore::where('happy_hour_id', $happyHour->id)->where('store_id', $this->store->id)->delete();

        $this->actingAsVendor()->post(route('vendor.happy-hour.join', $happyHour->id))->assertRedirect();

        $enrollment = HappyHourStore::where('happy_hour_id', $happyHour->id)
            ->where('store_id', $this->store->id)
            ->first();

        $this->assertNotNull($enrollment, 'the join must leave a row behind');
        $this->assertSame(HappyHourStore::STATUS_PENDING, $enrollment->status);
        $this->assertSame('store', $enrollment->requested_by);
        $this->assertSame(0, (int) $enrollment->checked);
    }

    /** A second join is refused and leaves the first row exactly as it was. */
    public function test_joining_twice_changes_nothing(): void
    {
        [, $happyHour] = $this->fixture();

        $before = HappyHourStore::where('happy_hour_id', $happyHour->id)
            ->where('store_id', $this->store->id)->first();

        $this->actingAsVendor()->post(route('vendor.happy-hour.join', $happyHour->id))->assertRedirect();

        $after = $before->fresh();

        $this->assertSame($before->status, $after->status);
        $this->assertSame($before->requested_by, $after->requested_by);
        $this->assertSame(
            1,
            HappyHourStore::where('happy_hour_id', $happyHour->id)->where('store_id', $this->store->id)->count(),
            'a refused join must not add a second row',
        );
    }

    /** The admin asked; the store answers. Both answers are written, and only from pending. */
    public function test_the_store_answers_an_admin_request(): void
    {
        [, $happyHour] = $this->fixture();

        $this->actingAsVendor()
            ->post(route('vendor.happy-hour.respond', [$happyHour->id, HappyHourStore::STATUS_APPROVED]))
            ->assertRedirect();

        $enrollment = HappyHourStore::where('happy_hour_id', $happyHour->id)
            ->where('store_id', $this->store->id)->first();

        $this->assertSame(HappyHourStore::STATUS_APPROVED, $enrollment->status);
        $this->assertNull($enrollment->rejection_reason);

        // Answering again is refused: the row is no longer pending.
        $this->actingAsVendor()
            ->post(route('vendor.happy-hour.respond', [$happyHour->id, HappyHourStore::STATUS_REJECTED]))
            ->assertRedirect();

        $this->assertSame(HappyHourStore::STATUS_APPROVED, $enrollment->fresh()->status,
            'an answered request must not be answerable twice');
    }

    public function test_a_declined_request_keeps_the_reason(): void
    {
        [, $happyHour] = $this->fixture();

        $this->actingAsVendor()
            ->post(route('vendor.happy-hour.respond', [$happyHour->id, HappyHourStore::STATUS_REJECTED]), [
                'rejection_reason' => 'not this week',
            ])
            ->assertRedirect();

        $enrollment = HappyHourStore::where('happy_hour_id', $happyHour->id)
            ->where('store_id', $this->store->id)->first();

        $this->assertSame(HappyHourStore::STATUS_REJECTED, $enrollment->status);
        $this->assertSame('not this week', $enrollment->rejection_reason);
        $this->assertSame('store', $enrollment->rejected_by);
    }

    /** An unanswered admin request is responded to, not cancelled, so leave refuses it. */
    public function test_leaving_removes_an_approved_enrolment_but_not_an_unanswered_request(): void
    {
        [, $happyHour] = $this->fixture();

        $row = HappyHourStore::where('happy_hour_id', $happyHour->id)->where('store_id', $this->store->id)->first();

        $this->actingAsVendor()->delete(route('vendor.happy-hour.leave', $happyHour->id))->assertRedirect();

        $this->assertNotNull($row->fresh(), 'an unanswered admin request must be answered, not deleted');

        $row->update(['status' => HappyHourStore::STATUS_APPROVED, 'requested_by' => 'store']);

        $this->actingAsVendor()->delete(route('vendor.happy-hour.leave', $happyHour->id))->assertRedirect();

        $this->assertNull($row->fresh(), 'leaving an approved happy hour must delete the enrolment');
    }

    /** Opening the list is what marks the admin's requests as seen. */
    public function test_the_list_marks_an_unseen_request_as_checked(): void
    {
        [, $happyHour] = $this->fixture();

        HappyHourStore::where('happy_hour_id', $happyHour->id)
            ->where('store_id', $this->store->id)->update(['checked' => 0]);

        $this->actingAsVendor()->get(route('vendor.happy-hour.list'))->assertOk();

        $this->assertSame(1, (int) HappyHourStore::where('happy_hour_id', $happyHour->id)
            ->where('store_id', $this->store->id)->value('checked'));
    }

    private function fixture(): array
    {
        $item = $this->sellableFixtureItems($this->store, 1)->first();

        $offer = BogoOffer::create([
            'module_id' => $this->store->module_id,
            'title' => 'vendor panel probe',
            'buy_qty' => 1,
            'get_qty' => 1,
            'start_date' => now()->subDay(),
            'end_date' => now()->addWeek(),
            'status' => 1,
        ]);

        $enrollment = BogoOfferStore::create([
            'bogo_offer_id' => $offer->id,
            'store_id' => $this->store->id,
            'status' => 'approved',
            'requested_by' => 'store',
            'joined_at' => now(),
            'combination_signature' => hash('sha256', 'vendor-probe'),
        ]);

        if ($item) {
            foreach (['buy', 'get'] as $type) {
                BogoOfferItem::create([
                    'bogo_offer_store_id' => $enrollment->id,
                    'item_id' => $item->id,
                    'type' => $type,
                    'quantity' => 1,
                    'item_name' => $item->getRawOriginal('name'),
                    'item_image' => $item->image,
                    'price' => $type === 'buy' ? $item->price : 0,
                    'original_price' => $item->price,
                ]);
            }
        }

        $happyHour = HappyHour::create([
            'module_id' => $this->store->module_id,
            'title' => 'vendor happy hour probe',
            'discount' => 10,
            'duration_type' => 'daily',
            'is_permanent' => 0,
            'start_date' => now()->addDay()->toDateString(),
            'end_date' => now()->addDays(5)->toDateString(),
            'start_time' => '09:00:00',
            'end_time' => '10:00:00',
            'status' => 1,
        ]);

        HappyHourStore::create([
            'happy_hour_id' => $happyHour->id,
            'store_id' => $this->store->id,
            'status' => 'pending',
            'requested_by' => 'admin',
            'joined_at' => now(),
        ]);

        return [$offer, $happyHour];
    }

    /**
     * VendorMiddleware compares session('login_remember_token') with the vendor's own and logs
     * the session out when they differ, so authenticating alone is not enough -- and the store
     * must be switched on, or the same middleware redirects home.
     */
    private function actingAsVendor(): self
    {
        return $this->actingAs($this->vendor, 'vendor')
            ->withSession(['login_remember_token' => $this->vendor->login_remember_token]);
    }
}
