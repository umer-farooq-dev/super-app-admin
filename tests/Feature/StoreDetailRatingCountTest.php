<?php

namespace Tests\Feature;

use App\Http\Resources\Common\Store\StoreDetailResource;
use App\Models\Store;
use App\Services\Store\StoreService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Provider / store details: `rating_count` and `avg_rating` must describe the same ratings (QA: "avg 4.1,
 * count 0"). Both come from the store's star counts, whatever the module keeps its reviews in.
 */
class StoreDetailRatingCountTest extends TestCase
{
    use DatabaseTransactions;

    private function detail(int $storeId): array
    {
        $store = Store::withoutGlobalScopes()->findOrFail($storeId);

        return (new StoreDetailResource(app(StoreService::class)->loadStoreRelations($store)))->resolve();
    }

    /** Up to $limit rated stores of one module type. */
    private function ratedStores(string $moduleType, int $limit = 3): array
    {
        return DB::table('stores')->join('modules', 'modules.id', '=', 'stores.module_id')
            ->where('modules.module_type', $moduleType)->whereNotNull('stores.rating')->where('stores.rating', '!=', '')
            ->get(['stores.id', 'stores.rating'])
            ->filter(fn ($row) => is_array($stars = json_decode($row->rating, true)) && array_sum($stars) > 0)
            ->take($limit)->pluck('id')->all();
    }

    public function test_the_count_is_the_sum_of_the_star_counts_for_every_module_type(): void
    {
        $checked = 0;

        foreach (['rental', 'pharmacy', 'service', 'food', 'grocery', 'ecommerce'] as $type) {
            foreach ($this->ratedStores($type) as $storeId) {
                $detail = $this->detail($storeId);

                $this->assertSame((int) array_sum($detail['ratings']), $detail['rating_count'], "{$type} store {$storeId}");
                $this->assertGreaterThan(0, $detail['rating_count'], "{$type} store {$storeId}: an average of {$detail['avg_rating']} needs a count");
                $checked++;
            }
        }

        $checked > 0 ?: $this->markTestSkipped('no rated stores');
    }

    public function test_a_rental_provider_with_ratings_no_longer_reads_zero(): void
    {
        $ids = $this->ratedStores('rental', 1) ?: $this->markTestSkipped('no rated rental provider');

        $this->assertGreaterThan(0, $this->detail($ids[0])['rating_count']);
    }
}
