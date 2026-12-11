<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The admin store bulk sheet.
 *
 * This surface is coherent end to end -- the 32 columns it reads are exactly what
 * `StoreService::getExportData()` writes and exactly those in `stores_bulk_format.xlsx` -- so both
 * the shipped template and an export re-import. The rental copy of the same importer is not
 * (defect D-86), which is why these cases spell out what "works" means here.
 */
class AdminStoreBulkImportTest extends TestCase
{
    use DatabaseTransactions;

    private Admin $admin;
    private string $tag;
    private int $zoneId;
    private int $moduleId;
    private int $existingStoreId;
    private int $existingOwnerId;
    private string $existingEmail;
    private string $existingPhone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tag = Str::lower(Str::random(8));

        $this->admin = Admin::forceCreate([
            'f_name' => 'S', 'l_name' => 'Bulk', 'email' => 'sbulk-'.Str::random(6).'@example.com',
            'password' => bcrypt('secret'), 'role_id' => 1, 'is_logged_in' => 1, 'login_remember_token' => Str::random(20),
        ]);

        $this->zoneId = (int) DB::table('zones')->orderBy('id')->value('id');
        $this->moduleId = (int) DB::table('modules')->where('module_type', 'grocery')->orderBy('id')->value('id')
            ?: (int) DB::table('modules')->orderBy('id')->value('id');
        if (! $this->zoneId || ! $this->moduleId) {
            $this->markTestSkipped('needs a zone and a module');
        }

