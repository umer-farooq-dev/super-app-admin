<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The admin store add / edit / opening-hours forms, and the error shape they answer with.
 *
 * These post over AJAX and read `errors[].code`, so a validation failure is `{"errors": [...]}` at
 * **HTTP 200**, not 422 -- and `Helpers::error_processor()` walks the message bag in rule order, so
 * which field is reported first is decided by the order of the rules array. Both are pinned here,
 * because a FormRequest can silently change either.
 */
class AdminStoreFormErrorShapeTest extends TestCase
{
    use DatabaseTransactions;

    private Admin $admin;
    private string $tag;
    private int $zoneId;
    private int $moduleId;
    private int $storeId;
    private int $vendorId;
    private float $lat;
    private float $lng;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tag = Str::lower(Str::random(8));
        $this->admin = Admin::forceCreate([
            'f_name' => 'S', 'l_name' => 'Form', 'email' => 'sform-'.Str::random(6).'@example.com',
            'password' => bcrypt('secret'), 'role_id' => 1, 'is_logged_in' => 1, 'login_remember_token' => Str::random(20),
        ]);

        $store = DB::table('stores')->whereNotNull('zone_id')->orderBy('id')->first(['id', 'vendor_id', 'zone_id', 'module_id', 'latitude', 'longitude']);
        if (! $store) {
            $this->markTestSkipped('needs an existing store');
        }
        $this->storeId = (int) $store->id;
        $this->vendorId = (int) $store->vendor_id;
        $this->zoneId = (int) $store->zone_id;
        $this->moduleId = (int) $store->module_id;
        $this->lat = (float) $store->latitude;
        $this->lng = (float) $store->longitude;

