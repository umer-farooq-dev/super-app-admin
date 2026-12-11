<?php

namespace Tests\Feature;

use App\Models\Banner;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Modules\RideShare\Entities\RideCoupon;
use Modules\RideShare\Entities\RiderVehicleCategory;
use Modules\RideShare\Entities\RideDiscount;
use App\Services\Marketing\BannerService;
use Modules\RideShare\Services\Promotion\BannerSetupService;
use Modules\RideShare\Services\Promotion\CouponSetupService;
use Modules\RideShare\Services\Promotion\DiscountSetupService;
use Tests\TestCase;

/**
 * Pins the PromotionManagement services after the repository teardown.
 *
 * These were the first repositories in the module carrying real queries, so the rules below
 * are ones that used to be buried in a repository method and are now the service's own: which
 * banners are in their window, when a coupon is offered to a customer, and what a coupon has
 * to satisfy to actually apply to a trip.
 */
class RideSharePromotionServiceTest extends TestCase
{
    use DatabaseTransactions;

    private int $moduleId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->moduleId = (int) DB::table('modules')->where('module_type', 'ride-share')->value('id');
        Config::set('module.current_module_id', $this->moduleId);
        Config::set('module.current_module_data', ['id' => $this->moduleId]);
    }

    private function banner(array $attributes = []): Banner
    {
        return Banner::create($attributes + [
            'title' => 'probe', 'type' => 'default', 'data' => '', 'status' => 1,
            'module_id' => $this->moduleId, 'time_period' => 'always', 'image' => 'x.png',
        ]);
    }

    /** A coupon aimed at nobody in particular: an empty pivot is what "all" looks like now. */
    private function coupon(array $attributes = []): RideCoupon
    {
        return RideCoupon::create($attributes + [
            'title' => 'probe', 'code' => 'PROBE'.uniqid(), 'coupon_type' => 'free_delivery',
            'discount' => 10, 'discount_type' => 'amount', 'limit' => 1, 'min_purchase' => 0,
            'max_discount' => 0, 'start_date' => now()->subDay(), 'expire_date' => now()->addDay(),
            'status' => 1, 'module_id' => $this->moduleId,
        ]);
    }

    // ---------- banners ----------

    /** An always-on banner shows regardless of dates; a period banner only inside its window. */
    public function test_a_period_banner_shows_only_inside_its_window(): void
    {
        $always = $this->banner(['time_period' => 'always']);
        $inside = $this->banner(['time_period' => 'period', 'start_date' => now()->subDay(), 'end_date' => now()->addDay()]);
        $past = $this->banner(['time_period' => 'period', 'start_date' => now()->subDays(9), 'expire_date' => now()->subDays(2)]);
        $openEnded = $this->banner(['time_period' => 'period', 'start_date' => null]);

        $ids = app(BannerService::class)->getActiveList(['date' => now()->toDateString(), 'module_id' => $this->moduleId], ['per_page' => 500])->pluck('id')->all();

        $this->assertContains($always->id, $ids);
        $this->assertContains($inside->id, $ids);
        $this->assertContains($openEnded->id, $ids, 'a period banner with no start date is always in window');
        $this->assertNotContains($past->id, $ids, 'a closed window drops out');
    }

    public function test_a_switched_off_banner_never_reaches_the_app(): void
    {
        $off = $this->banner(['status' => 0]);

        $this->assertNotContains(
            $off->id,
            app(BannerService::class)->getActiveList(['date' => now()->toDateString(), 'module_id' => $this->moduleId], ['per_page' => 500])->pluck('id')->all()
        );
    }

    public function test_the_admin_banner_list_is_scoped_to_the_current_module(): void
    {
        $otherModule = DB::table('modules')->where('id', '!=', $this->moduleId)->value('id');

        if ($otherModule === null) {
            $this->markTestSkipped('need a second module to prove the scope');
        }

        $mine = $this->banner();
        $other = $this->banner(['module_id' => $otherModule]);

        $ids = app(BannerSetupService::class)->listForAdmin()->pluck('id')->all();

        $this->assertContains($mine->id, $ids);
        $this->assertNotContains($other->id, $ids);
    }

    public function test_setting_a_banner_status_and_featured_flag(): void
    {
        $banner = $this->banner(['status' => 1, 'featured' => 0]);
        $service = app(BannerSetupService::class);

        $service->setStatus($banner->id, 0);
        $this->assertEquals(0, $banner->fresh()->status);

        $service->setFeatured($banner->id, 1);
        $this->assertEquals(1, $banner->fresh()->featured);
    }

    /**
     * Pins a KNOWN DEFECT, deliberately.
     *
     * `banners` has no `deleted_at`, so the old `onlyTrashed` flag hit a guard that returns
     * early for a model without SoftDeletes and filtered nothing. The trashed page has always
     * listed live banners — beside a permanent-delete button. Preserved rather than quietly
     * changed: the real fix is soft deletes on the table or dropping the screen, and both are
     * product decisions.
     */
    public function test_the_banner_trashed_page_still_lists_live_banners(): void
    {
        $live = $this->banner();

        $trashed = app(BannerSetupService::class)->trashed(limit: 1000);

        $this->assertContains(
            $live->id,
            $trashed->pluck('id')->all(),
            'behaviour frozen: banners do not soft-delete, so "trashed" shows everything'
        );

        $this->assertSame(Banner::count(), $trashed->total(),
            'trashed() applies no filter at all, which is the defect being pinned');
    }

    // ---------- coupons ----------

    public function test_a_coupon_for_all_zones_is_offered_without_a_zone_match(): void
    {
        $coupon = $this->coupon();

        $ids = app(CouponSetupService::class)->getList([
            'is_active' => 1, 'date' => now()->toDateString(), 'zone_id' => [999999],
        ], ['per_page' => 500])->pluck('id')->all();

        $this->assertContains($coupon->id, $ids);
    }

    public function test_an_expired_or_future_coupon_is_not_offered(): void
    {
        $expired = $this->coupon(['start_date' => now()->subDays(9), 'expire_date' => now()->subDays(2)]);
        $future = $this->coupon(['start_date' => now()->addDays(2), 'expire_date' => now()->addDays(9)]);
        $live = $this->coupon();

        $ids = app(CouponSetupService::class)->getList([
            'is_active' => 1, 'date' => now()->toDateString(), 'zone_id' => [1],
        ], ['per_page' => 500])->pluck('id')->all();

        $this->assertContains($live->id, $ids);
        $this->assertNotContains($expired->id, $ids);
        $this->assertNotContains($future->id, $ids);
    }

    /** A pro-customer coupon is hidden from anyone not entitled to it. */
    public function test_pro_customer_coupons_are_hidden_unless_eligible(): void
    {
        $pro = $this->coupon(['coupon_type' => 'pro_customer']);
        $service = app(CouponSetupService::class);
        $criteria = ['is_active' => 1, 'date' => now()->toDateString(), 'zone_id' => [1]];

        $this->assertNotContains($pro->id, $service->getList($criteria, ['per_page' => 500])->pluck('id')->all());

        $this->assertContains(
            $pro->id,
            $service->getList($criteria + ['pro_coupon_eligible' => true], ['per_page' => 500])->pluck('id')->all()
        );
    }

    /** The minimum fare is a gate: a cheap trip does not qualify. */
    public function test_a_coupon_below_its_minimum_fare_does_not_apply(): void
    {
        $coupon = $this->coupon(['min_purchase' => 100]);
        $service = app(CouponSetupService::class);

        $base = [
            'id' => $coupon->id, 'user_id' => 1, 'zone_id' => 1,
            'is_active' => 1, 'date' => now()->toDateString(),
        ];

        $this->assertNull($service->applicableTo(null, $base + ['fare' => 50]));
        $this->assertNotNull($service->applicableTo(null, $base + ['fare' => 150]));
    }

    /** A coupon tied to one vehicle category reaches that category and no other. */
    public function test_a_coupon_tied_to_a_category_only_reaches_it(): void
    {
        // `RiderVehicleCategory` is a `DMVehicle` scoped to `is_ride = 1`, so a delivery-only
        // row is invisible to the relation and would make this pass for the wrong reason.
        $categories = RiderVehicleCategory::query()->orderBy('id')->limit(2)->pluck('id');

        if ($categories->count() < 2) {
            $this->markTestSkipped('need two ride vehicle categories');
        }

        $coupon = $this->coupon();
        $coupon->vehicleCategories()->attach($categories->first());

        $service = app(CouponSetupService::class);
        $base = [
            'id' => $coupon->id, 'user_id' => 1, 'zone_id' => 1, 'fare' => 500,
            'is_active' => 1, 'date' => now()->toDateString(),
        ];

        $this->assertNotNull($service->applicableTo($categories->first(), $base));
        $this->assertNull($service->applicableTo($categories->last(), $base));
    }

    public function test_releasing_a_coupon_gives_back_one_use_and_floors_at_zero(): void
    {
        $coupon = $this->coupon(['total_uses' => 2]);
        $service = app(CouponSetupService::class);

        $service->releaseUsage($coupon->code, 20);
        $this->assertEquals(1, $coupon->fresh()->total_uses);

        $service->releaseUsage($coupon->code, 999);
        $this->assertEquals(0, $coupon->fresh()->total_uses, 'a release can never go negative');
    }

    public function test_releasing_a_deleted_coupon_is_a_no_op(): void
    {
        app(CouponSetupService::class)->releaseUsage('NO-SUCH-CODE', 10);
        $this->assertTrue(true, 'a missing coupon must not fatal');
    }

    public function test_expiring_finished_coupons_switches_them_off(): void
    {
        $past = $this->coupon(['expire_date' => now()->subDay(), 'status' => 1]);
        $live = $this->coupon(['expire_date' => now()->addDay(), 'status' => 1]);

        app(CouponSetupService::class)->expireFinished();

        $this->assertEquals(0, $past->fresh()->status);
        $this->assertEquals(1, $live->fresh()->status);
    }

    // ---------- discounts ----------

    public function test_a_discount_for_all_customers_reaches_anyone(): void
    {
        $discount = RideDiscount::create([
            'title' => 'probe', 'short_description' => 'd', 'terms_conditions' => 't',
            'min_purchase' => 0, 'max_discount' => 0, 'discount' => 5,
            'discount_type' => 'amount', 'limit' => 1,
            'start_date' => now()->subDay(), 'expire_date' => now()->addDay(), 'status' => 1,
            'module_id' => $this->moduleId, 'image' => 'x.png',
        ]);

        $ids = app(DiscountSetupService::class)->getList([
            'user_id' => 424242, 'is_active' => 1, 'date' => now()->toDateString(), 'zone_id' => [1],
        ], ['per_page' => 500])->pluck('id')->all();

        $this->assertContains($discount->id, $ids);
    }

    /**
     * A coupon aimed at named customers must not be offered to anyone else.
     *
     * The apply path has always checked this. The browse list did not, so a customer was shown
     * an offer that would be refused the moment they used it.
     */
    public function test_a_coupon_aimed_at_one_customer_is_not_browsable_by_another(): void
    {
        $users = DB::table('users')->limit(2)->pluck('id');

        if ($users->count() < 2) {
            $this->markTestSkipped('need two customers');
        }

        $aimed = $this->coupon();
        $aimed->customers()->attach($users->first());

        $criteria = ['is_active' => 1, 'date' => now()->toDateString(), 'zone_id' => [1]];
        $service = app(CouponSetupService::class);

        $this->assertContains(
            $aimed->id,
            $service->getList($criteria + ['user_id' => $users->first()], ['per_page' => 500])->pluck('id')->all(),
            'the customer it is for still sees it'
        );
        $this->assertNotContains(
            $aimed->id,
            $service->getList($criteria + ['user_id' => $users->last()], ['per_page' => 500])->pluck('id')->all(),
            'nobody else does'
        );
    }

    /**
     * The four targeting dimensions share one pivot, so a sync of one must not touch another.
     *
     * `withPivotValue` is what keeps them apart: it constrains the relation as well as stamping
     * the value on attach. Without it, editing a coupon's zones would silently clear its
     * customers and vehicle categories.
     */
    public function test_syncing_one_targeting_dimension_leaves_the_others_alone(): void
    {
        $zones = DB::table('zones')->limit(2)->pluck('id');
        $user = DB::table('users')->value('id');
        $category = RiderVehicleCategory::query()->value('id');

        if ($zones->count() < 2 || ! $user || ! $category) {
            $this->markTestSkipped('need two zones, a customer and a vehicle category');
        }

        $coupon = $this->coupon();
        $coupon->zones()->attach($zones->first());
        $coupon->customers()->attach($user);
        $coupon->vehicleCategories()->attach($category);

        $coupon->zones()->sync([$zones->last()]);

        $this->assertEquals([$zones->last()], $coupon->zones()->pluck('zones.id')->all());
        $this->assertEquals([$user], $coupon->customers()->pluck('users.id')->all());
        $this->assertEquals([$category], $coupon->vehicleCategories()->pluck('d_m_vehicles.id')->all());
    }

    /** A discount deleted while a trip was in flight must not fatal the fare calculation. */
    public function test_counting_a_use_against_a_missing_discount_is_a_no_op(): void
    {
        $trait = new class
        {
            use \Modules\RideShare\Traits\DiscountCalculationTrait;
        };

        $trait->updateDiscountCount(99999999, 50);

        $this->assertTrue(true, 'a missing discount must not fatal');
    }

    /**
     * A ride coupon's translations key on the core class, not the module subclass.
     *
     * `RideCoupon` extends `App\Models\Coupon`, so a morph type taken from the subclass would
     * split a coupon's translations in two: those written here under one
     * `translationable_type`, those written from core's own coupon screen — which can edit a
     * ride coupon, exactly as it can a Rental one — under another.
     */
    public function test_a_ride_coupon_reads_translations_written_under_the_core_class(): void
    {
        $coupon = $this->coupon();

        $this->assertSame(\App\Models\Coupon::class, $coupon->getMorphClass());

        DB::table('translations')->insert([
            'translationable_type' => \App\Models\Coupon::class,
            'translationable_id' => $coupon->id,
            'locale' => app()->getLocale(),
            'key' => 'title',
            'value' => 'translated by core',
        ]);

        $this->assertSame('translated by core', RideCoupon::find($coupon->id)->title);
    }
}
