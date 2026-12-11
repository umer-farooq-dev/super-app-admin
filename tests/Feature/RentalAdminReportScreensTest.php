<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * The rental admin report screens and their exports.
 *
 * Six report/export pairs that had no test. Each is asserted to render and, where it filters, to
 * render differently once filtered -- enough to catch a query that stops composing.
 */
class RentalAdminReportScreensTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private Admin $admin;
    private int $tripId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();
        $this->admin = Admin::forceCreate([
            'f_name' => 'R', 'l_name' => 'Rep', 'email' => 'rep-'.Str::random(6).'@example.com',
            'password' => bcrypt('secret'), 'role_id' => 1, 'is_logged_in' => 1, 'login_remember_token' => Str::random(20),
        ]);

        $this->tripId = DB::table('trips')->insertGetId([
            'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
            'user_id' => 9100008, 'is_guest' => 1, 'trip_amount' => 250, 'tax_amount' => 10,
            'trip_status' => 'completed', 'payment_status' => 'paid', 'payment_method' => 'cash_payment',
            'trip_type' => 'hourly', 'driven_by' => 'driver', 'quantity' => 1, 'scheduled' => 0,
            'schedule_at' => now(), 'completed' => now(), 'created_at' => now(), 'updated_at' => now(),
            'user_info' => json_encode(['contact_person_name' => 'Guest', 'contact_person_number' => '1', 'contact_person_email' => 'g@x.y']),
        ]);
        DB::table('trip_transactions')->insert([
            'trip_id' => $this->tripId, 'vendor_id' => DB::table('stores')->where('id', $this->storeId)->value('vendor_id'),
            'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
            'received_by' => 'admin', 'status' => 'disburse',
            'trip_amount' => 250, 'store_amount' => 200, 'admin_commission' => 50, 'admin_net_income' => 50,
            'tax' => 10, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        parent::tearDown();
    }

    /** @return array<string, string> */
    private static function screens(): array
    {
        return [
            'transaction-report' => 'transaction',
            'trip-report' => 'trip',
            'vehicle-report' => 'vehicle',
            'provider-wise-report' => 'prov_summary',
            'provider-wise-sales-report' => 'prov_sales',
            'provider-wise-trip-report' => 'prov_trip',
        ];
    }

    public function test_every_report_screen_renders(): void
    {
        foreach (self::screens() as $path => $label) {
            $result = $this->snap('/admin/transactions/rental/report/'.$path);

            $this->assertSame(200, $result['http'], $label.' did not render');
            $this->assertGreaterThan(1000, $result['len'], $label.' rendered an empty page');
        }
    }

    public function test_filtering_a_report_changes_what_it_renders(): void
    {
        $filter = '?zone_id='.$this->zoneId.'&provider_id='.$this->storeId;

        foreach (self::screens() as $path => $label) {
            $plain = $this->snap('/admin/transactions/rental/report/'.$path);
            $filtered = $this->snap('/admin/transactions/rental/report/'.$path.$filter);

            $this->assertSame(200, $filtered['http'], $label.' failed when filtered');
            $this->assertNotSame($plain['len'], $filtered['len'], $label.' ignored its filter');
        }
    }

    public function test_every_export_produces_a_download(): void
    {
        $exports = [
            'transaction-report-export',
            'trip-report-export',
            'vehicle-report-export',
            'provider-summary-report-export',
            'provider-wise-sales-report-export',
            'provider-wise-trip-report-export',
        ];

        foreach ($exports as $path) {
            $result = $this->snap('/admin/transactions/rental/report/'.$path.'?zone_id='.$this->zoneId.'&provider_id='.$this->storeId);

            $this->assertSame(200, $result['http'], $path.' did not produce a download');
        }
    }

    public function test_a_transaction_statement_is_produced(): void
    {
        $txId = DB::table('trip_transactions')->where('trip_id', $this->tripId)->value('id');

        $this->assertSame(200, $this->snap('/admin/transactions/rental/report/generate-statement/'.$txId)['http']);
    }

    /**
     * Defect D-90, pinned as it behaves today: the provider-wise sales report crashes under **any**
     * filter. Its totals query left-joins `trip_transactions`, which also has a `provider_id`, so
     * the unqualified `provider_id` in the zone and provider filters is ambiguous in SQL. Only the
     * unfiltered view works. Qualifying both as `trips.provider_id` is the fix.
     */
    /**
     * D-90: the sales report 500'd under any zone or provider filter. Its totals query joins
     * trip_transactions, which has a provider_id of its own, so the unqualified provider_id in
     * the filters was ambiguous and MySQL refused the whole query.
     *
     * The screen is now in screens() and in the export list with the others, so this case covers
     * what those two cannot: that the join behind the totals did not start double-counting. One
     * completed trip with one transaction must report one trip, not two.
     */
    public function test_the_provider_sales_report_filters_without_double_counting(): void
    {
        $base = '/admin/transactions/rental/report/provider-wise-sales-report';

        foreach (['?zone_id='.$this->zoneId, '?provider_id='.$this->storeId] as $filter) {
            $this->assertSame(200, $this->snap($base.$filter)['http'], 'D-90 is back: '.$filter);
        }

        $store = \App\Models\Store::withoutGlobalScopes()->findOrFail($this->storeId);
        $totals = app(\Modules\Rental\Services\Report\AdminReportQueryService::class)
            ->salesTripTotals(null, $store, null, null);

        $this->assertSame(1, (int) $totals->trips_count, 'the trip_transactions join fanned out');
        $this->assertSame(250.0, (float) $totals->trip_amount);
        $this->assertSame(50.0, (float) $totals->admin_commission);
        $this->assertSame(200.0, (float) $totals->store_amount);
    }

    /**
     * HTTP status plus a shape fingerprint of the body: digits and dates are masked so a report's
     * own figures do not move the comparison, but its structure does.
     */
    private function snap(string $url): array
    {
        $response = $this->asAdmin()->get($url);
        $status = $response->getStatusCode();

        // Always buffer: a PDF or a streamed download writes straight to stdout otherwise, and
        // its bytes then break whatever is reading this probe's output.
        ob_start();
        try {
            $body = $response->getContent() ?: '';
            if ($body === '' && method_exists($response->baseResponse, 'sendContent')) {
                $response->baseResponse->sendContent();
            }
        } catch (\Throwable $e) {
            $body = '';
        }
        $buffered = (string) ob_get_clean();
        if ($body === '') {
            $body = $buffered;
        }

        $isBinary = str_starts_with($body, '%PDF') || str_contains(substr($body, 0, 8), "\x00");
        // Digits, whitespace, and any long alphanumeric run -- the last one is the CSRF token,
        // which is regenerated per request and is the only thing that moved between two baselines.
        $masked = $isBinary ? 'binary' : preg_replace(
            ['/[A-Za-z0-9]{20,}/', '/\d/', '/\s+/'],
            ['<token>', '#', ' '],
            $body
        );

        // A 500 renders the exception page, which carries its own timings and memory figures, so
        // only its status is comparable. For a page that rendered, the masked length is the
        // fingerprint: a structural change moves it, the report's own numbers do not.
        if ($status !== 200) {
            return ['http' => $status];
        }

        return ['http' => $status, 'len' => strlen($masked)];
    }

    private function asAdmin(): self
    {
        return $this->actingAs($this->admin, 'admin')->withSession([
            'current_module' => $this->moduleId,
            'login_remember_token' => $this->admin->login_remember_token,
        ]);
    }
}
