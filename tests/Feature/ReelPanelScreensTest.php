<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The admin and vendor reel panels.
 *
 * Twenty routes across the two panels had no test of any kind. These cover the screens rendering,
 * each list filter changing what is rendered, and the status toggle — enough to catch a query that
 * stops composing or a lookup that stops scoping.
 */
class ReelPanelScreensTest extends TestCase
{
    use DatabaseTransactions;

    private Admin $admin;
    private Vendor $vendor;
    private int $storeId;
    private int $moduleId;
    private int $reelId;

    protected function setUp(): void
    {
        parent::setUp();

        $store = DB::table('stores')->whereNotNull('module_id')->orderBy('id')->first(['id', 'vendor_id', 'module_id']);
        if (! $store) {
            $this->markTestSkipped('needs a store');
        }
        $this->storeId = (int) $store->id;
        $this->moduleId = (int) $store->module_id;

        $this->admin = Admin::forceCreate([
            'f_name' => 'R', 'l_name' => 'Reel', 'email' => 'reel-'.Str::random(6).'@example.com',
            'password' => bcrypt('secret'), 'role_id' => 1, 'is_logged_in' => 1, 'login_remember_token' => Str::random(20),
        ]);
        $this->vendor = Vendor::findOrFail($store->vendor_id);
        $this->vendor->forceFill(['login_remember_token' => Str::random(20), 'status' => 1])->save();

        $moduleType = DB::table('modules')->where('id', $this->moduleId)->value('module_type');
        $this->reelId = DB::table('reels')->insertGetId([
            'store_id' => $this->storeId, 'module_id' => $this->moduleId, 'module_type' => $moduleType,
            'description' => 'Probe reel '.Str::random(5), 'thumbnail' => 't.png', 'video' => 'v.mp4',
            'is_always_visible' => 1, 'status' => 1, 'total_views' => 0, 'total_likes' => 0,
            'total_store_visits' => 0, 'order_count' => 0, 'total_sale_amount' => 0,
            'created_by_id' => $this->admin->id, 'created_by_type' => 'admin',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_both_panels_render_their_screens(): void
    {
        foreach ([
            'admin list' => ['admin', '/admin/reels'],
            'admin create' => ['admin', '/admin/reels/create'],
            'admin edit' => ['admin', '/admin/reels/'.$this->reelId.'/edit'],
            'vendor list' => ['vendor', '/vendor-panel/reels'],
            'vendor create' => ['vendor', '/vendor-panel/reels/create'],
            'vendor edit' => ['vendor', '/vendor-panel/reels/'.$this->reelId.'/edit'],
        ] as $label => [$actor, $url]) {
            $result = $this->hit($actor, 'GET', $url);

            $this->assertSame(200, $result['http'], $label);
            $this->assertGreaterThan(1000, $result['len'], $label.' rendered an empty page');
        }
    }

    public function test_the_item_picker_answers_for_a_store(): void
    {
        $result = $this->hit('admin', 'GET', '/admin/reels/items?store_id='.$this->storeId);

        $this->assertSame(200, $result['http']);
    }

    public function test_each_list_filter_changes_what_is_rendered(): void
    {
        $plain = $this->hit('admin', 'GET', '/admin/reels');

        foreach (['?search=Probe', '?store_id='.$this->storeId] as $filter) {
            $filtered = $this->hit('admin', 'GET', '/admin/reels'.$filter);

            $this->assertSame(200, $filtered['http'], $filter);
            $this->assertNotSame($plain['len'], $filtered['len'], 'the admin list ignored '.$filter);
        }

        $vendorPlain = $this->hit('vendor', 'GET', '/vendor-panel/reels');

        foreach (['?search=Probe', '?filter=this_month', '?filter=custom&from=2000-01-01&to=2100-01-01'] as $filter) {
            $filtered = $this->hit('vendor', 'GET', '/vendor-panel/reels'.$filter);

            $this->assertSame(200, $filtered['http'], $filter);
            $this->assertNotSame($vendorPlain['len'], $filtered['len'], 'the vendor list ignored '.$filter);
        }
    }

    public function test_the_status_toggle_switches_the_reel_off_from_either_panel(): void
    {
        foreach (['admin' => '/admin/reels/status/', 'vendor' => '/vendor-panel/reels/status/'] as $actor => $prefix) {
            $result = $this->hit($actor, 'GET', $prefix.$this->reelId.'/0');

            $this->assertSame(302, $result['http'], $actor);
            $this->assertSame(0, (int) $result['reel_status'], $actor.' did not switch the reel off');
        }
    }

    public function test_an_unknown_reel_redirects_rather_than_opening(): void
    {
        foreach (['admin' => '/admin/reels/99887766/edit', 'vendor' => '/vendor-panel/reels/99887766/edit'] as $actor => $url) {
            $this->assertSame(302, $this->hit($actor, 'GET', $url)['http'], $actor);
        }
    }

    private function hit(string $actor, string $verb, string $url): array
    {
        DB::beginTransaction();
        try {
            $client = $actor === 'admin'
                ? $this->actingAs($this->admin, 'admin')->withSession(['current_module' => $this->moduleId, 'login_remember_token' => $this->admin->login_remember_token])
                : $this->actingAs($this->vendor, 'vendor')->withSession(['login_remember_token' => $this->vendor->login_remember_token, 'vendor_store_id' => $this->storeId]);

            $response = $client->call($verb, $url);
            $status = $response->getStatusCode();

            ob_start();
            try {
                $body = $response->getContent() ?: '';
            } catch (\Throwable $e) {
                $body = '';
            }
            ob_get_clean();

            $masked = preg_replace(['/[A-Za-z0-9]{20,}/', '/\d/', '/\s+/'], ['<t>', '#', ' '], $body);

            return $status === 200
                ? ['http' => $status, 'len' => strlen($masked)]
                : ['http' => $status, 'reel_status' => DB::table('reels')->where('id', $this->reelId)->value('status')];
        } finally {
            DB::rollBack();
        }
    }
}
