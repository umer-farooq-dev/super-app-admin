<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Http\Middleware\VendorMiddleware;
use App\Models\Store;
use App\Models\Vendor;
use App\Models\VendorEmployee;
use App\Navigation\VendorNav;
use App\Services\System\BusinessSettingService;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\Concerns\BuildsVendorRoleFixtures;
use Tests\TestCase;

/**
 * Adversarial cases for chunk 3 (V1 / N1): the vehicle review-status and review-export routes, the
 * vehicle details Reviews card and the sidebars must follow the same gate as the Reviews page.
 *
 * Kept apart from the Test Designer's RentalVehicleReviewGateTest. Every test owns its rows inside a
 * rolled-back transaction: store S (owner O) with vehicle V and review R, and store S2 of another
 * vendor with vehicle V2 and review R2.
 */
class RentalVehicleReviewGateAdversaryTest extends TestCase
{
    use BuildsRentalFixtures, BuildsVendorRoleFixtures, DatabaseTransactions;

    private Vendor $owner;

    private Store $store;

    private int $reviewId;

    private Vendor $otherVendor;

    private Store $otherStore;

    private int $otherVehicleId;

    private int $otherReviewId;

    protected function setUp(): void
    {
        parent::setUp();

        if (! addon_published_status('Rental')) {
            $this->markTestSkipped('the Rental addon is not published');
        }

        $this->buildRentalFixtures();

        $this->owner = $this->makeVendor($this->zoneId);
        DB::table('stores')->where('id', $this->storeId)->update(['vendor_id' => $this->owner->id]);
        $this->store = Store::withoutGlobalScopes()->findOrFail($this->storeId);
        $this->reviewId = $this->makeReview($this->storeId, $this->vehicleId, 'Own store comment');

        $this->otherVendor = $this->makeVendor($this->zoneId);
        $this->otherStore = $this->copyStoreTo($this->otherVendor, $this->store, ['zone_id' => $this->zoneId]);
        $this->otherVehicleId = $this->makeVehicle($this->otherStore->id, 'Other sedan');
        $this->otherReviewId = $this->makeReview($this->otherStore->id, $this->otherVehicleId, 'SECRET-OTHER-STORE-COMMENT');

        $this->setReviews(true, true);
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        BusinessSettingService::forgetCache();
        VendorNav::flush();
        StoreContext::forget();
        parent::tearDown();
    }

    // Fixtures --------------------------------------------------------------------------------

