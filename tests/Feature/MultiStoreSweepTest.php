<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\Vendor;
use App\Support\Vendor\StoreContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\SweepsRoutes;
use Tests\TestCase;

/**
 * Phase 8 of the multi-store plan: every vendor panel page and every vendor API endpoint, for a
 * vendor with two stores in two modules — at the Business level and in each store — and the API
 * once more with another vendor's store in the header, which must be refused everywhere.
 *
 * The probes roll back every open transaction, so the fixture is real rows, removed in tearDown.
 */
class MultiStoreSweepTest extends TestCase
{
    use SweepsRoutes;

    private ?Vendor $vendor = null;

    /** @var Store[] */
    private array $stores = [];

    private ?Store $foreign = null;

    protected function setUp(): void
    {
        parent::setUp();

        $templates = collect(['grocery', 'food', 'pharmacy', 'ecommerce'])
            ->map(fn ($type) => Store::withoutGlobalScopes()->whereHas('module', fn ($q) => $q->where('module_type', $type))
                ->approved()->orderBy('id')->first())
            ->filter()->take(2)->values();

        if ($templates->count() < 2) {
            $this->markTestSkipped('dataset needs approved stores in two module types');
        }

        $this->foreign = $templates[0];
        $this->vendor = Vendor::forceCreate([
            'f_name' => 'Sweep', 'l_name' => 'Owner', 'email' => 'sweep-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999), 'password' => bcrypt('Secret#12345'),
            'approval_status' => Vendor::APPROVAL_APPROVED, 'status' => 1, 'zone_id' => $templates[0]->zone_id,
            'login_remember_token' => Str::random(40), 'auth_token' => Str::random(40),
        ]);

        foreach ($templates as $template) {
            $raw = (array) DB::table('stores')->where('id', $template->id)->first();
            unset($raw['id']);
            $id = DB::table('stores')->insertGetId(array_merge($raw, [
                'vendor_id' => $this->vendor->id,
                'name' => 'Sweep '.$template->module_id,
                'phone' => '+8801'.random_int(100000000, 999999999),
                'email' => 'sweep-store-'.Str::random(6).'@example.test',
                'slug' => 'sweep-'.Str::random(8),
                'created_at' => now(), 'updated_at' => now(),
            ]));
            $this->stores[] = Store::withoutGlobalScopes()->findOrFail($id);
        }
    }

    protected function tearDown(): void
    {
        if ($this->vendor) {
            $ids = collect($this->stores)->pluck('id');
            foreach (['store_configs', 'store_schedule', 'store_notification_settings', 'user_infos'] as $table) {
                DB::table($table)->whereIn('store_id', $ids)->delete();
            }
            DB::table('stores')->whereIn('id', $ids)->delete();
            foreach (['vendor_configs', 'vendor_schedules', 'vendor_notification_settings', 'user_infos', 'store_wallets'] as $table) {
                DB::table($table)->where('vendor_id', $this->vendor->id)->delete();
            }
            DB::table('vendors')->where('id', $this->vendor->id)->delete();
        }

        parent::tearDown();
    }

    public function test_every_vendor_panel_page_works_at_both_levels(): void
    {
        $this->ensureMemoryLimit('1024M');
        $this->sweepArmLazyLoadingGuard();

        $lazy = [];
        $errors = [];
        $probed = 0;
        $contexts = ['business' => StoreContext::BUSINESS] + collect($this->stores)->mapWithKeys(fn ($s) => ['store '.$s->id => $s->id])->all();

        foreach ($contexts as $label => $choice) {
            $session = ['login_remember_token' => $this->vendor->login_remember_token, StoreContext::SESSION_KEY => $choice];

            foreach ($this->sweepTargets(prefixes: ['vendor-panel/'], withParams: false, namespace: 'App\\Http\\Controllers\\Vendor\\') as $uri => $route) {
                $probed++;
                $result = $this->sweepProbeFor($uri, $this->vendor, 'vendor', $session);

                if ($result['lazy'] !== null) {
                    $lazy[] = $label.'  '.$result['lazy'];
                }

                if ($result['error'] !== null) {
                    $errors[$label.'  '.$result['error']] = true;
                }
            }
        }

        fwrite(STDERR, PHP_EOL.'probed '.$probed.' vendor panel route/level combinations'.PHP_EOL);
        $this->reportRuntimeDefects($errors);

        $this->assertNotSame(0, $probed);
        $this->assertSame([], array_values(array_unique($lazy)), 'Vendor panel pages must eager-load what they render, at either level.');
        $this->assertSame([], array_keys(array_filter($errors, fn ($_, $error) => str_starts_with($error, 'business'), ARRAY_FILTER_USE_BOTH)),
            'No vendor panel page may fail at the Business level — it either works there or sends the vendor to a store.');
    }

    public function test_every_vendor_api_endpoint_works_per_store_and_refuses_a_foreign_one(): void
    {
        $this->ensureMemoryLimit('1024M');

        $errors = [];
        $leaks = [];
        $probed = 0;
        $routes = collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn ($route) => in_array('GET', $route->methods(), true)
                && str_starts_with($route->uri(), 'api/v1/vendor/')
                && ! str_contains($route->uri(), '{')
                && in_array('vendor.api', $route->gatherMiddleware(), true));

        foreach ($routes as $route) {
            foreach ([...collect($this->stores)->pluck('id')->all(), 'foreign' => $this->foreign->id] as $key => $storeId) {
                $probed++;
                $status = $this->apiStatus($route->uri(), $storeId, $error);

                if ($key === 'foreign' && $status !== 403) {
                    $leaks[] = $route->uri().'  answered '.$status.' for another vendor\'s store';
                }

                if ($error !== null) {
                    $errors[$route->uri().' (store '.$storeId.')  '.$error] = true;
                }
            }
        }

        fwrite(STDERR, PHP_EOL.'probed '.$probed.' vendor API route/store combinations'.PHP_EOL);
        $this->reportRuntimeDefects($errors);

        $this->assertNotSame(0, $probed);
        $this->assertSame([], $leaks, 'A storeId the token may not use must be refused by every vendor endpoint.');
    }

    private function apiStatus(string $uri, int $storeId, ?string &$error): int
    {
        $error = null;
        DB::beginTransaction();

        try {
            $response = $this->getJson('/'.$uri, [
                'Authorization' => 'Bearer '.$this->vendor->auth_token, 'vendorType' => 'owner',
                StoreContext::HEADER => (string) $storeId, 'X-localization' => 'en', 'Accept' => 'application/json',
                'moduleId' => (string) $this->stores[0]->module_id, 'zoneId' => json_encode([$this->stores[0]->zone_id]),
            ]);

            // Exports answer with a streamed file, which has no status() helper.
            $status = $response->baseResponse->getStatusCode();

            if ($status >= 500) {
                $error = substr((string) $response->baseResponse->getContent(), 0, 300);
            }

            return $status;
        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            StoreContext::forget();
        }
    }
}
