<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Models\Store;
use App\Models\Vendor;
use App\Models\VendorEmployee;
use App\Services\System\BusinessSettingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Rental\Support\RentalTripTypes;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\Concerns\BuildsVendorRoleFixtures;
use Tests\TestCase;

/**
 * V1: in the rental vendor panel the sidebar Reviews link, the vehicle details Reviews card and the
 * vehicle review-status / review-export routes all follow one gate -- the global `review_section`
 * switch, the store's `reviews_section` switch and a `reviews` or `customer_engagement` grant.
 *
 * Every test builds its own rows (a rental store S with a vehicle and a review R, a second store S2
 * of another vendor with its own review R2) inside a rolled-back transaction.
 */
class RentalVehicleReviewGateTest extends TestCase
{
    use BuildsRentalFixtures, BuildsVendorRoleFixtures, DatabaseTransactions;

    private const EXPORT_MARKER = 'vendor-panel/vehicle/review-export';

    private const TABLE_MARKER = 'id="columnSearchDatatable"';

    private Vendor $owner;

    private Store $store;

    private int $reviewId;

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

        $this->reviewId = $this->makeReview($this->storeId, $this->vehicleId);

        // Another vendor's rental store with its own vehicle and review.
        $otherVendor = $this->makeVendor($this->zoneId);
        $other = $this->copyStoreTo($otherVendor, $this->store, ['zone_id' => $this->zoneId]);
        $this->otherVehicleId = DB::table('vehicles')->insertGetId([
            'name' => 'Other sedan', 'provider_id' => $other->id, 'zone_id' => $this->zoneId, 'status' => 1,
            'driver_driven_status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->otherReviewId = $this->makeReview($other->id, $this->otherVehicleId);

        $this->setReviews(true, true);
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        BusinessSettingService::forgetCache();
        \App\Navigation\VendorNav::flush();
        parent::tearDown();
    }

    // Fixtures --------------------------------------------------------------------------------

    private function makeReview(int $storeId, int $vehicleId): int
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
            'comment' => 'Nice ride', 'status' => 1, 'review_id' => 'RV-'.Str::random(5),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Set both switches, then drop the three caches that would otherwise keep the old answer. */
    private function setReviews(bool $global, bool $store): void
    {
        DB::table('business_settings')->updateOrInsert(['key' => 'review_section'], ['value' => $global ? '1' : '0']);
        DB::table('stores')->where('id', $this->storeId)->update(['reviews_section' => $store ? 1 : 0]);

        // The settings sit behind a service memo AND ApiCache; the clear below drops both.
        BusinessSettingService::forgetCache();
        Helpers::clearBusinessSettingsCache();
        $this->forgetActor();
    }

    /** @param list<string> $modules */
    private function employee(array $modules): VendorEmployee
    {
        return $this->makeEmployee($this->owner, $this->makeRole($this->owner, $modules), $this->store);
    }

    private function asOwner(): self
    {
        return $this->asVendor($this->owner, $this->store);
    }

    private function asRoleEmployee(array $modules): self
    {
        return $this->asEmployee($this->employee($modules), $this->store);
    }

    private function reviewStatus(int $id): int
    {
        return (int) DB::table('vehicle_reviews')->where('id', $id)->value('status');
    }

    /** The toasts flashed so far, then forgotten: Toastr appends, so a second request in one test must not reuse the first one's. */
    private function toasts(): string
    {
        $messages = collect((array) session('toastr::messages'))->pluck('message')->all();
        session()->forget('toastr::messages');

        return implode(' | ', $messages);
    }

    private function exportUrl(): string
    {
        return route('vendor.vehicle.review.export', ['vehicle_id' => $this->vehicleId, 'type' => 'csv']);
    }

    private function assertRefused(TestResponse $response, string $what): void
    {
        $response->assertStatus(302);
        $this->assertStringContainsString('Access denied', $this->toasts(), "{$what}: the refusal toast");
        $this->assertFalse($response->headers->has('Content-Disposition'), "{$what}: nothing may be downloaded");
    }

    private function detailsHtml(self $actor): string
    {
        return $actor->get(route('vendor.vehicle.details', $this->vehicleId))->assertOk()->getContent();
    }

    private function assertNoReviewsCard(string $html, string $why): void
    {
        $this->assertStringNotContainsString(self::EXPORT_MARKER, $html, "{$why}: export link");
        $this->assertStringNotContainsString(self::TABLE_MARKER, $html, "{$why}: reviews table");
    }

    private function assertReviewsCard(string $html, string $why): void
    {
        $this->assertStringContainsString(self::EXPORT_MARKER, $html, "{$why}: export link");
        $this->assertStringContainsString(self::TABLE_MARKER, $html, "{$why}: reviews table");
    }

    // AC12-AC16: vehicle details page -------------------------------------------------------------

    public function test_details_hides_reviews_when_store_switch_off(): void
    {
        $this->setReviews(true, false);

        $this->assertNoReviewsCard($this->detailsHtml($this->asOwner()), 'store switch off');
    }

    public function test_details_hides_reviews_when_global_switch_off(): void
    {
        $this->setReviews(false, true);

        $this->assertNoReviewsCard($this->detailsHtml($this->asOwner()), 'global switch off');
    }

    /** Beyond the spec: both off must not somehow re-open the card. */
    public function test_details_hides_reviews_when_both_switches_off(): void
    {
        $this->setReviews(false, false);

        $this->assertNoReviewsCard($this->detailsHtml($this->asOwner()), 'both switches off');
    }

    public function test_details_shows_reviews_when_both_on(): void
    {
        $this->assertReviewsCard($this->detailsHtml($this->asOwner()), 'both on');
    }

    public function test_details_hides_reviews_for_vehicle_only_employee(): void
    {
        $this->assertNoReviewsCard($this->detailsHtml($this->asRoleEmployee(['vehicle'])), 'vehicle-only employee');
    }

    public function test_details_shows_reviews_for_customer_engagement_employee(): void
    {
        $this->assertReviewsCard($this->detailsHtml($this->asRoleEmployee(['vehicle', 'customer_engagement'])), 'customer_engagement employee');
    }

    // AC17-AC25: the two review routes ------------------------------------------------------------

    public function test_export_refused_when_store_switch_off(): void
    {
        $this->setReviews(true, false);

        $this->assertRefused($this->asOwner()->get($this->exportUrl()), 'export, store switch off');
    }

    public function test_export_refused_when_global_switch_off(): void
    {
        $this->setReviews(false, true);

        $this->assertRefused($this->asOwner()->get($this->exportUrl()), 'export, global switch off');
    }

    public function test_status_refused_when_store_switch_off(): void
    {
        $this->setReviews(true, false);

        $this->assertRefused($this->asOwner()->get(route('vendor.vehicle.review.status', $this->reviewId)), 'status, store switch off');
        $this->assertSame(1, $this->reviewStatus($this->reviewId), 'the review stays as it was');
    }

    public function test_status_refused_when_global_switch_off(): void
    {
        $this->setReviews(false, true);

        $this->assertRefused($this->asOwner()->get(route('vendor.vehicle.review.status', $this->reviewId)), 'status, global switch off');
        $this->assertSame(1, $this->reviewStatus($this->reviewId), 'the review stays as it was');
    }

    /** Beyond the spec: an employee who holds `reviews` is still refused while either switch is off. */
    public function test_routes_refused_for_a_reviews_employee_when_a_switch_is_off(): void
    {
        foreach ([[true, false], [false, true]] as [$global, $store]) {
            $this->setReviews($global, $store);

            $this->assertRefused($this->asRoleEmployee(['vehicle', 'reviews'])->get($this->exportUrl()), 'export, reviews employee');

            $this->assertRefused($this->asRoleEmployee(['vehicle', 'reviews'])->get(route('vendor.vehicle.review.status', $this->reviewId)), 'status, reviews employee');
            $this->assertSame(1, $this->reviewStatus($this->reviewId), 'the review stays as it was');
        }
    }

    public function test_routes_refused_for_vehicle_only_employee(): void
    {
        $employee = $this->employee(['vehicle']);

        $this->assertRefused($this->asEmployee($employee, $this->store)->get($this->exportUrl()), 'export, vehicle-only employee');

        $this->assertRefused($this->asEmployee($employee, $this->store)->get(route('vendor.vehicle.review.status', $this->reviewId)), 'status, vehicle-only employee');
        $this->assertSame(1, $this->reviewStatus($this->reviewId), 'the review stays as it was');
    }

    public function test_export_downloads_when_both_on(): void
    {
        $response = $this->asOwner()->get($this->exportUrl())->assertOk();

        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
    }

    public function test_status_toggles_when_both_on(): void
    {
        $this->asOwner()->get(route('vendor.vehicle.review.status', $this->reviewId))->assertRedirect();

        $this->assertSame(0, $this->reviewStatus($this->reviewId));
    }

    public function test_status_toggles_for_review_roles(): void
    {
        $this->asRoleEmployee(['vehicle', 'customer_engagement'])->get(route('vendor.vehicle.review.status', $this->reviewId))->assertRedirect();
        $this->assertSame(0, $this->reviewStatus($this->reviewId), 'customer_engagement flips it off');

        $this->asRoleEmployee(['vehicle', 'reviews'])->get(route('vendor.vehicle.review.status', $this->reviewId))->assertRedirect();
        $this->assertSame(1, $this->reviewStatus($this->reviewId), 'reviews flips it back on');
    }

    public function test_status_refuses_other_store_review(): void
    {
        $response = $this->asOwner()->get(route('vendor.vehicle.review.status', $this->otherReviewId));

        $response->assertStatus(302);
        $this->assertStringContainsString('No data found', $this->toasts());
        $this->assertSame(1, $this->reviewStatus($this->otherReviewId), "another store's review is untouched");
        $this->assertSame(1, $this->reviewStatus($this->reviewId), 'and so is the owner\'s own');
    }

    // AC26-AC29: both sidebars --------------------------------------------------------------------

    /**
     * The default chrome carries both sidebars in one page: `_sidebar_rental` is always included and
     * `_sidebar_v2_rental` is added with it. The v1-only chrome (`layout.version = v1`) is not used:
     * its old header 500s on `image_full_url` for a fixture user, which has nothing to do with this gate.
     */
    public static function chromes(): array
    {
        return ['both sidebars in the page' => ['v2']];
    }

    /** The old sidebar's engagement block: from its heading to the next sub-title. */
    private function v1Block(string $html): ?string
    {
        $flat = preg_replace('/\s+/', ' ', $html) ?: '';
        $at = strpos($flat, 'nav-subtitle" title="Customer engagement"');
        if ($at === false) {
            return null;
        }
        $next = strpos($flat, '<small class="nav-subtitle"', $at + 10);

        return $next === false ? substr($flat, $at, 4000) : substr($flat, $at, min($next - $at, 4000));
    }

    /** The v2 engagement panel, from its opening tag to the next panel. */
    private function v2Block(string $html): ?string
    {
        $flat = preg_replace('/\s+/', ' ', $html) ?: '';

        return preg_match('/data-panel="engagement"(.*?)(?=<div class="v2-panel-content" data-panel=|<\/aside>\s*<\/aside>)/s', $flat, $m) ? $m[1] : null;
    }

    private function sidebarHtml(self $actor, string $chrome): string
    {
        config(['layout.version' => $chrome]);

        return $actor->get(route('vendor.vehicle.list'))->assertOk()->getContent();
    }

    private function assertReviewsAndChat(string $html, string $chrome, bool $reviews, bool $chat, string $who): void
    {
        $v1 = $this->v1Block($html);
        $this->assertNotNull($v1, "{$who}: v1 heading");
        $this->assertSame($reviews, str_contains($v1, 'href="'.route('vendor.rental.reviews').'"'), "{$who}: v1 Reviews link");
        $this->assertSame($chat, str_contains($v1, 'href="'.route('vendor.message.list').'"'), "{$who}: v1 Chat link");

        $v2 = $this->v2Block($html);
        $this->assertNotNull($v2, "{$who}: v2 engagement panel");
        $this->assertSame($reviews, str_contains($v2, 'data-id="rce-rev"'), "{$who}: v2 Reviews item");
        $this->assertSame($chat, str_contains($v2, 'data-id="rce-chat"'), "{$who}: v2 Chat item");
        $this->assertSame($chat, str_contains($v2, 'href="'.route('vendor.message.list').'"'), "{$who}: v2 Chat link");
    }

    #[DataProvider('chromes')]
    public function test_sidebars_hide_reviews_when_global_switch_off(string $chrome): void
    {
        $this->setReviews(false, true);

        $html = $this->sidebarHtml($this->asOwner(), $chrome);

        // Chat is still granted, so both engagement blocks must exist -- only the Reviews link goes.
        $this->assertNotNull($this->v1Block($html), 'v1 engagement block stays');
        $this->assertNotNull($this->v2Block($html), 'v2 engagement block stays');
        $this->assertStringNotContainsString('data-id="rce-rev"', $html);
        $this->assertStringNotContainsString('href="'.route('vendor.rental.reviews').'"', preg_replace('/\s+/', ' ', $html));
    }

    public static function reviewsOff(): array
    {
        $cases = [];
        foreach (['v2'] as $chrome) {
            $cases["store off, {$chrome}"] = [$chrome, true, false];
            $cases["global off, {$chrome}"] = [$chrome, false, true];
            $cases["both off, {$chrome}"] = [$chrome, false, false];
        }

        return $cases;
    }

    #[DataProvider('reviewsOff')]
    public function test_sidebars_keep_chat_when_reviews_off(string $chrome, bool $global, bool $store): void
    {
        $this->setReviews($global, $store);

        $html = $this->sidebarHtml($this->asOwner(), $chrome);

        $this->assertReviewsAndChat($html, $chrome, false, true, 'owner, reviews off');
    }

    #[DataProvider('chromes')]
    public function test_sidebars_show_reviews_and_chat_when_on(string $chrome): void
    {
        $html = $this->sidebarHtml($this->asOwner(), $chrome);

        $this->assertReviewsAndChat($html, $chrome, true, true, 'owner, both on');
    }

    #[DataProvider('chromes')]
    public function test_sidebars_show_reviews_for_customer_engagement_employee(string $chrome): void
    {
        $html = $this->sidebarHtml($this->asRoleEmployee(['vehicle', 'customer_engagement']), $chrome);

        $v1 = $this->v1Block($html);
        $this->assertNotNull($v1, 'v1 heading');
        $this->assertStringContainsString('href="'.route('vendor.rental.reviews').'"', $v1, 'v1 Reviews link');

        if ($chrome === 'v2') {
            $this->assertStringContainsString('data-id="rce-rev"', (string) $this->v2Block($html), 'v2 Reviews item');
        }
    }

    /** Beyond the spec: a vehicle-only employee sees no Reviews link, whatever the switches say. */
    #[DataProvider('chromes')]
    public function test_sidebars_hide_reviews_for_vehicle_only_employee(string $chrome): void
    {
        $html = $this->sidebarHtml($this->asRoleEmployee(['vehicle']), $chrome);

        $this->assertStringNotContainsString('data-id="rce-rev"', $html);
        $this->assertStringNotContainsString('href="'.route('vendor.rental.reviews').'"', preg_replace('/\s+/', ' ', $html), 'no Reviews link anywhere in the page');
    }
}