        $row = DB::table('stores')->where('module_id', $this->moduleId)->orderBy('id')->first(['id', 'vendor_id', 'email', 'phone']);
        if (! $row) {
            $this->markTestSkipped('needs an existing store in this module');
        }
        $this->existingStoreId = (int) $row->id;
        $this->existingOwnerId = (int) $row->vendor_id;
        // The update guard matches the sheet against existing store emails/phones, so an update
        // row has to carry the store's own contact details.
        $this->existingEmail = (string) $row->email;
        $this->existingPhone = (string) $row->phone;
    }

    public function test_a_row_creates_an_owner_a_store_and_a_week_of_opening_hours(): void
    {
        $result = $this->fire('import', [$this->row(1)]);

        $this->assertSame(1, $result['vendors']);
        $this->assertSame(1, $result['stores']);
        $this->assertSame(7, $result['schedules'], 'a new store opens every day of the week');
        $this->assertSame('success:Store imported successfully', $result['toast']);
    }

    public function test_two_rows_sharing_an_email_are_one_owner_with_two_stores(): void
    {
        $shared = $this->fire('import', [
            $this->row(1),
            array_merge($this->row(2), ['email' => $this->row(1)['email']]),
        ]);

        $this->assertSame(1, $shared['vendors'], 'a repeated email is the same owner');
        $this->assertSame(2, $shared['stores']);

        $separate = $this->fire('import', [$this->row(1), $this->row(2)]);

        $this->assertSame(2, $separate['vendors']);
        $this->assertSame(2, $separate['stores']);
    }

    public function test_a_repeated_phone_is_refused_because_each_store_keeps_its_own(): void
    {
        $result = $this->fire('import', [
            $this->row(1),
            array_merge($this->row(2), ['phone' => $this->row(1)['phone']]),
        ]);

        $this->assertSame(0, $result['stores']);
        $this->assertSame('error:Duplicate data on column: Phone', $result['toast']);
    }

    public function test_an_unusable_row_writes_nothing(): void
    {
        $blank = $this->fire('import', [array_merge($this->row(1), ['storeName' => ''])]);
        $this->assertSame(0, $blank['stores']);
        $this->assertSame('error:Please fill all required fields', $blank['toast']);

        $comm = $this->fire('import', [array_merge($this->row(1), ['Comission' => 150])]);
        $this->assertSame(0, $comm['stores']);

        $lat = $this->fire('import', [array_merge($this->row(1), ['latitude' => 120])]);
        $this->assertSame(0, $lat['stores']);

        $empty = $this->fire('import', []);
        $this->assertSame(0, $empty['stores']);
        $this->assertSame('error:Please upload a file with valid data', $empty['toast']);
    }

    public function test_the_update_mode_edits_a_store_matched_by_its_contact_details(): void
    {
        $result = $this->fire('update', [array_merge($this->row(1), [
            'id' => $this->existingStoreId, 'ownerId' => $this->existingOwnerId,
            'storeName' => 'RENAMED '.$this->tag,
            'email' => $this->existingEmail, 'phone' => $this->existingPhone,
        ])]);

        $this->assertSame('yes', $result['renamed']);
        $this->assertSame(0, $result['stores'], 'an edit adds no store');
    }

    public function test_an_update_sheet_naming_nothing_in_the_table_is_refused(): void
    {
        $result = $this->fire('update', [array_merge($this->row(1), ['id' => 99881199, 'ownerId' => 99881188])]);

        $this->assertSame(0, $result['stores']);
        $this->assertSame('error:Email or phone doesnt exist at the database', $result['toast']);
    }

    public function test_the_shipped_template_is_readable_by_this_importer(): void
    {
        // Its sample row collides with data already present, which is itself proof the columns
        // were understood: a template this importer could not read would fail earlier, as the
        // rental one does with "Undefined array key".
        $result = $this->fireFile('import', public_path('assets/stores_bulk_format.xlsx'));

        $this->assertSame('error:Email or phone exists', $result['toast']);
    }

    private function row(int $n): array
    {
        return [
            'id' => '', 'ownerId' => '',
            'ownerFirstName' => 'Own'.$n, 'ownerLastName' => 'Er'.$n,
            'storeName' => 'Store '.$this->tag.$n,
            'phone' => '+88015'.str_pad((string) (1000000 + $n), 7, '0', STR_PAD_LEFT),
            'email' => $this->tag.$n.'@probe.test',
            'logo' => 'logo.png', 'CoverPhoto' => 'cover.png',
            'latitude' => '23.8', 'longitude' => '90.4', 'Address' => 'Addr',
            'zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
            'MinimumOrderAmount' => 10, 'Comission' => 10, 'Tax' => 5,
            'DeliveryTime' => '30-40 min', 'MinimumDeliveryFee' => 10,
            'PerKmDeliveryFee' => 5, 'MaximumDeliveryFee' => 100,
            'ScheduleOrder' => 'yes', 'Status' => 'active', 'SelfDeliverySystem' => 'active',
            'Veg' => 'yes', 'NonVeg' => 'yes', 'FreeDelivery' => 'no', 'TakeAway' => 'yes',
            'Delivery' => 'yes', 'ReviewsSection' => 'active', 'PosSystem' => 'active',
            'storeOpen' => 'yes', 'FeaturedStore' => 'no',
        ];
    }

    private function fire(string $button, array $rows): array
    {
        $headers = array_keys($this->row(1));
        $csv = implode(',', $headers)."\n";
        foreach ($rows as $r) {
            $csv .= implode(',', array_map(fn ($h) => (string) ($r[$h] ?? ''), $headers))."\n";
        }
        $path = tempnam(sys_get_temp_dir(), 'sb').'.csv';
        file_put_contents($path, $csv);

        return $this->submit($button, new UploadedFile($path, 'sheet.csv', 'text/csv', null, true));
    }

    private function fireFile(string $button, string $template): array
    {
        if (! file_exists($template)) {
            return ['skipped' => 'template missing'];
        }
        $copy = tempnam(sys_get_temp_dir(), 'tpl').'.xlsx';
        copy($template, $copy);

        return $this->submit($button, new UploadedFile($copy, basename($template),
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true));
    }

    private function submit(string $button, UploadedFile $file): array
    {
        DB::beginTransaction();
        try {
            $before = $this->counts();
            $response = $this->actingAs($this->admin, 'admin')
                ->withSession(['current_module' => $this->moduleId, 'login_remember_token' => $this->admin->login_remember_token])
                ->call('POST', '/admin/store/bulk-import', ['button' => $button], [], ['products_file' => $file]);
            $after = $this->counts();
            $toast = collect(session('toastr::messages') ?? [])->last();

            return [
                'http' => $response->getStatusCode(),
                'vendors' => $after['vendors'] - $before['vendors'],
                'stores' => $after['stores'] - $before['stores'],
                'schedules' => $after['schedules'] - $before['schedules'],
                'configs' => $after['configs'] - $before['configs'],
                'renamed' => DB::table('stores')->where('id', $this->existingStoreId)->value('name') === 'RENAMED '.$this->tag ? 'yes' : 'no',
                'toast' => $toast ? preg_replace('/\d{3,}/', '<n>', $toast['type'].':'.$toast['message']) : null,
            ];
        } finally {
            DB::rollBack();
        }
    }

    private function counts(): array
    {
        return [
            'vendors' => DB::table('vendors')->count(),
            'stores' => DB::table('stores')->count(),
            'schedules' => DB::table('store_schedule')->count(),
            'configs' => DB::table('store_configs')->count(),
        ];
    }
}