        DB::table('vendors')->where('id', $this->vendorId)->update(['approval_status' => 'approved']);
    }

    public function test_a_valid_add_form_creates_a_store(): void
    {
        $result = $this->sendWithFiles('/admin/store/store', $this->addForm());

        $this->assertSame(200, $result['http']);
        $this->assertSame(1, $result['stores']);
        $this->assertSame(['message', 'redirect'], $result['keys']);
    }

    public function test_the_add_form_answers_errors_at_http_200_naming_the_field(): void
    {
        foreach ([
            'name' => [['name' => ['']], 'name.0'],
            'email' => [['email' => ''], 'email'],
            'vendor' => [['vendor_id' => 99887755], 'vendor_id'],
        ] as $label => [$override, $expectedField]) {
            $result = $this->sendWithFiles('/admin/store/store', $this->addForm($override));

            $this->assertSame(200, $result['http'], $label.': the dialect is 200, not 422');
            $this->assertSame(['errors'], $result['keys'], $label);
            $this->assertSame([$expectedField], $result['errors'], $label.': the field reported');
            $this->assertSame(0, $result['stores'], $label);
        }
    }

    public function test_a_valid_edit_saves_and_an_invalid_one_names_its_field(): void
    {
        $ok = $this->send('POST', '/admin/store/update/'.$this->storeId, $this->updateForm());
        $this->assertSame(['message', 'redirect'], $ok['keys']);

        foreach ([
            'name' => [['name' => ['']], 'name.0'],
            'email' => [['email' => 'nope'], 'email'],
            'zone' => [['zone_id' => ''], 'zone_id'],
        ] as $label => [$override, $expectedField]) {
            $result = $this->send('POST', '/admin/store/update/'.$this->storeId, $this->updateForm($override));

            $this->assertSame(200, $result['http'], $label);
            $this->assertSame([$expectedField], $result['errors'], $label);
        }
    }

    /** The two checks a rule array cannot express run after the rules, and only the first shows. */
    public function test_a_delivery_time_under_ten_minutes_is_refused_after_the_rules_pass(): void
    {
        $result = $this->send('POST', '/admin/store/update/'.$this->storeId,
            $this->updateForm(['minimum_delivery_time' => 2, 'delivery_time_type' => 'min']));

        $this->assertSame(['minimum_delivery_time'], $result['errors']);
    }

    public function test_the_opening_hours_form_validates_its_slot(): void
    {
        $noStore = $this->send('POST', '/admin/store/add-schedule',
            ['day' => 3, 'start_time' => '08:00', 'end_time' => '12:00']);
        $this->assertSame(['store_id'], $noStore['errors']);

        $reversed = $this->send('POST', '/admin/store/add-schedule',
            ['store_id' => $this->storeId, 'day' => 3, 'start_time' => '12:00', 'end_time' => '08:00']);
        $this->assertSame(['end_time'], $reversed['errors']);

        $badFormat = $this->send('POST', '/admin/store/add-schedule',
            ['store_id' => $this->storeId, 'day' => 3, 'start_time' => 'noon', 'end_time' => '12:00']);
        $this->assertSame(['start_time', 'end_time'], $badFormat['errors'], 'rule order decides the order shown');
    }

    private function addForm(array $overrides = []): array
    {
        $form = [
            'vendor_id' => $this->vendorId,
            'lang' => ['default'],
            'name' => ['Probe store '.$this->tag],
            'address' => ['Probe address'],
            'email' => 'probe-'.Str::random(8).'@probe.test',
            'phone' => '+88014'.random_int(10000000, 99999999),
            'zone_id' => $this->zoneId,
            'module_id' => $this->moduleId,
            'latitude' => (string) $this->lat,
            'longitude' => (string) $this->lng,
            'minimum_delivery_time' => 10,
            'maximum_delivery_time' => 20,
            'delivery_time_type' => 'min',
            'tin' => 'TIN-'.random_int(100000, 999999),
            'tin_expire_date' => now()->addYear()->format('Y-m-d'),
        ];

        return $this->merge($form, $overrides);
    }

    private function updateForm(array $overrides = []): array
    {
        $form = [
            'lang' => ['default'],
            'name' => ['Updated '.$this->tag],
            'address' => ['Updated address'],
            'email' => 'upd-'.Str::random(8).'@probe.test',
            'phone' => '+88013'.random_int(10000000, 99999999),
            'zone_id' => $this->zoneId,
            'latitude' => (string) $this->lat,
            'longitude' => (string) $this->lng,
            'minimum_delivery_time' => 10,
            'maximum_delivery_time' => 20,
            'delivery_time_type' => 'min',
        ];

        return $this->merge($form, $overrides);
    }

    private function merge(array $form, array $overrides): array
    {
        foreach ($overrides as $k => $v) {
            if ($v === null) {
                unset($form[$k]);
            } else {
                $form[$k] = $v;
            }
        }

        return $form;
    }

    private function sendWithFiles(string $url, array $payload): array
    {
        $files = [
            'logo' => UploadedFile::fake()->image('logo.png'),
            'cover_photo' => UploadedFile::fake()->image('cover.png'),
        ];

        return $this->send('POST', $url, $payload, $files);
    }

    private function send(string $verb, string $url, array $payload, array $files = []): array
    {
        DB::beginTransaction();
        try {
            $before = DB::table('stores')->count();
            $response = $this->actingAs($this->admin, 'admin')
                ->withSession(['current_module' => $this->moduleId, 'login_remember_token' => $this->admin->login_remember_token])
                ->call($verb, $url, $payload, [], $files, ['HTTP_ACCEPT' => 'application/json']);
            $after = DB::table('stores')->count();

            $json = [];
            try {
                $json = $response->json() ?: [];
            } catch (\Throwable $e) {
                $json = [];
            }

            return [
                'http' => $response->getStatusCode(),
                'stores' => $after - $before,
                'keys' => array_keys($json),
                // the field each error names, in order -- error_processor keys by rule order
                'errors' => array_map(fn ($e) => $e['code'] ?? '?', $json['errors'] ?? []),
                'schedules' => DB::table('store_schedule')->where('store_id', $this->storeId)->count(),
            ];
        } finally {
            DB::rollBack();
        }
    }
}
