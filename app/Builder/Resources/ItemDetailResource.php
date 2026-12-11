<?php

namespace App\Builder\Resources;

use App\Builder\Support\CardContext;
use App\Builder\Support\ItemPricing;
use App\Builder\Support\PharmacyStorefront;
use App\CentralLogics\Helpers;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use App\Services\Item\ItemService;
use App\Http\Resources\Common\Item\ProductResource;
use App\Models\Item;
use App\Models\Review;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Modules\Builder\Contracts\WishlistProvider;
use Modules\Builder\ValueObjects\Storefront\ItemDetailDTO;

class ItemDetailResource
{
    /**
     * @param  int|null  $pharmacyStoreId  Set on a pharmacy storefront: the store whose reviews of
     *                                     orders holding this medicine stand in for its own (see
     *                                     PharmacyStorefront::reviewQuery()). Null elsewhere.
     */
    public static function fromOne(Item $item, ?int $pharmacyStoreId = null): array
    {
        $formatted = self::productPayload($item);
        $images = collect([$formatted['image_full_url'] ?? null])
            ->merge($formatted['images_full_url'] ?? [])
            ->filter()
            ->unique()
            ->values();

        if ($images->isEmpty()) {
            $images = collect([asset('public/assets/admin/img/100x100/2.jpg')]);
        }

        $pricing = ItemPricing::compute($item);

        $moduleType  = $formatted['module_type'] ?? $item->module?->module_type;
        $tracksStock = (bool) data_get(config('module.' . $moduleType), 'stock', false);
        $stock       = (int) ($formatted['stock'] ?? $item->stock ?? 0);

        $variationCombinations = self::detailVariationCombinations($formatted, $item, $tracksStock);

        // Live review average so the detail headline agrees with the card and
        // the admin panel, rather than the drift-prone stored avg_rating column.
        $live = $pharmacyStoreId !== null ? self::pharmacyRating($pharmacyStoreId, (int) $item->id) : self::liveRating($item);

        $data = [
            'id' => $item->id,
            'name' => $formatted['name'] ?? $item->name,
            'unit' => $item->unit_type,
            'currency' => CardContext::default()['currency'] ?? '$',
            'price' => $pricing['price'],
            'oldPrice' => $pricing['oldPrice'],
            'discountPercent' => $pricing['discountPercent'],
            'discountType' => $pricing['discountType'],
            'discountSource' => $pricing['discountSource'],
            'rating' => $live['rating'],
            'ratingCount' => $live['count'],
            'reviewCount' => $pharmacyStoreId !== null ? $live['count'] : (int) ($formatted['review_count'] ?? 0),
            'ratingDistribution' => $pharmacyStoreId !== null
                ? self::distributionOf(PharmacyStorefront::reviewQuery($pharmacyStoreId, (int) $item->id))
                : self::ratingDistribution($item),
            'tracksStock' => $tracksStock,
            'inStock' => !$tracksStock || $stock > 0,
            'stock' => $stock,
            'lowStockThreshold' => 10,
            'maxCartQuantity' => (int) ($item->maximum_cart_quantity ?? 0),
            'moduleType' => $formatted['module_type'] ?? $item->module?->module_type,
            'genericName' => collect($formatted['generic_name'] ?? [])->filter()->implode(', ') ?: null,
            'images' => $images->all(),
            'variations' => self::detailVariations($formatted),
            'variationCombinations' => $variationCombinations,
            'tags' => $item->tags->pluck('tag')->filter()->values()->all(),
            'description' => (string) ($formatted['description'] ?? ''),
            'videoUrl' => $item->video_link ?: ($item->video_full_url ?: null),
            'reviews' => $pharmacyStoreId !== null ? self::pharmacyReviews($pharmacyStoreId, (int) $item->id) : self::detailReviews($item),
            'isWishlist' => app(WishlistProvider::class)->has((int) $item->id),
            'nutritionsName' => collect($formatted['nutritions_name'] ?? [])->filter()->values()->all(),
            'allergiesName' => collect($formatted['allergies_name'] ?? [])->filter()->values()->all(),
            'seoTitle' => $formatted['meta_title'] ?? ($item->seoData?->title ?: null),
            'seoDescription' => $formatted['meta_description'] ?? ($item->seoData?->description ?: null),
            'seoImage' => $formatted['meta_image'] ?? ($item->seoData?->imageFullUrl ?: ($images->first() ?: null)),
            'seoRobots' => self::seoRobots($item->seoData?->meta_data),
            'pharmacyInfo' => $moduleType === 'pharmacy' ? self::pharmacyInfo($item) : null,
        ];

        return ItemDetailDTO::fromArray($data)->toArray();
    }

