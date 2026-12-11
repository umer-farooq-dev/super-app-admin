<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Report\AdminExpenseReportQueryService;
use App\Services\Report\ReportFilterSubjectService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * The six admin expense report screens, their exports, and the search box above them.
 *
 * The queries behind all thirteen moved into `AdminExpenseReportQueryService`, and the rental,
 * rideshare and service chains became one method keyed by source. The risk that creates is
 * cross-wiring: a wrong relation would quietly list rental expenses under rideshare, and every
 * screen would still render. These tests read the rows, not the page, so a swapped source fails.
 */
class AdminExpenseReportScreensTest extends TestCase
{
    use DatabaseTransactions;

    /** source => [its own id column, the columns a row of that source must NOT have set] */
    private const SOURCES = [
        'rental' => ['trip_id', ['ride_id', 'service_booking_id']],
        'rideshare' => ['ride_id', ['trip_id', 'service_booking_id']],
        'service' => ['service_booking_id', ['trip_id', 'ride_id']],
    ];

    private function service(): AdminExpenseReportQueryService
    {
        return app(AdminExpenseReportQueryService::class);
    }

    private function asAdmin()
    {
        $admin = Admin::where('role_id', 1)->first();
        if (! $admin) {
            $this->markTestSkipped('no admin to act as');
        }

        return $this->actingAs($admin, 'admin')
            ->withSession(['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token]);
    }

    public function test_each_booking_source_lists_only_its_own_expenses(): void
    {
        foreach (self::SOURCES as $source => [$own, $others]) {
            $rows = $this->service()->bookingExpenseQuery($source, null, null, 'all', null, null, null, null)->get();

            if ($rows->isEmpty()) {
                continue;
            }

            foreach ($rows as $row) {
                $this->assertNotNull($row->{$own}, "a {$source} expense came back with no {$own}");
                foreach ($others as $foreign) {
                    $this->assertNull($row->{$foreign}, "a {$source} expense came back carrying {$foreign} -- the sources are cross-wired");
                }
            }
        }
    }

    public function test_the_three_booking_sources_return_different_rows(): void
    {
        $ids = [];
        foreach (array_keys(self::SOURCES) as $source) {
            $ids[$source] = $this->service()->bookingExpenseQuery($source, null, null, 'all', null, null, null, null)
                ->pluck('id')->all();
        }

        $this->assertSame([], array_intersect($ids['rental'], $ids['rideshare']));
        $this->assertSame([], array_intersect($ids['rental'], $ids['service']));
        $this->assertSame([], array_intersect($ids['rideshare'], $ids['service']));
    }

    /**
     * D-93: the box loaded only `order`, while the partial it feeds prints the customer's name. With
     * lazy loading disabled every search that matched a row threw, so the box answered only while
     * it found nothing.
     */
    public function test_the_expense_search_box_answers_when_it_finds_rows(): void
    {
        $response = $this->asAdmin()->post('admin/transactions/report/expense-report-search', ['search' => 'discount']);

        $response->assertOk();
        $body = $response->json();
        $this->assertGreaterThan(0, $body['count'], 'nothing matched "discount", so this asserts nothing');
        $this->assertNotSame('', trim($body['view']));
    }

    public function test_the_order_expense_screen_leaves_out_parcel_orders(): void
    {
        $rows = $this->service()->orderExpenseQuery(null, null, null, 'all', 'all', null, null, null, null)
            ->with('order:id,order_type')->get();

        if ($rows->isEmpty()) {
            $this->markTestSkipped('no order expenses to check');
        }

        foreach ($rows as $row) {
            $this->assertNotSame('parcel', $row->order?->order_type);
        }
    }

    public function test_the_other_expense_screen_lists_only_expenses_with_no_subject(): void
    {
        $rows = $this->service()->otherExpenseQuery(null, 'all', null, null, null, null)->get();

        if ($rows->isEmpty()) {
            $this->markTestSkipped('no subjectless expenses to check');
        }

        foreach ($rows as $row) {
            foreach (['order_id', 'trip_id', 'ride_id', 'service_booking_id'] as $column) {
                $this->assertNull($row->{$column});
            }
        }
    }

    public function test_a_type_filter_narrows_every_expense_query(): void
    {
        $queries = [
            'order' => fn ($type) => $this->service()->orderExpenseQuery(null, null, null, 'all', $type, null, null, null, null),
            'rental' => fn ($type) => $this->service()->bookingExpenseQuery('rental', null, null, $type, null, null, null, null),
            'rideshare' => fn ($type) => $this->service()->bookingExpenseQuery('rideshare', null, null, $type, null, null, null, null),
            'service' => fn ($type) => $this->service()->bookingExpenseQuery('service', null, null, $type, null, null, null, null),
            'other' => fn ($type) => $this->service()->otherExpenseQuery(null, $type, null, null, null, null),
        ];

        foreach ($queries as $label => $build) {
            $this->assertSame(0, $build('no_such_expense_type')->count(), "the {$label} query ignored its type filter");
        }
    }

    public function test_a_module_filter_outside_the_parcel_modules_is_dropped(): void
    {
        $subjects = app(ReportFilterSubjectService::class);
        $parcelModuleIds = $subjects->parcelModuleIds();

        if (empty($parcelModuleIds)) {
            $this->markTestSkipped('no parcel module configured');
        }

        $parcel = $parcelModuleIds[0];
        $this->assertSame($parcel, $subjects->parcelModuleId($parcelModuleIds, $parcel), 'a real parcel module must survive');
        $this->assertNull($subjects->parcelModuleId($parcelModuleIds, 99999999), 'a module that is not a parcel module must be dropped');
        // "all" is truthy and casts to 0, so it lands in the same bucket as a bad id and becomes
        // null -- which is what the screen wants, since null means "no module filter".
        $this->assertNull($subjects->parcelModuleId($parcelModuleIds, 'all'));
        $this->assertNull($subjects->parcelModuleId($parcelModuleIds, null), 'an absent filter stays absent');
    }

    public function test_every_expense_screen_and_export_opens(): void
    {
        $screens = [
            'admin/transactions/report/expense-report',
            'admin/transactions/report/parcel-expense-report',
            'admin/transactions/report/rental-expense-report',
            'admin/transactions/report/rideshare-expense-report',
            'admin/transactions/report/service-expense-report',
            'admin/transactions/report/other-expense-report',
        ];

        foreach ($screens as $screen) {
            $this->asAdmin()->get($screen)->assertOk();
            $this->asAdmin()->get($screen.'?type=coupon_discount&filter=this_year')->assertOk();
        }

        foreach (['expense', 'parcel-expense', 'rental-expense', 'rideshare-expense', 'service-expense', 'other-expense'] as $export) {
            $this->asAdmin()->get("admin/transactions/report/{$export}-export?export_type=excel&type=csv")->assertOk();
        }
    }
}
