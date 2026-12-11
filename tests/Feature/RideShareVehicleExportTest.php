<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Pins the two vehicle exports whose view path this cleanup changed.
 *
 * RideShareAdminPageSweepTest deliberately excludes `export` routes -- an unfiltered export
 * against the seeded dataset is a download, not a test -- so these two, which the dead-code
 * work actually edited, would otherwise be the only changed admin routes nothing exercises.
 * Both are narrow: each filters to pending vehicle requests or to drafts.
 *
 * They used to name `vehiclemanagement::admin.vehicle.print`, a namespace this install does not
 * register. They now pass an empty path, because their rows are already mapped to spreadsheet
 * headers ('Id', 'Driver Name', ...) and no blade can lay those out.
 *
 * The `file=pdf` expectation is the interesting one and it is NOT a typo: exportData falls back
 * to csv when it has no usable print view, so asking for a pdf has always produced a csv here.
 * That predates this change -- the `view()->exists()` guard already forced it -- and is pinned
 * rather than fixed, so that whoever gives these exports a real print view sees this fail.
 *
 * What this test does and does not catch, established by mutation rather than assumed:
 *
 *   - restoring the dead `vehiclemanagement::` path alone  -> still PASSES.
 *     `view()->exists()` answers false and the export quietly degrades to csv, which is the
 *     whole reason nobody noticed the wrong namespace for as long as it was there.
 *   - that path AND removing the guard                      -> FAILS, 500 "No hint path
 *     defined for [vehiclemanagement]".
 *
 * So the guard is load-bearing for availability and actively hides view-name mistakes. This
 * test pins the observable contract -- 200, an attachment, and the right extension -- and the
 * namespace correctness is held by the empty path in the controller, not by this assertion.
 */
class RideShareVehicleExportTest extends TestCase
{
    /** uri => query string => expected download extension. */
    private const CASES = [
        'admin/users/rider/vehicle/request/export' => [
            '' => 'csv',
            '?file=pdf' => 'csv',
            '?file=excel' => 'xlsx',
            '?file=csv' => 'csv',
        ],
        'admin/users/rider/vehicle/update/export' => [
            '' => 'csv',
            '?file=pdf' => 'csv',
            '?file=excel' => 'xlsx',
        ],
    ];

    public function test_the_vehicle_exports_still_stream_a_file(): void
    {
        $admin = Admin::find(1);
        $this->assertNotNull($admin, 'admin id 1 must exist');

        $moduleId = DB::table('modules')->where('module_type', 'ride-share')->orderBy('id')->value('id');

        if ($moduleId === null) {
            $this->markTestSkipped('no ride-share module row');
        }

        $session = [
            'current_module' => $moduleId,
            'login_remember_token' => $admin->login_remember_token,
        ];

        $failures = [];

        foreach (self::CASES as $uri => $formats) {
            foreach ($formats as $query => $expected) {
                $response = $this->actingAs($admin, 'admin')->withSession($session)->get('/'.$uri.$query);
                $label = $uri.($query ?: ' (no file param)');

                if ($response->getStatusCode() !== 200) {
                    $failures[] = $label.'  ==>  '.$response->getStatusCode()
                        .($response->exception ? '  '.explode("\n", $response->exception->getMessage())[0] : '');

                    continue;
                }

                $disposition = (string) $response->headers->get('content-disposition');

                if (! str_contains($disposition, 'attachment')) {
                    $failures[] = $label.'  ==>  not a download: '.($disposition ?: '(no content-disposition)');

                    continue;
                }

                if (! str_ends_with($disposition, '.'.$expected)) {
                    $failures[] = $label.'  ==>  expected .'.$expected.', got '.$disposition;
                }
            }
        }

        $this->assertSame([], $failures,
            "Both vehicle exports must stream a file. A `No hint path defined for [x]` here means\n"
            ."an export is naming a view namespace this install does not register:\n"
            .implode("\n", $failures));
    }
}