    /**
     * What the admin and vendor item pages list under "Item Information"; the storefront showed
     * only the generic name. Empty fields are left out -- unlike the panels, a customer gains
     * nothing from an N/A row. Needs `pharmacy_item_details.common_condition` and
     * `.medicine_form` loaded.
     */
    private static function pharmacyInfo(Item $item): array
    {
        $details = $item->pharmacy_item_details;
        $unitValue = trim(($details?->unit_value ?? '').' '.($item->unit_type ?? ''));

        return array_filter([
            'strength' => $details?->strength,
            'unitValue' => ($details?->unit_value ?? '') !== '' ? $unitValue : null,
            'suitableFor' => $details?->common_condition?->name,
            'medicineForm' => $details?->medicine_form?->name,
            'manufacturer' => $details?->manufacturer,
            'basicMedicine' => $details ? (bool) $details->is_basic : null,
            'prescriptionRequired' => $details ? (bool) $details->is_prescription_required : null,
        ], fn ($value) => $value !== null && $value !== '');
    }

    private static function detailVariations($formatted): array
    {
        return collect($formatted['choice_options'] ?? [])
            ->map(function ($choice) {
                $title = (string) ($choice['title'] ?? $choice['name'] ?? 'Option');
                $isColor = \str_contains(\strtolower($title), 'color');

                return [
                    'title' => $title,
                    'type' => $isColor ? 'color' : 'text',
                    'required' => true,
                    'options' => collect($choice['options'] ?? [])
                        ->map(function ($option) use ($title, $isColor) {
                            $label = (string) $option;

                            return [
                                'id' => Str::slug($title . '-' . $label),
                                'label' => $label,
                                'value' => $isColor ? $label : null,
                                'variantKey' => self::normalizeVariationValue($label),
                            ];
                        })
                        ->values()
                        ->all(),
                ];
            })
            ->filter(fn (array $choice) => $choice['options'] !== [])
            ->values()
            ->all();
    }

    private static function detailVariationCombinations($formatted, Item $item, bool $tracksStock): array
    {
        return collect($formatted['variations'] ?? [])
            ->filter(fn ($variation) => \filled($variation['type'] ?? null))
            ->mapWithKeys(function ($variation) use ($item, $tracksStock) {
                $originalPrice = (float) ($variation['price'] ?? 0);
                $pricing = ItemPricing::compute($item, $originalPrice);
                $stock = (int) ($variation['stock'] ?? 0);

                return [
                    (string) $variation['type'] => [
                        'price' => $pricing['price'],
                        'oldPrice' => $pricing['oldPrice'],
                        'discountPercent' => $pricing['discountPercent'],
                        'stock' => $stock,
                        'inStock' => !$tracksStock || $stock > 0,
                    ],
                ];
            })
            ->all();
    }

    public static function reviewRow(Review $review): array
    {
        $images = $review->attachment_full_url;

        return [
            'id' => $review->id,
            'authorName' => $review->customer?->f_name
                ? \trim(($review->customer?->f_name ?? '') . ' ' . ($review->customer?->l_name ?? ''))
                : ($review->customer?->name ?? 'Customer'),
            'avatar' => $review->customer?->image_full_url ?? null,
            'rating' => round((float) ($review->rating ?? 0), 1),
            'date' => optional($review->created_at)->format('F j, Y'),
            'text' => (string) ($review->comment ?? ''),
            'images' => $images,
            'hasReply' => \filled($review->reply),
            'reply' => (string) ($review->reply ?? ''),
            'replyAuthor' => $review->store?->name ?? null,
            'replyDate' => optional($review->replied_at ?? $review->updated_at)->format('F j, Y'),
        ];
    }

