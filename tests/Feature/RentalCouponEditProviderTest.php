<?php

namespace Tests\Feature;

use App\Models\Coupon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * QA Admin Issues row 42: on Edit coupon, switching to Provider wise without picking a provider
 * saved the coupon with no real provider (the form submitted its "Select provider" placeholder).
 */
class RentalCouponEditProviderTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private Coupon $coupon;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();

        $this->coupon = Coupon::forceCreate([
            'title' => 'T', 'code' => 'PRV'.random_int(1000, 9999), 'limit' => 5, 'coupon_type' => 'zone_wise',
            'start_date' => now()->toDateString(), 'expire_date' => now()->addDays(5)->toDateString(),
            'min_purchase' => 0, 'max_discount' => 0, 'discount' => 5, 'discount_type' => 'amount', 'status' => 1,
            'created_by' => 'admin', 'data' => json_encode([(string) $this->zoneId]), 'customer_id' => json_encode(['all']),
            'module_id' => $this->moduleId,
        ]);
    }

    private function payload(array $override = []): array
    {
        return $override + [
            'code' => $this->coupon->code, 'title' => ['T'], 'lang' => ['default'], 'coupon_type' => 'store_wise',
            'start_date' => now()->toDateString(), 'expire_date' => now()->addDays(5)->toDateString(),
            'discount_type' => 'amount', 'discount' => 5, 'limit' => 5, 'min_purchase' => 0, 'max_discount' => 0,
        ];
    }

    private function update(array $override = [])
    {
        return $this->actingAsRentalAdmin()->post(route('admin.rental.coupon.update', $this->coupon->id), $this->payload($override));
    }

    public function test_the_edit_form_placeholder_is_not_submittable(): void
    {
        $html = $this->actingAsRentalAdmin()->get(route('admin.rental.coupon.edit', $this->coupon->id))->getContent();

        $this->assertMatchesRegularExpression('/<option disabled selected>\s*Select provider\s*<\/option>/', $html);
    }

    public function test_provider_wise_without_a_provider_is_refused_on_edit(): void
    {
        $this->update()->assertSessionHasErrors('store_ids');

        $this->assertSame('zone_wise', DB::table('coupons')->where('id', $this->coupon->id)->value('coupon_type'));
    }

    public function test_the_placeholder_text_or_an_unknown_provider_is_refused(): void
    {
        foreach (['Select provider', '99999999'] as $bad) {
            $this->update(['store_ids' => [$bad]])->assertSessionHasErrors('store_ids.0');
        }

        $this->assertSame('zone_wise', DB::table('coupons')->where('id', $this->coupon->id)->value('coupon_type'));
    }

    public function test_a_real_provider_saves_and_other_types_ignore_the_provider_field(): void
    {
        $this->update(['store_ids' => [$this->storeId]])->assertSessionHasNoErrors();
        $this->assertSame('store_wise', DB::table('coupons')->where('id', $this->coupon->id)->value('coupon_type'));
        $this->assertSame($this->storeId, (int) DB::table('coupons')->where('id', $this->coupon->id)->value('store_id'));

        $this->update(['coupon_type' => 'zone_wise', 'zone_ids' => [(string) $this->zoneId], 'store_ids' => ['Select provider']])->assertSessionHasNoErrors();
        $this->assertSame('zone_wise', DB::table('coupons')->where('id', $this->coupon->id)->value('coupon_type'));
    }
}
