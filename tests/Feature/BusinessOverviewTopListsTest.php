<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\Vendor;
use App\Services\Vendor\BusinessOverviewService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsVendorRoleFixtures;
use Tests\TestCase;

/** Business Overview: services and rental vehicles are ranked in the same Top Selling / Top Rated lists as items. */
class BusinessOverviewTopListsTest extends TestCase
{
    use BuildsVendorRoleFixtures, DatabaseTransactions;

    private Vendor $vendor;

    /** @var array<string, Store> */
    private array $stores = [];

    /** @var array<string, int> */
    private array $rows = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (! addon_published_status('Service') || ! addon_published_status('Rental')) {
            $this->markTestSkipped('needs the Service and Rental addons');
        }

        $this->vendor = $this->makeVendor($this->storeTemplateOrSkip('grocery')->zone_id);

        foreach (['grocery' => 'items', 'service' => 'services', 'rental' => 'vehicles'] as $type => $table) {
            $template = $this->storeTemplateOrSkip($type);
            $this->stores[$type] = $this->copyStoreTo($this->vendor, $template, ['zone_id' => $this->vendor->zone_id]);

            $owner = $type === 'rental' ? 'provider_id' : 'store_id';
            $source = DB::table($table)->where($owner, $template->id)->first();
            if (! $source) {
                $this->markTestSkipped("the {$type} template store has no {$table} row to copy");
            }

            $raw = (array) $source;
            unset($raw['id']);
            $raw[$owner] = $this->stores[$type]->id;
            $raw['name'] = 'Top '.$type.' '.Str::random(4);
            if (array_key_exists('slug', $raw)) {
                $raw['slug'] = Str::slug($raw['name']).'-'.Str::random(5);
            }

            $this->rows[$type] = DB::table($table)->insertGetId($raw);
        }

        // Sales: item 10 < service 30 < vehicle 20 ... ranked together, so the service leads.
        DB::table('items')->where('id', $this->rows['grocery'])->update(['order_count' => 10, 'avg_rating' => 3.0, 'rating_count' => 4]);
        DB::table('services')->where('id', $this->rows['service'])->update(['order_count' => 9999, 'avg_rating' => 4.0, 'rating_count' => 5]);
        DB::table('vehicles')->where('id', $this->rows['rental'])->update(['total_trip' => 9998, 'avg_rating' => 4.9, 'total_reviews' => 6]);
    }

    public function test_services_and_vehicles_are_ranked_with_items_in_both_lists(): void
    {
        $lists = app(BusinessOverviewService::class)->topItems($this->vendor);

        $selling = $lists['top_selling']->map(fn ($row) => $row->type.':'.$row->id)->all();
        $this->assertSame('service:'.$this->rows['service'], $selling[0], 'the best seller leads, whatever it is');
        $this->assertSame('vehicle:'.$this->rows['rental'], $selling[1]);
        $this->assertContains('item:'.$this->rows['grocery'], $selling);

        $rated = $lists['top_rated']->map(fn ($row) => $row->type.':'.$row->id)->all();
        $this->assertSame('vehicle:'.$this->rows['rental'], $rated[0], '4.9 beats 4.0 and 3.0');
        $this->assertSame('service:'.$this->rows['service'], $rated[1]);
        $this->assertSame('item:'.$this->rows['grocery'], $rated[2]);

        $service = $lists['top_selling']->first();
        $this->assertSame(9999, $service->order_count);
        $this->assertSame($this->stores['service']->id, $service->store->id);
        $this->assertSame($this->stores['service']->name, $service->store->name);
    }

    public function test_the_lists_stay_at_the_limit_across_kinds(): void
    {
        $this->assertCount(2, app(BusinessOverviewService::class)->topItems($this->vendor, 2)['top_selling']);
    }

    public function test_the_panel_dashboard_shows_them(): void
    {
        $html = $this->asVendor($this->vendor)->get(route('vendor.business.dashboard'))->assertOk()->getContent();

        foreach (['service', 'rental'] as $kind) {
            $name = DB::table($kind === 'rental' ? 'vehicles' : 'services')->where('id', $this->rows[$kind])->value('name');
            $this->assertStringContainsString($name, $html, "the {$kind} row is on the dashboard");
        }
    }

    public function test_the_app_rails_return_them_with_their_type(): void
    {
        $this->vendor->forceFill(['auth_token' => Str::random(40)])->save();
        $headers = ['Authorization' => 'Bearer '.$this->vendor->auth_token, 'vendorType' => 'owner', 'Accept' => 'application/json'];

        foreach (['top-selling-items', 'top-rated-items'] as $path) {
            $items = collect($this->getJson('/api/v1/vendor/business/'.$path, $headers)->assertOk()->json('content.items'));

            $this->assertSame(['item', 'service', 'vehicle'], $items->pluck('type')->unique()->sort()->values()->all(), $path);
            $this->assertContains($this->rows['service'], $items->where('type', 'service')->pluck('id')->all());
        }
    }

    /** The panel draws both rails as item cards, titled Top performer and Most rated, ten at most. */
    public function test_the_panel_draws_the_rails_as_item_cards(): void
    {
        $html = $this->asVendor($this->vendor)->get(route('vendor.business.dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('>Top performer<', $html);
        $this->assertStringContainsString('>Most rated<', $html);
        $this->assertStringNotContainsString('Top selling items', $html);
        $this->assertSame(2, substr_count($html, 'class="mdb-icards"'));
        $this->assertStringContainsString($this->stores['service']->name, $html, 'each card keeps its store line');
        $this->assertStringNotContainsString('mdb-icard__rank', $html, 'no index number on the cards');
        $this->assertMatchesRegularExpression('#<a class="mdb-icard"\s+href="'.preg_quote(route('vendor.business.open-item', ['service', $this->rows['service']]), '#').'"#', $html, 'every card is a link');

        foreach (explode('class="mdb-icards"', $html) as $i => $rail) {
            if ($i > 0) {
                $this->assertLessThanOrEqual(10, substr_count(strstr($rail, '</ol>', true), 'class="mdb-icard"'));
            }
        }
    }

    /** A card selects the item's own store, then opens the item's page there. */
    public function test_a_card_opens_its_item_in_its_store(): void
    {
        $pages = [
            'grocery' => ['item', 'vendor.item.view'],
            'service' => ['service', 'vendor.service.details.index'],
            'rental' => ['vehicle', 'vendor.vehicle.details'],
        ];

        foreach ($pages as $store => [$type, $route]) {
            $this->asVendor($this->vendor)->get(route('vendor.business.open-item', [$type, $this->rows[$store]]))
                ->assertRedirect(route($route, $this->rows[$store]))
                ->assertSessionHas(\App\Support\Vendor\StoreContext::SESSION_KEY, $this->stores[$store]->id);
        }
    }

    /** Another vendor's item is refused; an unknown one is not found. */
    public function test_a_card_cannot_open_another_vendors_item(): void
    {
        $other = DB::table('items')->whereNotIn('store_id', array_map(fn ($store) => $store->id, $this->stores))->value('id')
            ?? $this->markTestSkipped('needs an item of another store');

        $this->asVendor($this->vendor)->get(route('vendor.business.open-item', ['item', $other]))->assertForbidden();
        $this->asVendor($this->vendor)->get(route('vendor.business.open-item', ['item', 999999999]))->assertNotFound();
    }
}
