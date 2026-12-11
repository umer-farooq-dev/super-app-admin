<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Rental\Entities\Trips;
use Modules\Rental\Services\Trip\TripService;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * Admin dashboard against the Figma (node 28932:11740): every trip statistic split into driver
 * driven / self driven, the Trip type card filtered by rent type, and gross earnings drawn as
 * driver driven + self driven lines beside commission and subscription.
 */
class RentalAdminDashboardTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();

        $this->admin = Admin::forceCreate([
            'f_name' => 'Dash', 'l_name' => 'Admin', 'email' => 'rental-dash-'.Str::random(6).'@example.com',
            'password' => bcrypt('secret'), 'role_id' => 1, 'is_logged_in' => 1, 'login_remember_token' => Str::random(20),
        ]);
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        parent::tearDown();
    }

    private function asAdmin(): self
    {
        return $this->actingAs($this->admin, 'admin')->withSession([
            'current_module' => $this->moduleId,
            'login_remember_token' => $this->admin->login_remember_token,
        ]);
    }

    private function trip(string $drivenBy, string $status, string $type, float $amount = 100): Trips
    {
        $id = DB::table('trips')->insertGetId([
            'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
            'user_id' => 9100007, 'is_guest' => 1, 'trip_amount' => $amount, 'tax_amount' => 0,
            'trip_status' => $status, 'payment_status' => 'paid', 'payment_method' => 'cash_payment',
            'trip_type' => $type, 'driven_by' => $drivenBy, 'quantity' => 1,
            'schedule_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Trips::findOrFail($id);
    }

    private function ajax(string $route, array $query)
    {
        return $this->asAdmin()->get(route($route, $query + ['zone_id' => $this->zoneId]), ['X-Requested-With' => 'XMLHttpRequest']);
    }

    /** The split counts on the trip statistics card, in page order. */
    private function splitValues(): array
    {
        $html = $this->ajax('admin.rental.dashboard', [])->assertOk()->json('delivery_statistics');
        $this->assertStringContainsString('Driver driven', $html);
        $this->assertStringContainsString('Self driven', $html);
        preg_match_all('/mdb-status__split-value">(\d+)</', $html, $values);

        return array_map('intval', $values[1]);
    }

    /**
     * The dev database these tests run against may already hold trips in the fixture zone
     * (`rental:demo-trips`), so each test measures what its own trips add, not the totals.
     */
    private function added(array $after, array $before): array
    {
        return array_map(fn ($a, $b) => $a - $b, $after, $before);
    }

    public function test_trip_statistics_split_by_rent_type(): void
    {
        $before = $this->splitValues();

        $this->trip('driver', 'pending', 'hourly');
        $this->trip('driver', 'pending', 'one_way');
        $this->trip('self', 'pending', 'day_wise');
        $this->trip('self', 'completed', 'monthly');

        // Total 4 = driver 2 + self 2; pending 3 = driver 2 + self 1; then confirmed, ongoing,
        // completed (self 1), canceled, payment failed.
        $this->assertSame([2, 2, 2, 1, 0, 0, 0, 0, 0, 1, 0, 0, 0, 0], $this->added($this->splitValues(), $before));
    }

    public function test_trip_type_card_filters_by_rent_type(): void
    {
        $card = fn (string $drivenBy) => $this->ajax('admin.rental.dashboard-stats.trip_by_trip_type', ['trip_driven_by' => $drivenBy])->assertOk();
        $allBefore = $card('all')->json('totalCount');
        $selfBefore = $card('self')->json();

        $this->trip('driver', 'completed', 'hourly');
        $this->trip('driver', 'completed', 'round_way');
        $this->trip('self', 'completed', 'monthly');

        $this->assertSame($allBefore + 3, $card('all')->json('totalCount'));

        $self = $card('self');
        $this->assertSame($selfBefore['totalCount'] + 1, $self->json('totalCount'));
        $expected = (array) $selfBefore['typeCounts'];
        $expected['monthly'] = ($expected['monthly'] ?? 0) + 1;
        $this->assertEquals($expected, $self->json('typeCounts'));

        $this->asAdmin()->get(route('admin.rental.dashboard'))->assertOk()
            ->assertSee('name="trip_driven_by"', false)->assertSee(RentalTripTypes::label('round_way'));
    }

    public function test_gross_earnings_split_into_driver_and_self_driven_lines(): void
    {
        DB::table('stores')->where('id', $this->storeId)->update(['comission' => 10, 'store_business_model' => 'commission']);
        $month = now()->month - 1;
        $overview = function () use ($month) {
            $response = $this->ajax('admin.rental.dashboard-stats.commission_overview', ['commission_overview' => 'this_year'])->assertOk();
            $html = $response->json('view');
            preg_match('/data-series="([^"]+)"/', $html, $match);
            $series = collect(json_decode(html_entity_decode($match[1]), true))->keyBy('name');

            return [
                'html' => $html,
                'driver' => (float) $series['Driver driven earnings']['data'][$month],
                'self' => (float) $series['Self driven earnings']['data'][$month],
                'total' => (float) $response->json('total_sell')[$month],
            ];
        };
        $before = $overview();

        foreach ([['driver', 100], ['self', 40]] as [$flow, $amount]) {
            app(TripService::class)->ensureTransaction($this->trip($flow, 'completed', 'hourly', $amount)->fresh(['provider.vendor']));
        }

        $after = $overview();
        $this->assertStringContainsString('Gross earnings', $after['html']);
        $this->assertStringContainsString('Driver driven earnings', $after['html']);
        $this->assertStringContainsString('Self driven earnings', $after['html']);
        $this->assertStringContainsString('Commission earning', $after['html']);

        $this->assertEqualsWithDelta(100.0, $after['driver'] - $before['driver'], 0.001);
        $this->assertEqualsWithDelta(40.0, $after['self'] - $before['self'], 0.001);
        $this->assertEqualsWithDelta(140.0, $after['total'] - $before['total'], 0.001);
    }
}
