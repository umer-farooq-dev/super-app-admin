<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Models\Store;
use App\Models\Vendor;
use App\Services\Search\SearchContext;
use App\Services\Search\VendorSearchRegistry;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use ReflectionClass;
use ReflectionObject;
use Tests\TestCase;

/**
 * The vendor panel's global search must answer for the store the panel is on, and nothing else.
 *
 * Two ways it failed. Pages were gated on the module's NAME -- `notRental()`, written when rental
 * was the only module without a catalogue -- so Service, added later, fell through and was
 * offered Items, Campaigns and the product gallery. And the rental review source carried no
 * scope at all, so one provider's search returned every other provider's reviews.
 */
class VendorSearchModuleScopeTest extends TestCase
{
    use DatabaseTransactions;

    /** Put the panel on a given store, the way a request would. */
    private function onStore(Store $store): void
    {
        $memo = (new ReflectionClass(StoreContext::class))->getProperty('memo');
        $memo->setAccessible(true);
        $memo->setValue(null, ['store' => $store->loadMissing('module')]);
    }

    private function storeOfType(string $moduleType): ?Store
    {
        return Store::withoutGlobalScopes()
            ->whereHas('module', fn ($q) => $q->where('module_type', $moduleType))
            ->orderBy('id')->first();
    }

    /** The record sources switched on for a module type. */
    private function activeEntries(string $moduleType): array
    {
        $context = new SearchContext(
            panelPrefix: 'vendor-panel', moduleType: $moduleType,
            moduleId: 1, storeId: 1, vendorId: 1,
        );

        $keys = [];

        foreach (VendorSearchRegistry::all((object) ['module_type' => $moduleType, 'module_id' => 1, 'id' => 1, 'vendor_id' => 1], 'vendor') as $entry) {
            $when = (new ReflectionObject($entry))->getProperty('enabledWhen');
            $when->setAccessible(true);
            $condition = $when->getValue($entry);

            if ($condition === null || $condition($context)) {
                $keys[] = $entry->key;
            }
        }

        return $keys;
    }

    public static function catalogueLessModules(): array
    {
        return ['service' => ['service'], 'rental' => ['rental']];
    }

    /** @dataProvider catalogueLessModules */
    public function test_a_module_without_a_catalogue_is_offered_no_item_sources(string $moduleType): void
    {
        $this->assertSame(
            [],
            array_values(array_intersect($this->activeEntries($moduleType), ['item', 'temp-product', 'campaign', 'campaign.item'])),
            "{$moduleType} sells no items, so no item source belongs in its search"
        );
    }

    public function test_a_module_with_a_catalogue_still_gets_them(): void
    {
        $this->assertEqualsCanonicalizing(
            ['item', 'temp-product', 'campaign', 'campaign.item'],
            array_values(array_intersect($this->activeEntries('food'), ['item', 'temp-product', 'campaign', 'campaign.item'])),
        );
    }

    /** Service uses the core categories table, so that one must NOT be gated away. */
    public function test_categories_survive_for_a_service_provider(): void
    {
        $this->assertContains('category', $this->activeEntries('service'));
    }

    /**
     * The page list the search draws from is filtered by this check, and so are the sidebar and
     * the `module:` route middleware -- one answer for all three.
     */
    public function test_item_pages_are_refused_to_a_module_without_a_catalogue(): void
    {
        $service = $this->storeOfType('service');
        $food = $this->storeOfType('food');

        if (! $service || ! $food) {
            $this->markTestSkipped('dataset needs a service store and a food store');
        }

        auth('vendor')->setUser(Vendor::firstOrFail());

        $this->onStore($service);
        $this->assertFalse(Helpers::employee_module_permission_check('item'), 'a service provider has no item pages');
        $this->assertTrue(Helpers::employee_module_permission_check('order'), 'but the ones it shares stay');

        $this->onStore($food);
        $this->assertTrue(Helpers::employee_module_permission_check('item'));
    }

    /**
     * `self_delivery_system` is cast to INTEGER, and the search compares `=== true`, so the check
     * returning `1` dropped every delivery-man page from the results.
     */
    public function test_the_check_answers_with_a_real_bool(): void
    {
        $store = Store::withoutGlobalScopes()->where('self_delivery_system', 1)->first();

        if (! $store) {
            $this->markTestSkipped('dataset needs a self-delivery store');
        }

        auth('vendor')->setUser(Vendor::firstOrFail());
        $this->onStore($store);

        $this->assertTrue(
            Helpers::employee_module_permission_check('deliveryman') === true,
            'the search compares with ===, so an int here hides the page'
        );
    }

    /** One provider's search must not reach another provider's reviews. */
    public function test_rental_reviews_are_scoped_to_the_provider(): void
    {
        $owners = DB::table('vehicle_reviews')->distinct()->pluck('provider_id');

        if ($owners->count() < 2) {
            $this->markTestSkipped('dataset needs reviews from two providers');
        }

        $entry = collect(VendorSearchRegistry::all(
            (object) ['module_type' => 'rental', 'module_id' => 1, 'id' => 1, 'vendor_id' => 1], 'vendor'
        ))->firstWhere('key', 'rental.review');

        $this->assertNotNull($entry);

        $query = (new ReflectionObject($entry))->getProperty('query');
        $query->setAccessible(true);

        $this->assertNotNull(
            $query->getValue($entry),
            'rental.review carried no scope, so it answered with every provider’s reviews'
        );

        $mine = (int) $owners->first();
        $builder = \Modules\Rental\Entities\VehicleReview::query();
        ($query->getValue($entry))($builder, new SearchContext(
            panelPrefix: 'vendor-panel', moduleType: 'rental', moduleId: 1, storeId: $mine, vendorId: 1,
        ));

        $this->assertSame(
            [$mine],
            $builder->distinct()->pluck('provider_id')->map('intval')->unique()->values()->all(),
            'the scoped query must return this provider’s reviews only'
        );
    }
}
