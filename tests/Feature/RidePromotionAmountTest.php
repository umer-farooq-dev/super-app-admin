<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\RideShare\Entities\RideCoupon;
use Modules\RideShare\Entities\RideDiscount;
use Modules\RideShare\Traits\CouponCalculationTrait;
use Modules\RideShare\Traits\DiscountCalculationTrait;
use Tests\TestCase;

/**
 * Pins what a coupon and a discount are actually *worth*.
 *
 * The existing promotion test covers eligibility — who is offered a coupon and when. Nothing
 * covered the arithmetic, and Phase 4 renames every column it reads: `coupon` → `amount`,
 * `max_coupon_amount` → `max_amount`, `limit` → `limit_per_user`, and the discount side's
 * `discount_amount` / `max_discount_amount` / `discount_amount_type` onto the same three. A
 * rename that lands on the wrong column changes what customers are charged and shows up nowhere
 * until someone audits revenue.
 *
 * Both traits carry the same algorithm under different column names, which is why they merge —
 * and why both sides are pinned here with the same numbers.
 */
class RidePromotionAmountTest extends TestCase
{
    use DatabaseTransactions;

    private object $coupons;

    private object $discounts;

    protected function setUp(): void
    {
        parent::setUp();

        $this->coupons = new class {
            use CouponCalculationTrait;

            public function amount($coupon, $fare)
            {
                return $this->getCouponAmount($coupon, $fare);
            }
        };

        $this->discounts = new class {
            use DiscountCalculationTrait;

            public function amount($discount, $fare)
            {
                return $this->getDiscountAmount($discount, $fare);
            }
        };
    }

    private function coupon(array $attributes): RideCoupon
    {
        return new RideCoupon($attributes);
    }

    private function discount(array $attributes): RideDiscount
    {
        return new RideDiscount($attributes);
    }

    public function test_a_percentage_takes_its_share_of_the_fare(): void
    {
        $this->assertEquals(100, $this->coupons->amount(
            $this->coupon(['discount' => 20, 'discount_type' => 'percentage', 'max_discount' => 1000]), 500
        ));

        $this->assertEquals(100, $this->discounts->amount(
            $this->discount(['discount' => 20, 'discount_type' => 'percentage', 'max_discount' => 1000]), 500
        ));
    }

    public function test_a_percentage_is_capped_at_the_maximum(): void
    {
        $this->assertEquals(50, $this->coupons->amount(
            $this->coupon(['discount' => 20, 'discount_type' => 'percentage', 'max_discount' => 50]), 500
        ));

        $this->assertEquals(50, $this->discounts->amount(
            $this->discount(['discount' => 20, 'discount_type' => 'percentage', 'max_discount' => 50]), 500
        ));
    }

    public function test_a_percentage_rounds_to_two_places(): void
    {
        // 7.5% of 333 = 24.975
        $this->assertEquals(24.98, $this->coupons->amount(
            $this->coupon(['discount' => 7.5, 'discount_type' => 'percentage', 'max_discount' => 1000]), 333
        ));
    }

    public function test_a_fixed_amount_is_given_in_full_when_the_fare_covers_it(): void
    {
        $this->assertEquals(30, $this->coupons->amount(
            $this->coupon(['discount' => 30, 'discount_type' => 'amount', 'max_discount' => 0]), 500
        ));

        $this->assertEquals(30, $this->discounts->amount(
            $this->discount(['discount' => 30, 'discount_type' => 'amount', 'max_discount' => 0]), 500
        ));
    }

    /** A coupon can never be worth more than the ride: it is clamped to the fare. */
    public function test_a_fixed_amount_larger_than_the_fare_is_clamped_to_it(): void
    {
        $this->assertEquals(40, $this->coupons->amount(
            $this->coupon(['discount' => 100, 'discount_type' => 'amount', 'max_discount' => 0]), 40
        ));

        $this->assertEquals(40, $this->discounts->amount(
            $this->discount(['discount' => 100, 'discount_type' => 'amount', 'max_discount' => 0]), 40
        ));
    }

    public function test_a_fixed_amount_keeps_its_decimals(): void
    {
        $this->assertEquals(10.75, $this->coupons->amount(
            $this->coupon(['discount' => 10.75, 'discount_type' => 'amount', 'max_discount' => 0]), 500
        ));

        $this->assertEquals(9.5, $this->coupons->amount(
            $this->coupon(['discount' => 10.75, 'discount_type' => 'amount', 'max_discount' => 0]), 9.5
        ));
    }

    /** The cap only applies to percentages — a fixed amount ignores it entirely. */
    public function test_the_maximum_does_not_bind_a_fixed_amount(): void
    {
        $this->assertEquals(80, $this->coupons->amount(
            $this->coupon(['discount' => 80, 'discount_type' => 'amount', 'max_discount' => 5]), 500
        ));
    }

    public function test_a_zero_fare_yields_nothing(): void
    {
        $this->assertEquals(0, $this->coupons->amount(
            $this->coupon(['discount' => 20, 'discount_type' => 'percentage', 'max_discount' => 1000]), 0
        ));

        $this->assertEquals(0, $this->coupons->amount(
            $this->coupon(['discount' => 30, 'discount_type' => 'amount', 'max_discount' => 0]), 0
        ));
    }
}