    private static function detailReviews(Item $item): array
    {
        $reviews = $item->reviews()
            ->where('status', 1)
            ->take(12)
            ->with([
                'customer' => fn ($q) => $q->withoutGlobalScope(\App\Scopes\HostScope::class),
                'store:id,name',
            ])
            ->get();

        return $reviews
            ->map(fn (Review $review) => self::reviewRow($review))
            ->values()
            ->all();
    }

    /** A medicine's headline from this store's reviews; no fallback to the catalogue's avg_rating, which no store owns. */
    private static function pharmacyRating(int $storeId, int $itemId): array
    {
        $agg = PharmacyStorefront::reviewQuery($storeId, $itemId)
            ->selectRaw('AVG(rating) as avg_rating, COUNT(*) as rating_count')
            ->first();

        return [
            'rating' => round((float) ($agg->avg_rating ?? 0), 1),
            'count'  => (int) ($agg->rating_count ?? 0),
        ];
    }

    private static function pharmacyReviews(int $storeId, int $itemId): array
    {
        return PharmacyStorefront::reviewQuery($storeId, $itemId)
            ->latest()
            ->take(12)
            ->with([
                'customer' => fn ($q) => $q->withoutGlobalScope(\App\Scopes\HostScope::class),
                'store:id,name',
            ])
            ->get()
            ->map(fn (Review $review) => self::reviewRow($review))
            ->values()
            ->all();
    }

    private static function normalizeVariationValue(string $value): string
    {
        return \preg_replace('/\s+/', '', \trim($value)) ?? '';
    }

    /**
     * Live AVG(rating)/COUNT(*) for a single item from the reviews table (all
     * reviews, matching how the admin panel counts them). Falls back to the
     * stored avg_rating/rating_count columns when the item has no reviews.
     * Public so FoodDetailsResource (the quick-view modal) can reuse it.
     */
    public static function liveRating(Item $item): array
    {
        $agg = Review::query()
            ->where('item_id', $item->id)
            ->selectRaw('AVG(rating) as avg_rating, COUNT(*) as rating_count')
            ->first();

        $count = (int) ($agg->rating_count ?? 0);

        return [
            'rating' => $count > 0
                ? round((float) $agg->avg_rating, 1)
                : round((float) ($item->avg_rating ?? 0), 1),
            'count'  => $count > 0
                ? $count
                : (int) ($item->rating_count ?? 0),
        ];
    }

    /**
     * Approved-review counts grouped by integer star bucket (5..1).
     * Returns every bucket so the drawer's bar chart renders a row
     * even for empty buckets (matching the screenshot's layout).
     *
     * Public so the food modal's `FoodDetailsResource` can reuse it.
     */
    public static function ratingDistribution(Item $item): array
    {
        return self::distributionOf(Review::query()->where('item_id', $item->id)->where('status', 1));
    }

    private static function distributionOf(Builder $reviews): array
    {
        $rows = $reviews
            ->selectRaw('ROUND(rating) as bucket, COUNT(*) as cnt')
            ->groupBy('bucket')
            ->pluck('cnt', 'bucket');

        $out = [];
        foreach ([5, 4, 3, 2, 1] as $star) {
            $out[$star] = (int) ($rows[$star] ?? 0);
        }
        return $out;
    }

    private static function seoRobots(?array $meta): ?string
    {
        if (! $meta) {
            return null;
        }

        $directives = [
            ! empty($meta['meta_index']) ? 'index' : 'noindex',
            ! empty($meta['meta_no_follow']) ? 'nofollow' : 'follow',
        ];

        foreach (['meta_no_archive' => 'noarchive', 'meta_no_snippet' => 'nosnippet', 'meta_no_image_index' => 'noimageindex'] as $key => $directive) {
            if (! empty($meta[$key])) {
                $directives[] = $directive;
            }
        }

        foreach (['max-snippet' => 'meta_max_snippet', 'max-image-preview' => 'meta_max_image_preview', 'max-video-preview' => 'meta_max_video_preview'] as $directive => $key) {
            $value = $meta[$key.'_value'] ?? null;

            if (! empty($meta[$key]) && $value !== null && $value !== '') {
                $directives[] = $directive.':'.$value;
            }
        }

        return implode(', ', $directives);
    }

    private static function productPayload(Item $item): array
    {
        app(ItemService::class)->loadProductRelations(new EloquentCollection([$item]));

        return (new ProductResource($item))->toArray(request());
    }
}
