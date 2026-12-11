<?php

use App\Support\Cache\ApiCache;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const EMPTY_HISTOGRAM = ['1' => 0, '2' => 0, '3' => 0, '4' => 0, '5' => 0];

    public function up(): void
    {
        $stores = DB::table('stores')
            ->join('modules', 'modules.id', '=', 'stores.module_id')
            ->where('modules.module_type', 'pharmacy')
            ->pluck('stores.module_id', 'stores.id');

        if ($stores->isEmpty()) {
            return;
        }

        $storeIds = $stores->keys()->all();

        DB::transaction(function () use ($stores, $storeIds) {
            $reviews = DB::table('reviews')
                ->leftJoin('items', 'items.id', '=', 'reviews.item_id')
                ->where(fn ($query) => $query->whereIn('reviews.store_id', $storeIds)->orWhereIn('items.store_id', $storeIds))
                ->orderBy('reviews.id')
                ->get(['reviews.id', 'reviews.order_id', 'reviews.item_id', 'reviews.rating', 'reviews.reply', 'reviews.store_id', 'items.store_id as item_store_id']);

            $reviews
                ->groupBy(fn ($review) => ($review->store_id ?: $review->item_store_id).'-'.($review->order_id ?? 'review-'.$review->id))
                ->each(fn (Collection $group) => $this->mergeOrderReviews($group, $stores));

            DB::table('items')
                ->whereIn('id', $reviews->pluck('item_id')->filter()->unique()->values())
                ->update(['rating' => json_encode(self::EMPTY_HISTOGRAM), 'avg_rating' => 0, 'rating_count' => 0]);

            $counts = DB::table('reviews')
                ->whereIn('store_id', $storeIds)
                ->selectRaw('store_id, rating, count(*) as total')
                ->groupBy('store_id', 'rating')
                ->get()
                ->groupBy('store_id');

            foreach ($storeIds as $storeId) {
                $histogram = self::EMPTY_HISTOGRAM;

                foreach ($counts->get($storeId, collect()) as $row) {
                    if (isset($histogram[(string) $row->rating])) {
                        $histogram[(string) $row->rating] = (int) $row->total;
                    }
                }

                DB::table('stores')->where('id', $storeId)->update(['rating' => json_encode($histogram)]);
            }
        });

        ApiCache::bustAll();
    }

    public function down(): void
    {
    }

    private function mergeOrderReviews(Collection $group, Collection $stores): void
    {
        $keep = $group->sort(fn ($a, $b) => [(int) $b->rating, (int) filled($b->reply), $b->id] <=> [(int) $a->rating, (int) filled($a->reply), $a->id])->first();
        $storeId = $keep->store_id ?: $keep->item_store_id;

        DB::table('reviews')->where('id', $keep->id)->update([
            'rating' => max(1, min(5, (int) round($group->avg('rating')))),
            'item_id' => null,
            'store_id' => $storeId,
            'module_id' => $stores->get($storeId),
        ]);

        DB::table('reviews')->whereIn('id', $group->pluck('id')->reject(fn ($id) => $id === $keep->id)->values())->delete();
    }
};