    private function makeVehicle(int $storeId, string $name): int
    {
        return DB::table('vehicles')->insertGetId([
            'name' => $name, 'provider_id' => $storeId, 'zone_id' => $this->zoneId, 'status' => 1,
            'driver_driven_status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function makeReview(int $storeId, int $vehicleId, string $comment): int
    {
        $userId = DB::table('users')->insertGetId([
            'f_name' => 'Rita', 'l_name' => 'Reviewer', 'phone' => '+880'.random_int(100000000, 999999999),
            'email' => 'rita-'.Str::random(6).'@example.com', 'password' => bcrypt('secret'),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $tripId = DB::table('trips')->insertGetId([
            'provider_id' => $storeId, 'zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
            'trip_amount' => 100, 'trip_status' => 'completed', 'payment_status' => 'paid', 'payment_method' => 'cash_on_delivery',
            'trip_type' => 'hourly', 'driven_by' => 'driver', 'quantity' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('trip_details')->insert([
            'trip_id' => $tripId, 'vehicle_id' => $vehicleId, 'quantity' => 1, 'price' => 20,
            'rental_type' => 'hourly', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('vehicle_reviews')->insertGetId([
            'provider_id' => $storeId, 'module_id' => $this->moduleId, 'user_id' => $userId,
            'trip_id' => $tripId, 'vehicle_id' => $vehicleId, 'rating' => 4,
            'comment' => $comment, 'status' => 1, 'review_id' => 'RV-'.Str::random(8),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function setReviews(bool $global, bool $store, ?int $storeId = null): void
    {
        DB::table('business_settings')->updateOrInsert(['key' => 'review_section'], ['value' => $global ? '1' : '0']);
        DB::table('stores')->where('id', $storeId ?? $this->storeId)->update(['reviews_section' => $store ? 1 : 0]);

        BusinessSettingService::forgetCache();
        Helpers::clearBusinessSettingsCache();
        $this->forgetActor();
    }

    /**
     * Put S on a subscription plan with the given package flags. The store's own `reviews_section`
     * switch stays as setReviews() left it (on), which is the case the Reviews page refuses through
     * `subscription:reviews` and VendorNav does not see.
     */
    private function putStoreOnPlan(int $review, int $subStatus = 1, string $model = 'subscription', ?int $expiresInDays = 30, int $isTrial = 0, ?int $storeId = null, int $canceled = 0): void
    {
        $storeId ??= $this->storeId;
        $packageId = DB::table('subscription_packages')->value('id')
            ?? $this->markTestSkipped('dataset needs a subscription package');

        DB::table('stores')->where('id', $storeId)->update([
            'store_business_model' => $model, 'package_id' => $packageId,
        ]);
        DB::table('store_subscriptions')->insert([
            'package_id' => $packageId, 'store_id' => $storeId, 'expiry_date' => now()->addDays($expiresInDays ?? 30), 'validity' => 30,
            'max_order' => 'unlimited', 'max_product' => 'unlimited', 'pos' => 1, 'mobile_app' => 1,
            'chat' => 1, 'review' => $review, 'self_delivery' => 1, 'status' => $subStatus, 'is_trial' => $isTrial,
            'total_package_renewed' => 0, 'renewed_at' => now(), 'is_canceled' => $canceled, 'canceled_by' => $canceled ? 'store' : 'none',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->forgetActor();
    }

    private function employee(array $modules, ?Vendor $vendor = null, ?Store $store = null): VendorEmployee
    {
        $vendor ??= $this->owner;
        $store ??= $this->store;

        return $this->makeEmployee($vendor, $this->makeRole($vendor, $modules), $store);
    }

    private function asOwner(mixed $store = null): self
    {
        return $this->asVendor($this->owner, $store ?? $this->store);
    }

    private function reviewStatus(int $id): int
    {
        return (int) DB::table('vehicle_reviews')->where('id', $id)->value('status');
    }

    private function toasts(): string
    {
        $messages = collect((array) session('toastr::messages'))->pluck('message')->all();
        session()->forget('toastr::messages');

        return implode(' | ', $messages);
    }

    private function exportUrl(array $extra = []): string
    {
        return route('vendor.vehicle.review.export', $extra + ['vehicle_id' => $this->vehicleId, 'type' => 'csv']);
    }

    private function statusUrl(mixed $id): string
    {
        return url('vendor-panel/vehicle/review-status/'.$id);
    }

    private function assertNoDownload(TestResponse $response, string $what): void
    {
        $this->assertNotSame(200, $response->getStatusCode(), "{$what}: must not succeed");
        $this->assertFalse($response->headers->has('Content-Disposition'), "{$what}: nothing may be downloaded");
    }

    private function exportBody(TestResponse $response): string
    {
        $file = $response->baseResponse->getFile();

        return (string) file_get_contents($file->getPathname());
    }

    // A. Paid-feature bypass: a plan without reviews -------------------------------------------

    /** Sanity: the Reviews page itself is refused for a plan without reviews, so N1's "same gate" means refused. */
    public function test_reviews_page_is_refused_on_a_plan_without_reviews(): void
    {
        $this->putStoreOnPlan(0);

        $response = $this->asOwner()->get(route('vendor.rental.reviews'));

        $response->assertStatus(302);
        $this->assertStringContainsString('package does not include', $this->toasts());
    }

    /** C3-F5 (fixed in loop 2): `review-status` has `module:reviews` only, not `subscription:reviews` like the Reviews page. */
    public function test_status_refused_on_a_plan_without_reviews(): void
    {
        $this->putStoreOnPlan(0);

        $response = $this->asOwner()->get(route('vendor.vehicle.review.status', $this->reviewId));

        $response->assertStatus(302);
        $this->assertSame(1, $this->reviewStatus($this->reviewId), 'a plan without reviews must not toggle a review');
    }

    /** C3-F5 (fixed in loop 2): same gap on the export. */
    public function test_export_refused_on_a_plan_without_reviews(): void
    {
        $this->putStoreOnPlan(0);

        $this->assertNoDownload($this->asOwner()->get($this->exportUrl()), 'export on a plan without reviews');
    }

    /** C3-F5 (fixed in loop 2): the details card (with its reply form, whose POST IS refused by subscription:reviews) still shows. */
    public function test_details_card_hidden_on_a_plan_without_reviews(): void
    {
        $this->putStoreOnPlan(0);

        $html = $this->asOwner()->get(route('vendor.vehicle.details', $this->vehicleId))->assertOk()->getContent();

        $this->assertFalse(str_contains($html, 'vendor-panel/vehicle/review-export'), 'the card\'s export link is shown');
        $this->assertFalse(str_contains($html, 'id="columnSearchDatatable"'), 'the reviews table is shown');
    }

    /** C3-F5 (fixed in loop 2): the sidebar links to a Reviews page that will refuse the click. */
    public function test_sidebar_has_no_reviews_link_on_a_plan_without_reviews(): void
    {
        $this->putStoreOnPlan(0);

        $html = preg_replace('/\s+/', ' ', $this->asOwner()->get(route('vendor.vehicle.list'))->assertOk()->getContent());

        $this->assertFalse(str_contains($html, 'href="'.route('vendor.rental.reviews').'"'), 'the v1 Reviews link is shown');
        $this->assertFalse(str_contains($html, 'data-id="rce-rev"'), 'the v2 Reviews item is shown');
    }

    /** C3-F5 (fixed in loop 2): an expired plan (`unsubscribed`) is turned away from the Reviews page but can still toggle. */
    public function test_status_refused_for_an_unsubscribed_store(): void
    {
        DB::table('stores')->where('id', $this->storeId)->update(['store_business_model' => 'unsubscribed']);
        $this->forgetActor();

        $this->asOwner()->get(route('vendor.rental.reviews'))->assertStatus(302);
        $this->assertStringContainsString('subscription is expired', $this->toasts(), 'sanity: the Reviews page refuses');

        $this->asOwner()->get(route('vendor.vehicle.review.status', $this->reviewId));
        $this->assertSame(1, $this->reviewStatus($this->reviewId), 'an expired plan must not toggle a review');
    }

    /** Control: a plan WITH reviews keeps the routes working, so the cases above are about the package flag. */
    public function test_status_toggles_on_a_plan_with_reviews(): void
    {
        $this->putStoreOnPlan(1);

        $this->asOwner()->get(route('vendor.vehicle.review.status', $this->reviewId))->assertRedirect();

        $this->assertSame(0, $this->reviewStatus($this->reviewId));
    }

    // A2. Loop 2: panelAllowed() copies the Subscription middleware's branches. Parity, state by state.

    /** @return array<string, array{0: string, 1: bool, 2: ?string}> state, expected allowed, Reviews page toast when refused */
    public static function planStates(): array
    {
        return [
            'commission' => ['commission', true, null],
            'commission with a review=0 plan row' => ['commission_review0_row', true, null],
            'subscription, plan review=1' => ['sub_review1', true, null],
            'subscription, plan review=0' => ['sub_review0', false, 'package does not include'],
            'subscription, trial plan review=1' => ['sub_trial_review1', true, null],
            'subscription, no plan row' => ['sub_no_row', false, 'not subscribed to any package'],
            'subscription, plan expired (date past, status 1), review=1' => ['sub_expired_review1', true, null],
            'subscription, plan expired (date past, status 1), review=0' => ['sub_expired_review0', false, 'package does not include'],
            'subscription, approved store, only an inactive row review=1' => ['sub_inactive_approved', false, 'not subscribed to any package'],
            // A store under review: VendorMiddleware bounces the Reviews page to the dashboard (no toast),
            // but `vendor.vehicle.*` is on its STORE_REVIEW_ROUTES list, so review-status/export and the
            // details card are reached, and panelAllowed() never asks isApproved(). FAILS with review=1.
            'store under review (pending), held plan review=1' => ['review_pending_review1', false, null],
            'store under review (pending), held plan review=0' => ['review_pending_review0', false, null],
            'store under review (approval NULL), held plan review=1' => ['review_null_review1', false, null],
            'store denied, commission' => ['review_denied_commission', false, null],
            'subscription, active row review=0 then a newer inactive row review=1' => ['sub_active0_newer_inactive1', false, null],
            'subscription, active row review=1 then a newer inactive row review=0' => ['sub_active1_newer_inactive0', null, null],
            'unsubscribed' => ['unsubscribed', false, 'subscription is expired'],
            'unsubscribed with an active plan row review=1' => ['unsubscribed_active_review1', false, 'subscription is expired'],
            'none' => ['none', false, 'business plan'],
            'subscription review=1 but store reviews_section=0' => ['sub_review1_switch_off', false, 'Access denied'],
            'commission store with status 0' => ['commission_status0', null, null],
            'subscription review=0 store with status 0' => ['sub_review0_status0', false, null],
            // Loop 4: panelAllowed() now asks Helpers::vendor_route_subscription_ok() (store_sub) while the
            // page asks the Subscription middleware (effective_subscription). Same answer for an approved store?
            'subscription, no own row, another store has an active row review=1' => ['sub_no_row_other_store_review1', false, 'not subscribed to any package'],
            'subscription, own row review=0, another store newer active row review=1' => ['sub_review0_other_store_newer_review1', false, 'package does not include'],
            'subscription, two active rows review=0 then newer review=1' => ['sub_two_active_0_then_1', null, null],
            'subscription, two active rows review=1 then newer review=0' => ['sub_two_active_1_then_0', null, null],
            'subscription, trial plan review=0' => ['sub_trial_review0', false, 'package does not include'],
            'subscription, canceled plan (still status 1) review=1' => ['sub_canceled_review1', null, null],
            'subscription, canceled plan (still status 1) review=0' => ['sub_canceled_review0', false, null],
            'subscription, trial expired yesterday (status 1) review=1' => ['sub_trial_expired_review1', null, null],
        ];
    }

    private function applyPlanState(string $state): void
    {
        match ($state) {
            'commission' => null,
            'commission_review0_row' => $this->putStoreOnPlan(0, 1, 'commission'),
            'sub_review1' => $this->putStoreOnPlan(1),
            'sub_review0' => $this->putStoreOnPlan(0),
            'sub_trial_review1' => $this->putStoreOnPlan(1, 1, 'subscription', 30, 1),
            'sub_no_row' => DB::table('stores')->where('id', $this->storeId)->update(['store_business_model' => 'subscription']),
            'sub_expired_review1' => $this->putStoreOnPlan(1, 1, 'subscription', -5),
            'sub_expired_review0' => $this->putStoreOnPlan(0, 1, 'subscription', -5),
            'sub_inactive_approved' => $this->putStoreOnPlan(1, 0),
            'review_pending_review1' => [$this->putStoreOnPlan(1, 0), $this->setApproval('pending')],
            'review_pending_review0' => [$this->putStoreOnPlan(0, 0), $this->setApproval('pending')],
            'review_null_review1' => [$this->putStoreOnPlan(1, 0), $this->setApproval(null)],
            'review_denied_commission' => $this->setApproval('denied'),
            'sub_active0_newer_inactive1' => [$this->putStoreOnPlan(0), $this->putStoreOnPlan(1, 0)],
            'sub_active1_newer_inactive0' => [$this->putStoreOnPlan(1), $this->putStoreOnPlan(0, 0)],
            'unsubscribed' => DB::table('stores')->where('id', $this->storeId)->update(['store_business_model' => 'unsubscribed']),
            'unsubscribed_active_review1' => $this->putStoreOnPlan(1, 1, 'unsubscribed'),
            'none' => DB::table('stores')->where('id', $this->storeId)->update(['store_business_model' => 'none']),
            'sub_review1_switch_off' => [$this->putStoreOnPlan(1), $this->setReviews(true, false)],
            'commission_status0' => DB::table('stores')->where('id', $this->storeId)->update(['status' => 0]),
            'sub_review0_status0' => [$this->putStoreOnPlan(0), DB::table('stores')->where('id', $this->storeId)->update(['status' => 0])],
            'sub_no_row_other_store_review1' => [DB::table('stores')->where('id', $this->storeId)->update(['store_business_model' => 'subscription']), $this->putStoreOnPlan(1, 1, 'subscription', 30, 0, $this->otherStore->id)],
            'sub_review0_other_store_newer_review1' => [$this->putStoreOnPlan(0), $this->putStoreOnPlan(1, 1, 'subscription', 30, 0, $this->otherStore->id)],
            'sub_two_active_0_then_1' => [$this->putStoreOnPlan(0), $this->putStoreOnPlan(1)],
            'sub_two_active_1_then_0' => [$this->putStoreOnPlan(1), $this->putStoreOnPlan(0)],
            'sub_trial_review0' => $this->putStoreOnPlan(0, 1, 'subscription', 30, 1),
            'sub_canceled_review1' => $this->putStoreOnPlan(1, 1, 'subscription', 30, 0, null, 1),
            'sub_canceled_review0' => $this->putStoreOnPlan(0, 1, 'subscription', 30, 0, null, 1),
            'sub_trial_expired_review1' => $this->putStoreOnPlan(1, 1, 'subscription', -1, 1),
        };
        $this->forgetActor();
    }

    /**
     * The Reviews page (real `module:reviews` + `subscription:reviews` middleware) and everything that
     * reads panelAllowed() -- the details card, the v1/v2 sidebar link -- plus the review-status route
     * must give one answer for every store/plan state. `$expected` null = no fixed expectation, only parity.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('planStates')]
    public function test_panel_gate_matches_the_reviews_page_middleware(string $state, ?bool $expected, ?string $toast): void
    {
        $this->applyPlanState($state);

        $page = $this->asOwner()->get(route('vendor.rental.reviews'));
        $pageToasts = $this->toasts();
        $pageAllowed = $page->getStatusCode() === 200;
        $pageOutcome = $page->getStatusCode().($page->isRedirect() ? ' -> '.$page->headers->get('Location') : '')
            .($page->getStatusCode() >= 500 ? ' '.Str::limit(strip_tags((string) ($page->exception?->getMessage() ?? '')), 300) : '');

        $details = $this->asOwner()->get(route('vendor.vehicle.details', $this->vehicleId));
        $this->toasts();
        if ($details->getStatusCode() !== 200) {
            // The whole store is turned away upstream (VendorMiddleware), so no gate is reached here.
            $this->assertFalse($pageAllowed, "{$state}: details refused but the Reviews page opened");
            $this->assertSame(1, $this->reviewStatusAfterToggle(), "{$state}: store refused, the toggle must not run");

            return;
        }
        $html = $details->getContent();
        $cardShown = str_contains($html, 'vendor-panel/vehicle/review-export') && str_contains($html, 'id="columnSearchDatatable"');

        $list = preg_replace('/\s+/', ' ', $this->asOwner()->get(route('vendor.vehicle.list'))->assertOk()->getContent());
        $this->toasts();
        $v1Link = str_contains($list, 'href="'.route('vendor.rental.reviews').'"');
        $v2Link = str_contains($list, 'data-id="rce-rev"');

        $exported = $this->asOwner()->get($this->exportUrl())->getStatusCode() === 200;
        $this->toasts();
        $toggled = $this->reviewStatusAfterToggle() === 0;

        $report = "{$state}: page=".var_export($pageAllowed, true)." ({$pageOutcome}) card=".var_export($cardShown, true)
            .' v1='.var_export($v1Link, true).' v2='.var_export($v2Link, true).' export='.var_export($exported, true).' toggle='.var_export($toggled, true)
            ." page toasts=[{$pageToasts}]";

        $this->assertSame($pageAllowed, $cardShown, $report);
        $this->assertSame($pageAllowed, $v1Link, $report);
        $this->assertSame($pageAllowed, $v2Link, $report);
        $this->assertSame($pageAllowed, $exported, $report);
        $this->assertSame($pageAllowed, $toggled, $report);
        if ($expected !== null) {
            $this->assertSame($expected, $pageAllowed, $report);
        }
        if ($toast !== null) {
            $this->assertStringContainsString($toast, $pageToasts, $report);
        }
    }

    /** Loop 4: the plan helper behind panelAllowed() judged for an employee (vendor_employee guard), not only the owner. */
    public function test_employee_card_follows_the_plan_like_the_reviews_page(): void
    {
        $employee = $this->employee(['vehicle', 'reviews']);
        foreach ([0, 1] as $review) {
            $this->putStoreOnPlan($review);
            $page = $this->asEmployee($employee, $this->store)->get(route('vendor.rental.reviews'));
            $this->toasts();
            $html = $this->asEmployee($employee, $this->store)->get(route('vendor.vehicle.details', $this->vehicleId))->assertOk()->getContent();
            $this->toasts();

            $this->assertSame($review === 1, $page->getStatusCode() === 200, "review={$review}: page");
            $this->assertSame($review === 1, str_contains($html, 'vendor-panel/vehicle/review-export'), "review={$review}: card");
        }
    }

    /** @return array<string, array{0: int, 1: int, 2: bool, 3: bool}> S plan review, sibling plan review, as employee, expected allowed */
    public static function siblingPlans(): array
    {
        return [
            'owner: S review=1, sibling review=0' => [1, 0, false, false],
            'owner: S review=0, sibling review=1' => [0, 1, false, true],
            'employee: S review=1, sibling review=0' => [1, 0, true, false],
            'employee: S review=0, sibling review=1' => [0, 1, true, true],
        ];
    }

    /**
     * Loop 4: the plan helper and the Subscription middleware judge Helpers::get_store_data(); the export
     * and the toggle act on StoreContext::id(). With the session on a sibling store on another plan, the
     * gate must judge the sibling's plan, not the home store's (fixed expectation, not parity).
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('siblingPlans')]
    public function test_gate_judges_the_plan_of_the_store_in_session(int $homeReview, int $siblingReview, bool $asEmployee, bool $allowed): void
    {
        $sibling = $this->copyStoreTo($this->owner, $this->store, ['zone_id' => $this->zoneId]);
        DB::table('stores')->where('id', $sibling->id)->update(['reviews_section' => 1, 'approval_status' => Store::APPROVAL_APPROVED]);
        $siblingVehicle = $this->makeVehicle($sibling->id, 'Sibling coupe');
        $siblingReviewId = $this->makeReview($sibling->id, $siblingVehicle, 'SIBLING-COMMENT');
        $this->putStoreOnPlan($homeReview);
        $this->putStoreOnPlan($siblingReview, 1, 'subscription', 30, 0, $sibling->id);
        $employee = $asEmployee ? $this->employee(['vehicle', 'reviews']) : null;
        $as = fn () => $employee ? $this->asEmployee($employee, $sibling) : $this->asOwner($sibling);

        $page = $as()->get(route('vendor.rental.reviews'));
        $this->toasts();
        $details = $as()->get(route('vendor.vehicle.details', $siblingVehicle));
        $this->toasts();
        $export = $as()->get(route('vendor.vehicle.review.export', ['type' => 'csv']));
        $this->toasts();
        $as()->get(route('vendor.vehicle.review.status', $siblingReviewId));
        $this->toasts();

        $this->assertSame($allowed, $page->getStatusCode() === 200, 'Reviews page');
        $this->assertSame(200, $details->getStatusCode(), 'details: '.$this->errorOf($details));
        $this->assertSame($allowed, str_contains($details->getContent(), 'vendor-panel/vehicle/review-export'), 'details card');
        $this->assertSame($allowed, $export->getStatusCode() === 200 && $export->headers->has('Content-Disposition'), 'export');
        $this->assertSame($allowed ? 0 : 1, $this->reviewStatus($siblingReviewId), 'toggle');
        if ($allowed) {
            $body = $this->exportBody($export);
            $this->assertStringContainsString('SIBLING-COMMENT', $body, 'export holds the sibling rows');
            $this->assertStringNotContainsString('Own store comment', $body, 'export holds the home store rows');
        }
    }

    private function setApproval(?string $status): void
    {
        DB::table('stores')->where('id', $this->storeId)->update(['approval_status' => $status]);
    }

    private function reviewStatusAfterToggle(): int
    {
        $this->asOwner()->get(route('vendor.vehicle.review.status', $this->reviewId));
        $this->toasts();

        return $this->reviewStatus($this->reviewId);
    }

    // B. customer_engagement without vehicle ---------------------------------------------------

    /**
     * FAILS today (minor): VendorNav::can('reviews') is true for this employee and the Reviews page shows
     * an export button that points at `vendor.vehicle.review.export`, but that route also sits inside
     * the `module:vehicle` group, so the button is refused.
     */
    public function test_engagement_only_employee_can_use_the_reviews_page_export_button(): void
    {
        $employee = $this->employee(['customer_engagement']);

        $page = $this->asEmployee($employee, $this->store)->get(route('vendor.rental.reviews'));
        $page->assertOk();
        $this->assertTrue(str_contains($page->getContent(), 'vendor-panel/vehicle/review-export'), 'the page offers the export');

        $export = $this->asEmployee($employee, $this->store)->get(route('vendor.vehicle.review.export', ['type' => 'csv']));

        $this->assertSame(200, $export->getStatusCode(), 'the export the page offers must download: '.$this->toasts());
    }

    // Cross-store and tampering (expected to hold) -------------------------------------------------

    public function test_other_vendors_employee_cannot_toggle_this_stores_review(): void
    {
        $intruder = $this->employee(['vehicle', 'reviews'], $this->otherVendor, $this->otherStore);
        $this->setReviews(true, true, $this->otherStore->id);

        $this->asEmployee($intruder, $this->otherStore)->get(route('vendor.vehicle.review.status', $this->reviewId))->assertStatus(302);
        $this->assertStringContainsString('No data found', $this->toasts());
        $this->assertSame(1, $this->reviewStatus($this->reviewId));

        // Even pointing the session at S, which the intruder's vendor does not own.
        $this->asEmployee($intruder, $this->store)->get(route('vendor.vehicle.review.status', $this->reviewId))->assertStatus(302);
        $this->assertSame(1, $this->reviewStatus($this->reviewId));
    }

    public function test_session_pointed_at_another_vendors_store_does_not_reach_its_review(): void
    {
        $this->setReviews(true, true, $this->otherStore->id);

        $this->asOwner($this->otherStore->id)->get(route('vendor.vehicle.review.status', $this->otherReviewId))->assertStatus(302);

        $this->assertSame(1, $this->reviewStatus($this->otherReviewId), "S2's review is untouched");
    }

    /** A sibling store of the same vendor with reviews OFF: its review stays out of reach from S, and S's from it. */
    public function test_sibling_store_with_reviews_off_is_not_reachable(): void
    {
        $sibling = $this->copyStoreTo($this->owner, $this->store, ['zone_id' => $this->zoneId, 'reviews_section' => 0]);
        $siblingReview = $this->makeReview($sibling->id, $this->makeVehicle($sibling->id, 'Sibling sedan'), 'Sibling comment');

        $this->asOwner()->get(route('vendor.vehicle.review.status', $siblingReview))->assertStatus(302);
        $this->assertSame(1, $this->reviewStatus($siblingReview), 'from S: the sibling review is not S\'s');

        $employee = $this->employee(['vehicle', 'reviews']);
        $this->asEmployee($employee, $sibling)->get(route('vendor.vehicle.review.status', $siblingReview))->assertStatus(302);
        $this->assertStringContainsString('Access denied', $this->toasts(), 'on the sibling: its switch is off');
        $this->assertSame(1, $this->reviewStatus($siblingReview));
    }

    /** Without a store the export query drops its provider filter, so only the gate stops an all-stores dump. */
    public function test_business_level_cannot_export_or_toggle(): void
    {
        $response = $this->asVendor($this->owner)->get(route('vendor.vehicle.review.export', ['type' => 'csv']));
        $this->assertNoDownload($response, 'export at the Business level');

        $this->asVendor($this->owner)->get(route('vendor.vehicle.review.status', $this->reviewId));
        $this->assertSame(1, $this->reviewStatus($this->reviewId));
    }

    public function test_export_with_another_stores_vehicle_or_provider_id_leaks_nothing(): void
    {
        // Control: the reader sees real rows, so the "not contains" checks below mean something.
        $own = $this->asOwner()->get($this->exportUrl());
        $own->assertOk();
        $this->assertStringContainsString('Own store comment', $this->exportBody($own), 'control: own export has own review');

        $response = $this->asOwner()->get($this->exportUrl(['vehicle_id' => $this->otherVehicleId, 'provider_id' => $this->otherStore->id]));
        $response->assertOk();
        $body = $this->exportBody($response);
        $this->assertStringNotContainsString('SECRET-OTHER-STORE-COMMENT', $body);
        $this->assertStringNotContainsString('Other sedan', $body, 'not even the other vehicle\'s name');

        $list = $this->asOwner()->get(route('vendor.vehicle.review.export', ['type' => 'csv', 'provider_id' => $this->otherStore->id, 'search' => 'SECRET']));
        $list->assertOk();
        $this->assertStringNotContainsString('SECRET-OTHER-STORE-COMMENT', $this->exportBody($list));
    }

    // Verbs, ids, query parameters ----------------------------------------------------------------

    public function test_other_verbs_do_not_toggle(): void
    {
        foreach (['post', 'put', 'patch', 'delete'] as $verb) {
            $response = $this->asOwner()->{$verb}(route('vendor.vehicle.review.status', $this->reviewId));
            $this->assertSame(405, $response->getStatusCode(), strtoupper($verb));
            $this->assertSame(1, $this->reviewStatus($this->reviewId), strtoupper($verb).' must not toggle');

            $this->assertSame(405, $this->asOwner()->{$verb}($this->exportUrl())->getStatusCode(), strtoupper($verb).' export');
        }
    }

    public function test_guessed_and_non_numeric_ids_are_refused_cleanly(): void
    {
        foreach (['999999999', 'abc', '0', '-1', "1' OR '1'='1", (string) $this->otherReviewId.'abc'] as $id) {
            $response = $this->asOwner()->get($this->statusUrl(rawurlencode($id)));
            $this->assertSame(302, $response->getStatusCode(), "id {$id}");
            $this->assertStringContainsString('No data found', $this->toasts(), "id {$id}");
        }
        $this->assertSame(1, $this->reviewStatus($this->reviewId));
        $this->assertSame(1, $this->reviewStatus($this->otherReviewId));
    }

    public function test_extra_query_parameters_do_not_widen_the_gate(): void
    {
        $this->setReviews(true, false);

        $query = '?provider_id='.$this->otherStore->id.'&vendor_store_id='.$this->otherStore->id.'&status=1&reviews_section=1';
        $this->asOwner()->get(route('vendor.vehicle.review.status', $this->reviewId).$query)->assertStatus(302);
        $this->assertStringContainsString('Access denied', $this->toasts());
        $this->assertSame(1, $this->reviewStatus($this->reviewId));

        $this->assertNoDownload($this->asOwner()->get($this->exportUrl(['reviews_section' => 1, 'review_section' => 1])), 'export with switch params');
    }

    // Reply IDOR (the card's form) ------------------------------------------------------------------

    public function test_reply_to_another_stores_review_is_refused(): void
    {
        $this->setReviews(true, true, $this->otherStore->id);

        $this->asOwner()->post(route('vendor.rental.review.reply', $this->otherReviewId), ['reply' => 'hijack']);

        $this->assertNull(DB::table('vehicle_reviews')->where('id', $this->otherReviewId)->value('reply'));

        // Control: the same request on the owner's own review does write, so the refusal above is the scoping.
        $this->asOwner()->post(route('vendor.rental.review.reply', $this->reviewId), ['reply' => 'thanks']);
        $this->assertSame('thanks', DB::table('vehicle_reviews')->where('id', $this->reviewId)->value('reply'));
    }

    // Stale cache between actors --------------------------------------------------------------------

    /**
     * VendorNav::$canCache is static. The owner's request leaves `reviews => true` in it; the next
     * actor is switched WITHOUT VendorNav::flush(), so only VendorMiddleware's own per-request flush
     * stands between the vehicle-only employee and the owner's answer.
     */
    public function test_owner_answer_does_not_leak_to_the_next_actor(): void
    {
        $this->asOwner()->get(route('vendor.vehicle.review.status', $this->reviewId))->assertRedirect();
        $this->assertSame(0, $this->reviewStatus($this->reviewId), 'owner toggled it');
        // VendorNav::$canCache now holds the owner's `reviews => true`.

        $employee = VendorEmployee::findOrFail($this->employee(['vehicle'])->id);
        $this->app['auth']->forgetGuards();
        StoreContext::forget();

        $this->actingAs($employee, 'vendor_employee')->withSession([
            'login_remember_token' => $employee->login_remember_token,
            StoreContext::SESSION_KEY => $this->store->id,
        ])->get(route('vendor.vehicle.review.status', $this->reviewId))->assertStatus(302);

        $this->assertStringContainsString('Access denied', $this->toasts());
        $this->assertSame(0, $this->reviewStatus($this->reviewId), 'the vehicle-only employee did not toggle it back');
    }

    /** Same, for a switch turned off between two requests of one actor. */
    public function test_switch_change_is_seen_on_the_next_request(): void
    {
        $this->asOwner()->get(route('vendor.vehicle.review.status', $this->reviewId))->assertRedirect();
        $this->assertSame(0, $this->reviewStatus($this->reviewId));

        DB::table('stores')->where('id', $this->storeId)->update(['reviews_section' => 0]);
        // The store row is memoised per request by StoreContext (PHP-FPM drops it anyway); VendorNav is NOT flushed here.
        StoreContext::forget();
        $this->app['auth']->forgetGuards();

        $owner = Vendor::findOrFail($this->owner->id);
        $this->actingAs($owner, 'vendor')->withSession([
            'login_remember_token' => $owner->login_remember_token,
            StoreContext::SESSION_KEY => $this->store->id,
        ])->get(route('vendor.vehicle.review.status', $this->reviewId))->assertStatus(302);
        $this->assertStringContainsString('Access denied', $this->toasts());
        $this->assertSame(0, $this->reviewStatus($this->reviewId));
    }

    // C. Loop 3: VendorMiddleware refuses vendor.vehicle.review.* for a store under review ----------

    /**
     * Run the real VendorMiddleware for one named route, with a stub in place of the rest of the
     * stack, so the gate's own answer is seen and no controller (AI, bulk import) runs.
     */
    private function gateAnswer(string $name, ?VendorEmployee $employee = null, bool $json = false, ?string $method = null): string
    {
        $route = app('router')->getRoutes()->getByName($name);
        $this->assertNotNull($route, "route {$name} exists");
        $request = Request::create('/'.preg_replace('/\{[^}]+\}/', '1', $route->uri()), $method ?? $route->methods()[0]);
        if ($json) {
            $request->headers->set('Accept', 'application/json');
        }
        $request->setRouteResolver(fn () => $route);
        $session = app('session.store');
        $request->setLaravelSession($session);

        $this->forgetActor();
        $actor = $employee ? VendorEmployee::findOrFail($employee->id) : Vendor::findOrFail($this->owner->id);
        $this->app['auth']->guard($employee ? 'vendor_employee' : 'vendor')->setUser($actor);
        $session->put('login_remember_token', $actor->login_remember_token);
        $session->put(StoreContext::SESSION_KEY, $this->store->id);

        $response = app(VendorMiddleware::class)->handle($request, fn () => response('PASSED'));

        if ($response->getContent() === 'PASSED') {
            return 'pass';
        }
        if ($response->isRedirect()) {
            return $response->headers->get('Location') === route('vendor.dashboard') ? 'refused' : 'redirect '.$response->headers->get('Location');
        }
        if ($response->getStatusCode() === 403 && str_contains((string) $response->getContent(), 'under review')) {
            return 'refused-json';
        }

        return $response->getStatusCode().' '.Str::limit((string) $response->getContent(), 120);
    }

    /** Every route the store-under-review list lets through by prefix, read off the router. */
    private function storeReviewRouteNames(): array
    {
        return collect(app('router')->getRoutes()->getRoutes())
            ->map(fn ($route) => $route->getName())
            ->filter(fn ($name) => $name && Str::is(['vendor.vehicle.*', 'vendor.vehicle_category.*', 'vendor.vehicle_brand.*', 'vendor.providerDashboard'], $name))
            ->values()->all();
    }

    private function isVehicleReviewRoute(string $name): bool
    {
        return str_contains($name, 'review');
    }

    /** @return array<string, array{0: ?string}> */
    public static function unapprovedStates(): array
    {
        return [
            'pending' => ['pending'], 'denied' => ['denied'], 'NULL' => [null], 'empty string' => [''],
            'uppercase APPROVED' => ['APPROVED'], 'Approved' => ['Approved'], 'leading space' => [' approved'],
            'unknown value suspended' => ['suspended'],
        ];
    }

    /**
     * A store under review (any value but exactly `approved`): every vehicle, category, brand and
     * dashboard route passes the gate as before; every vehicle review route is refused, for GET
     * (dashboard redirect), JSON and HEAD (403 JSON).
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('unapprovedStates')]
    public function test_store_under_review_keeps_vehicle_routes_and_loses_review_routes(?string $approval): void
    {
        $this->setApproval($approval);
        $names = $this->storeReviewRouteNames();
        $this->assertGreaterThan(20, count($names), 'sanity: the sweep found the vehicle routes');
        $this->assertContains('vendor.vehicle.review.export', $names);
        $this->assertContains('vendor.vehicle.review.status', $names);

        $wrong = [];
        foreach ($names as $name) {
            $got = $this->gateAnswer($name);
            $route = app('router')->getRoutes()->getByName($name);
            $isGet = in_array('GET', $route->methods(), true);
            $want = $this->isVehicleReviewRoute($name) ? ($isGet ? 'refused' : 'refused-json') : 'pass';
            if ($got !== $want) {
                $wrong[] = "{$name}: want {$want}, got {$got}";
            }
            if ($this->isVehicleReviewRoute($name)) {
                foreach (['json' => [true, null], 'HEAD' => [false, 'HEAD']] as $label => [$json, $method]) {
                    if ($label === 'HEAD' && ! $isGet) {
                        continue;
                    }
                    $got = $this->gateAnswer($name, null, $json, $method);
                    if ($got !== 'refused-json') {
                        $wrong[] = "{$name} ({$label}): want refused-json, got {$got}";
                    }
                }
            }
        }
        $this->assertSame([], $wrong, 'approval '.var_export($approval, true));
    }

    /** The other parts of the panel stay refused for a store under review (the change only narrows). */
    public function test_store_under_review_still_refused_outside_the_list(): void
    {
        $this->setApproval('pending');

        foreach (['vendor.rental.reviews' => 'refused', 'vendor.rental.review.reply' => 'refused-json', 'vendor.trip.list' => 'refused'] as $name => $want) {
            $this->assertSame($want, $this->gateAnswer($name), $name);
        }
        // Service-module item routes on the same list are not touched by the vehicle condition.
        foreach (['vendor.service.list', 'vendor.service.export'] as $name) {
            if (app('router')->getRoutes()->getByName($name)) {
                $this->assertSame('pass', $this->gateAnswer($name), $name);
            }
        }
    }

    /** An approved store: the gate lets every one of those routes through, review routes included. */
    public function test_approved_store_passes_every_vehicle_route(): void
    {
        $this->setApproval('approved');

        foreach ($this->storeReviewRouteNames() as $name) {
            $this->assertSame('pass', $this->gateAnswer($name), $name);
        }
    }

    /** The same for an employee of the store, through the employee branch of the middleware. */
    public function test_employee_of_store_under_review_gets_the_same_gate(): void
    {
        $this->setApproval('pending');
        $employee = $this->employee(['vehicle', 'reviews']);

        foreach ($this->storeReviewRouteNames() as $name) {
            $route = app('router')->getRoutes()->getByName($name);
            $want = $this->isVehicleReviewRoute($name) ? (in_array('GET', $route->methods(), true) ? 'refused' : 'refused-json') : 'pass';
            $this->assertSame($want, $this->gateAnswer($name, $employee), $name);
        }
    }

    /** End to end: an employee with vehicle + reviews on a store under review, over HTTP. */
    public function test_employee_of_store_under_review_over_http(): void
    {
        $this->setApproval('pending');
        $employee = $this->employee(['vehicle', 'reviews']);

        $this->asEmployee($employee, $this->store)->get(route('vendor.vehicle.list'))->assertOk();
        $html = $this->asEmployee($employee, $this->store)->get(route('vendor.vehicle.details', $this->vehicleId))->assertOk()->getContent();
        $this->assertFalse(str_contains($html, 'vendor-panel/vehicle/review-export'), 'card export link hidden');

        $export = $this->asEmployee($employee, $this->store)->get($this->exportUrl());
        $export->assertRedirect(route('vendor.dashboard'));
        $this->assertNoDownload($export, 'export, store under review');

        $this->asEmployee($employee, $this->store)->get(route('vendor.vehicle.review.status', $this->reviewId))->assertRedirect(route('vendor.dashboard'));
        $this->assertSame(1, $this->reviewStatus($this->reviewId), 'store under review must not toggle');

        $reviewsOnly = $this->employee(['customer_engagement']);
        $this->assertNoDownload($this->asEmployee($reviewsOnly, $this->store)->get(route('vendor.vehicle.review.export', ['type' => 'csv'])), 'reviews-only employee, store under review');
    }

    // D. Loop 3: review-export outside module:vehicle -------------------------------------------------

    /** @return array<string, array{0: list<string>}> */
    public static function reviewsOnlyRoles(): array
    {
        return ['customer_engagement' => [['customer_engagement']], 'reviews' => [['reviews']]];
    }

    /** A reviews-only employee now reaches the export: it must still hold only S's rows, whatever is tampered. */
    #[\PHPUnit\Framework\Attributes\DataProvider('reviewsOnlyRoles')]
    public function test_reviews_only_employee_export_is_scoped_to_own_store(array $modules): void
    {
        $employee = $this->employee($modules);
        $sibling = $this->copyStoreTo($this->owner, $this->store, ['zone_id' => $this->zoneId]);
        $siblingVehicle = $this->makeVehicle($sibling->id, 'Sibling coupe');
        $this->makeReview($sibling->id, $siblingVehicle, 'SECRET-SIBLING-COMMENT');

        $get = fn (array $query) => $this->asEmployee($employee, $this->store)->get(route('vendor.vehicle.review.export', $query + ['type' => 'csv']));

        $own = $get([]);
        $own->assertOk();
        $this->assertStringContainsString('Own store comment', $this->exportBody($own), 'control');

        $attacks = [
            'provider_id' => ['provider_id' => $this->otherStore->id],
            'vendor_store_id' => ['vendor_store_id' => $sibling->id],
            'store_id' => ['store_id' => $this->otherStore->id],
            'other vehicle_id' => ['vehicle_id' => $this->otherVehicleId],
            'sibling vehicle_id' => ['vehicle_id' => $siblingVehicle],
            'vehicle_id array' => ['vehicle_id' => [$this->otherVehicleId, $this->vehicleId]],
            'search SQL' => ['search' => "' OR 1=1 -- "],
            'search percent' => ['search' => '%'],
            'search underscore' => ['search' => '_'],
            'search secret' => ['search' => 'SECRET'],
            'sort column' => ['sort' => 'provider_id', 'direction' => 'desc; DROP TABLE x'],
            'sort subquery' => ['sort' => '(select 1)', 'direction' => ['x']],
        ];
        foreach ($attacks as $label => $query) {
            $response = $get($query);
            $this->assertSame(200, $response->getStatusCode(), $label);
            $body = $this->exportBody($response);
            foreach (['SECRET-OTHER-STORE-COMMENT', 'SECRET-SIBLING-COMMENT', 'Other sedan', 'Sibling coupe'] as $secret) {
                $this->assertStringNotContainsString($secret, $body, "{$label}: {$secret}");
            }
        }

        // An employee is the vendor's and reaches every store of it (decision #25): pointed at the
        // sibling, the export holds the sibling's rows only, never S's or another vendor's.
        $toSibling = $this->asEmployee($employee, $sibling)->get(route('vendor.vehicle.review.export', ['type' => 'csv']));
        $toSibling->assertOk();
        $body = $this->exportBody($toSibling);
        $this->assertStringContainsString('SECRET-SIBLING-COMMENT', $body, 'control: sibling export has its own row');
        $this->assertStringNotContainsString('Own store comment', $body, 'sibling export holds S\'s review');
        $this->assertStringNotContainsString('SECRET-OTHER-STORE-COMMENT', $body, 'sibling export holds another vendor\'s review');

        // Another vendor's store in the session falls back to the employee's own store, not S2.
        $toOther = $this->asEmployee($employee, $this->otherStore)->get(route('vendor.vehicle.review.export', ['type' => 'csv']));
        if ($toOther->getStatusCode() === 200) {
            $this->assertStringNotContainsString('SECRET-OTHER-STORE-COMMENT', $this->exportBody($toOther), 'another vendor\'s store reached');
        }
        // Without `business_management` a Business-level session falls back to the employee's store S.
        $fallback = $this->asEmployee($employee)->get(route('vendor.vehicle.review.export', ['type' => 'csv']));
        if ($fallback->getStatusCode() === 200) {
            $body = $this->exportBody($fallback);
            $this->assertStringContainsString('Own store comment', $body, 'fallback is S');
            $this->assertStringNotContainsString('SECRET-SIBLING-COMMENT', $body, 'fallback dumped the sibling');
            $this->assertStringNotContainsString('SECRET-OTHER-STORE-COMMENT', $body, 'fallback dumped another vendor');
        }

        // With it, the Business level has no store, and the export query has no provider filter then:
        // only VendorMiddleware stands between it and an all-stores dump.
        $business = $this->employee(array_merge($modules, ['business_management']));
        $this->assertNoDownload($this->asEmployee($business)->get(route('vendor.vehicle.review.export', ['type' => 'csv'])), 'Business level with business_management');
    }

    /** The error text of a failed response; a file download (BinaryFileResponse) has no `exception` property. */
    private function errorOf(TestResponse $response): string
    {
        $exception = $response->baseResponse->exception ?? null;

        return Str::limit(strip_tags((string) $exception?->getMessage()), 300);
    }

    /** C3-F14 (fixed in loop 4): `search[x]=y` reached panelQuery()'s `(string)` cast -> 500 "Array to string conversion". */
    public function test_export_with_array_search_does_not_error(): void
    {
        $response = $this->asOwner()->get(route('vendor.vehicle.review.export', ['type' => 'csv', 'search' => ['x' => 'y']]));

        $this->assertLessThan(500, $response->getStatusCode(), 'array search: '.$this->errorOf($response));
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'), 'array search: a download');
    }

    /** Loop 4: the export's `search` line, whatever shape or content the query string gives it. */
    public static function exportSearchValues(): array
    {
        return [
            'array' => [['x' => 'y'], null],
            'list array' => [['a', 'b'], null],
            'nested array' => [['x' => ['y' => ['z' => 'w']]], null],
            'empty array' => [[], null],
            'very long string' => [str_repeat('A', 5000), str_repeat('A', 5000)],
            'html / js' => ['<script>alert(1)</script><img src=x onerror=alert(2)>', '<script>alert(1)</script><img src=x onerror=alert(2)>'],
            'blade / php' => ['{{ 7*7 }} <?php echo 1; ?>', '{{ 7*7 }}'],
            'unicode' => ['সার্চ 検索 🚗', 'সার্চ 検索 🚗'],
            'zero' => ['0', null],
            'csv formula' => ['=1+1', '=1+1'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('exportSearchValues')]
    public function test_export_search_value_is_safe(mixed $search, ?string $printed): void
    {
        foreach (['csv' => 'text/csv', 'xlsx' => 'spreadsheetml.sheet'] as $type => $mime) {
            $response = $this->asOwner()->get(route('vendor.vehicle.review.export', ['type' => $type, 'search' => $search]));

            $this->assertSame(200, $response->getStatusCode(), "{$type}: ".$this->errorOf($response));
            $this->assertStringContainsString($mime, (string) $response->headers->get('Content-Type'), "{$type}: content type");
            $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'), "{$type}: download");
            if ($type !== 'csv') {
                continue;
            }
            $body = $this->exportBody($response);
            $this->assertStringNotContainsString('SECRET-OTHER-STORE-COMMENT', $body, 'another store leaked');
            $this->assertStringNotContainsString('Array', $body, 'an array was printed as "Array"');
            $this->assertDoesNotMatchRegularExpression('/(^|,)"?[=+@-]/m', $body, 'a CSV cell starts with a formula character');
            if ($printed !== null) {
                // Escaped in the export view, so the reader keeps it as text instead of parsing it as markup.
                $this->assertStringContainsString($printed, $body, 'the search line shows the literal value');
            }
        }
    }

    /** review-status stays in module:vehicle: a reviews-only employee cannot toggle, and the Reviews page offers no toggle. */
    public function test_reviews_only_employee_cannot_toggle_and_page_offers_no_toggle(): void
    {
        $employee = $this->employee(['customer_engagement']);

        $page = $this->asEmployee($employee, $this->store)->get(route('vendor.rental.reviews'))->assertOk()->getContent();
        $this->assertFalse(str_contains($page, 'vendor-panel/vehicle/review-status'), 'the Reviews page offers a toggle it cannot use');

        $this->asEmployee($employee, $this->store)->get(route('vendor.vehicle.review.status', $this->reviewId))->assertStatus(302);
        $this->assertSame(1, $this->reviewStatus($this->reviewId));
    }

    /** The vehicle-only employee (no reviews) still cannot export. */
    public function test_vehicle_only_employee_cannot_export(): void
    {
        $employee = $this->employee(['vehicle']);

        $this->assertNoDownload($this->asEmployee($employee, $this->store)->get($this->exportUrl()), 'vehicle-only export');
    }

    // E. Loop 3: the Reviews page export links send type=xlsx / type=csv ---------------------------

    private function pageExportLinks(array $query = []): array
    {
        $html = $this->asOwner()->get(route('vendor.rental.reviews', $query))->assertOk()->getContent();
        $links = [];
        foreach (['export-excel', 'export-csv'] as $id) {
            $this->assertSame(1, preg_match('/id="'.$id.'"[^>]*href="([^"]+)"/s', $html, $m), "{$id} link found");
            $links[$id] = html_entity_decode($m[1]);
        }

        return $links;
    }

    private function assertFormat(TestResponse $response, string $ext, string $mime, string $label): void
    {
        $response->assertOk();
        $this->assertStringContainsString($mime, (string) $response->headers->get('Content-Type'), "{$label}: content type");
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'), "{$label}: attachment");
        $this->assertStringContainsString('Vehicle-reviews.'.$ext, (string) $response->headers->get('Content-Disposition'), "{$label}: file name");
    }

    public function test_reviews_page_export_links_download_the_named_format(): void
    {
        $xlsx = 'spreadsheetml.sheet';
        $links = $this->pageExportLinks();

        $csv = $this->asOwner()->get($links['export-csv']);
        $this->assertFormat($csv, 'csv', 'text/csv', 'CSV link');
        $this->assertStringContainsString('Own store comment', $this->exportBody($csv));
        $this->assertFormat($this->asOwner()->get($links['export-excel']), 'xlsx', $xlsx, 'Excel link');

        // The page's search travels with both links.
        $searched = $this->pageExportLinks(['search' => 'Own']);
        foreach ($searched as $id => $href) {
            $this->assertStringContainsString('search=Own', $href, $id);
        }
        $this->assertFormat($this->asOwner()->get($searched['export-csv']), 'csv', 'text/csv', 'CSV link with search');

        // Direct values: a bad, missing, array or upper-case type falls back to xlsx, never an error.
        foreach (['bad' => ['type' => 'pdf'], 'none' => [], 'array' => ['type' => ['csv']], 'upper' => ['type' => 'CSV'], 'old export_type' => ['export_type' => 'excel']] as $label => $query) {
            $this->assertFormat($this->asOwner()->get(route('vendor.vehicle.review.export', $query)), 'xlsx', $xlsx, $label);
        }
    }
}
