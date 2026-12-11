<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\RideShare\Entities\RideRequest;
use Modules\RideShare\Entities\RideTransaction;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

/** Phase 9, C4/H1/H2 — the money that moves and the money that is reported must be the same money. */
class RideLedgerAndPaymentTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    private function ledger(): object
    {
        return new class { use \Modules\RideShare\Traits\TransactionTrait; };
    }

    private function headers(): array
    {
        return [
            'zoneId' => (string) DB::table('zones')->value('id'),
            'moduleId' => (string) DB::table('modules')->where('module_type', 'ride-share')->value('id'),
        ];
    }

    public function test_the_ledger_reports_what_the_wallet_actually_moves(): void
    {
        foreach ([
            ['coupon_amount' => 5, 'discount_amount' => 0],
            ['coupon_amount' => 0, 'discount_amount' => 5],
            ['coupon_amount' => 10, 'discount_amount' => 30],
            ['coupon_amount' => 20, 'discount_amount' => 0, 'tips' => 15],
        ] as $shape) {
            $this->ride($shape);
        }

        $discounted = RideRequest::whereNotNull('admin_commission')
            ->whereNotNull('driver_id')
            ->where(fn ($q) => $q->where('coupon_amount', '>', 0)->orWhere('discount_amount', '>', 0))
            ->limit(6)->get();

        $this->assertNotEmpty($discounted, 'no discounted trip to check against');

        foreach ($discounted as $trip) {
            RideTransaction::where('ride_request_id', $trip->id)->delete();
            $row = $this->ledger()->updateRideTransaction($trip);

            $this->assertNotNull($row, "trip {$trip->id}: the ledger writer swallows its own failures into info()");

            $expense = $trip->coupon_amount + $trip->discount_amount;

            // What walletTransaction and cashTransaction between them credit the driver.
            $moved = $trip->paid_fare - $trip->admin_commission + $expense;

            $this->assertEqualsWithDelta($moved, $row->driver_earning, 0.01,
                "trip {$trip->id}: driver_earning overstated the real credit by exactly "
                .'coupon + discount, because it subtracted admin_earning where it meant admin_commission');
        }
    }

    public function test_an_insufficient_balance_leaves_the_trip_unpaid(): void
    {
        $trip = $this->ride();
        $customer = User::findOrFail($trip->customer_id);

        $customer->forceFill(['wallet_balance' => 1])->save();
        $trip->forceFill(['current_status' => COMPLETED, 'payment_status' => 'unpaid', 'paid_fare' => 500])->save();

        $this->actingAs($customer, 'api')
            ->getJson('/api/v1/rideshare/customer/ride/payment?ride_request_id='.$trip->id.'&payment_method=wallet', $this->headers())
            ->assertStatus(403);

        $this->assertSame('unpaid', $trip->refresh()->payment_status,
            'the trip was marked paid before the balance was checked, and the early return left the '
            .'transaction open with no rollBack()');
    }

    public function test_a_tip_is_charged_to_the_customer_and_not_lost(): void
    {
        $trip = $this->ride();
        $customer = User::findOrFail($trip->customer_id);

        $customer->forceFill(['wallet_balance' => 10000])->save();
        $trip->forceFill(['current_status' => COMPLETED, 'payment_status' => 'unpaid', 'paid_fare' => 200, 'tips' => 0])->save();

        $before = (float) $customer->refresh()->wallet_balance;

        $this->actingAs($customer, 'api')
            ->getJson('/api/v1/rideshare/customer/ride/payment?ride_request_id='.$trip->id.'&payment_method=wallet&tips=50', $this->headers())
            ->assertOk();

        $trip->refresh();

        $this->assertSame(250.0, (float) $trip->paid_fare, 'the tip joins the fare on the row');
        $this->assertEqualsWithDelta($before - 250.0, (float) $customer->refresh()->wallet_balance, 0.01,
            'the debit read a stale in-memory trip, so the customer was charged the pre-tip fare '
            .'and the tip reached nobody');
    }

    public function test_a_negative_tip_cannot_be_used_as_a_discount(): void
    {
        $trip = $this->ride();
        $customer = User::findOrFail($trip->customer_id);

        $customer->forceFill(['wallet_balance' => 10000])->save();
        $trip->forceFill(['current_status' => COMPLETED, 'payment_status' => 'unpaid', 'paid_fare' => 200, 'tips' => 0])->save();

        $this->actingAs($customer, 'api')
            ->getJson('/api/v1/rideshare/customer/ride/payment?ride_request_id='.$trip->id.'&payment_method=wallet&tips=-500', $this->headers())
            ->assertOk();

        $this->assertSame(200.0, (float) $trip->refresh()->paid_fare);
    }
}
