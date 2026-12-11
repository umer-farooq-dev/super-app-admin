<?php

namespace App\Builder;

use App\Traits\Item\ItemRatingTrait;
use App\Models\DeliveryMan;
use App\Models\DMReview;
use App\Models\Item;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Review;
use App\Services\Item\ItemService;
use App\Services\Item\ReviewService;
use App\Services\Order\OrderService;
use App\Services\Store\StoreService;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Builder\Contracts\ReviewProvider as ReviewProviderContract;
use Modules\Builder\ValueObjects\StorefrontScope;
use App\Support\Storage\FileStorage;

class ReviewProvider implements ReviewProviderContract
{
    use ItemRatingTrait;

    /* ─── reviewContext ─────────────────────────────────────── */

    public function reviewContext(?StorefrontScope $scope, int $orderId, int $customerId): ?array
    {
        $order = $this->loadOrder($scope, $orderId, $customerId);
        if (!$order) {
            return null;
        }

        // One read of the customer's reviews on this order, keyed by item. A store review has no
        // item, so it sits under key 0.
        $reviews = Review::query()
            ->with('storage')
            ->where('user_id', $customerId)
            ->where('order_id', $orderId)
            ->get(['id', 'item_id', 'review_id', 'rating', 'comment', 'attachment'])
            ->keyBy(fn (Review $review) => (int) $review->item_id);

        $isStoreReview = self::isStoreReview($order);

        if ($isStoreReview) {
            $items = [$this->mapStoreForReview($order, $reviews->get(0))];
        } else {
            // A line whose item has since been deleted cannot be reviewed (submitItemReview
            // answers "Item not found."), so it gets no card unless it was reviewed before the
            // item went -- the same rule fullyReviewedOrderIds() applies.
            $existingItemIds = self::existingItemIds($order->details->pluck('item_id')->all());
            $itemsById = [];
            foreach ($order->details as $detail) {
                $itemId = (int) ($detail->item_id ?? 0);
                if ($itemId <= 0 || isset($itemsById[$itemId])) {
                    continue;
                }
                if (!isset($existingItemIds[$itemId]) && !$reviews->has($itemId)) {
                    continue;
                }
                $itemsById[$itemId] = $this->mapItemForReview($detail, $reviews->get($itemId));
            }
            $items = array_values($itemsById);
        }

        $deliveryMan = null;
        if ($order->delivery_man) {
            $dmReview = DMReview::query()
                ->with('storage')
                ->where('user_id', $customerId)
                ->where('order_id', $orderId)
                ->where('delivery_man_id', $order->delivery_man->id)
                ->first();
            $deliveryMan = $this->mapDeliveryManForReview($order->delivery_man, $dmReview);
        }

        $context = [
            'orderId'     => (int) $order->id,
            'items'       => $items,
            'deliveryMan' => $deliveryMan,
            'allReviewed' => in_array((int) $order->id, self::fullyReviewedOrderIds(collect([$order]), $customerId), true),
        ];

        // Tells the drawer to post the review without an item and label it as the store's.
        if ($isStoreReview) {
            $context['target'] = 'store';
        }

        return $context;
    }

    /**
     * The ids of the given orders the customer has nothing left to review on.
     *
     * The one definition of "fully reviewed", shared by the review drawer and by the order list
     * and details pages that decide whether to offer "Give Review" or "View Review". An order is
     * done when its review target is covered -- the store review for a pharmacy order, every
     * distinct item otherwise -- and, when a delivery man was assigned, his review too. An order
     * whose lines are all campaign items has no item to review, so it is done once the delivery
     * man is.
     *
     * Only what can still be reviewed is expected: an item or a delivery man deleted since the
     * order cannot be (the submit paths refuse them, the drawer shows no card for them), so
     * expecting a review of either would leave the order offering "Give Review" for good. Five
     * queries however many orders are passed.
     *
     * @param  Collection<int, Order>  $orders
     * @return array<int, int>
     */
    public static function fullyReviewedOrderIds(Collection $orders, int $customerId): array
    {
        $orders = $orders->filter(fn ($order) => $order instanceof Order)->values();
        if ($orders->isEmpty()) {
            return [];
        }

        (new EloquentCollection($orders->all()))->loadMissing('module:id,module_type');
        $orderIds = $orders->map(fn (Order $order) => (int) $order->id)->all();

        $itemIdsByOrder = OrderDetail::query()
            ->whereIn('order_id', $orderIds)
            ->where('item_id', '>', 0)
            ->get(['order_id', 'item_id'])
            ->groupBy('order_id')
            ->map(fn ($rows) => $rows->map(fn ($row) => (int) $row->item_id)->unique()->values()->all());

        $existingItemIds = self::existingItemIds($itemIdsByOrder->flatten()->all());

        // The same lookup as the order's delivery_man relation, which the drawer and
        // submitDeliveryManReview read, so all three agree on whether he still exists.
        $existingDeliveryManIds = DeliveryMan::query()
            ->whereIn('id', $orders->pluck('delivery_man_id')->filter()->unique()->values()->all())
            ->pluck('id')
            ->mapWithKeys(fn ($id) => [(int) $id => true])
            ->all();

        $reviewedByOrder = Review::query()
            ->where('user_id', $customerId)
            ->whereIn('order_id', $orderIds)
            ->get(['order_id', 'item_id'])
            ->groupBy('order_id')
            ->map(fn ($rows) => $rows->map(fn ($row) => (int) $row->item_id)->all());

        $dmReviewed = DMReview::query()
            ->where('user_id', $customerId)
            ->whereIn('order_id', $orderIds)
            ->get(['order_id', 'delivery_man_id'])
            ->mapWithKeys(fn ($row) => [$row->order_id . ':' . $row->delivery_man_id => true])
            ->all();

        return $orders
            ->filter(function (Order $order) use ($itemIdsByOrder, $existingItemIds, $existingDeliveryManIds, $reviewedByOrder, $dmReviewed) {
                $orderId = (int) $order->id;
                $reviewed = $reviewedByOrder->get($orderId, []);
                $reviewable = array_filter($itemIdsByOrder->get($orderId, []), fn (int $itemId) => isset($existingItemIds[$itemId]));

                $targetDone = self::isStoreReview($order)
                    ? in_array(0, $reviewed, true)
                    : array_diff($reviewable, $reviewed) === [];

                $deliveryManId = (int) $order->delivery_man_id;
                $deliveryManDone = ! isset($existingDeliveryManIds[$deliveryManId])
                    || isset($dmReviewed[$orderId . ':' . $deliveryManId]);

                return $targetDone && $deliveryManDone;
            })
            ->map(fn (Order $order) => (int) $order->id)
            ->values()
            ->all();
    }

    /* ─── submitItemReview ──────────────────────────────────── */

    public function submitItemReview(
        ?StorefrontScope $scope,
        int $orderId,
        int $customerId,
        int $itemId,
        int $rating,
        ?string $comment,
        array $imageFiles = [],
    ): array {
        if ($rating < 1 || $rating > 5) {
            return ['success' => false, 'error' => 'Rating must be between 1 and 5.'];
        }

        $order = $this->loadOrder($scope, $orderId, $customerId);
        if (!$order) {
            return ['success' => false, 'error' => 'Order not found.'];
        }

        // A pharmacy order carries one store review and no per-medicine ones; letting this path
        // through would rate a shared catalogue row on behalf of one store.
        if (self::isStoreReview($order)) {
            return ['success' => false, 'error' => __('This order is reviewed as a store.')];
        }

        $existing = Review::query()
            ->where('item_id', $itemId)
            ->where('user_id', $customerId)
            ->where('order_id', $orderId)
            ->exists();
        if ($existing) {
            return ['success' => false, 'error' => 'You have already reviewed this item.'];
        }

        $orderItemIds = $order->details->pluck('item_id')->map(fn ($v) => (int) $v)->all();
        if (!in_array($itemId, $orderItemIds, true)) {
            return ['success' => false, 'error' => 'This item is not part of the order.'];
        }

        $item = Item::query()->find($itemId);
        if (!$item) {
            return ['success' => false, 'error' => 'Item not found.'];
        }

        $attachmentPaths = $this->uploadAttachments($imageFiles, 'item review');

        try {
            $reviewId = DB::transaction(function () use ($order, $item, $customerId, $itemId, $orderId, $rating, $comment, $attachmentPaths) {
                $review = new Review();
                $review->user_id     = $customerId;
                $review->item_id     = $itemId;
                $review->order_id    = $orderId;
                $review->module_id   = $order->module_id;
                $review->store_id    = $order->store_id;
                $review->comment     = $comment !== null && $comment !== '' ? $comment : null;
                $review->rating      = $rating;
                $review->attachment  = json_encode($attachmentPaths);
                $review->save();

                if ($order->OrderReference) {
                    $order->OrderReference->update(['is_reviewed' => 1]);
                }

                if ($item->store) {
                    $item->store->rating = app(StoreService::class)->updateRating(
                        $item->store->rating,
                        (int) $rating,
                    );
                    $item->store->save();
                }

                $item->rating     = self::updateRatingHistogram($item->rating, (int) $rating);
                $item->avg_rating = self::averageRating(json_decode($item->rating, true));
                $item->save();
                $item->increment('rating_count');

                return (string) ($review->review_id ?? '');
            });
        } catch (\Throwable $e) {
            Log::warning('Item review submit failed', [
                'order_id' => $orderId,
                'item_id'  => $itemId,
                'error'    => $e->getMessage(),
            ]);
            return ['success' => false, 'error' => 'Could not submit the review. Please try again.'];
        }

        return [
            'success'  => true,
            'message'  => 'Thanks for the review!',
            'reviewId' => $reviewId,
        ];
    }

    /* ─── submitStoreReview ─────────────────────────────────── */

    public function submitStoreReview(
        ?StorefrontScope $scope,
        int $orderId,
        int $customerId,
        int $rating,
        ?string $comment,
        array $imageFiles = [],
    ): array {
        if ($rating < 1 || $rating > 5) {
            return ['success' => false, 'error' => 'Rating must be between 1 and 5.'];
        }

        $order = $this->loadOrder($scope, $orderId, $customerId);
        if (!$order) {
            return ['success' => false, 'error' => 'Order not found.'];
        }
        if (!self::isStoreReview($order)) {
            return ['success' => false, 'error' => __('This order is reviewed item by item.')];
        }

        $alreadyReviewed = ['success' => false, 'error' => __('You have already reviewed this store for this order.')];

        // reviews has no unique key on (order, user, item), so two quick submits could both pass
        // the existence check. The lock serialises them; the check inside the transaction stays
        // the backstop for a cache driver whose locks do not reach across processes.
        $lock = Cache::lock("storefront-store-review-{$orderId}", 10);
        if (!$lock->get()) {
            return $alreadyReviewed;
        }

        try {
            // The customer app's store-review sequence (Api\V1\Common\Item\ReviewController::store),
            // so a storefront review lands exactly as an app one does: the store's rating moves,
            // no medicine's does.
            $review = DB::transaction(function () use ($order, $customerId, $orderId, $rating, $comment, $imageFiles) {
                $reviewService = app(ReviewService::class);
                if ($reviewService->alreadyReviewed(null, $customerId, $orderId)) {
                    return null;
                }

                $moduleId = app(OrderService::class)->markReviewed($orderId);

                $review = $reviewService->create([
                    'user_id'    => $customerId,
                    'item_id'    => null,
                    'order_id'   => $orderId,
                    'module_id'  => $moduleId ?? $order->module_id,
                    'comment'    => $comment !== null && $comment !== '' ? $comment : null,
                    'rating'     => $rating,
                    'attachment' => array_values(array_filter($imageFiles)),
                ]);

                app(ItemService::class)->applyReviewRating(itemId: null, storeId: $review->store_id, rating: $rating);

                return $review;
            });
        } catch (\Throwable $e) {
            Log::warning('Store review submit failed', [
                'order_id' => $orderId,
                'store_id' => $order->store_id,
                'error'    => $e->getMessage(),
            ]);
            return ['success' => false, 'error' => 'Could not submit the review. Please try again.'];
        } finally {
            $lock->release();
        }

        if ($review === null) {
            return $alreadyReviewed;
        }

        return [
            'success'  => true,
            'message'  => 'Thanks for the review!',
            'reviewId' => (string) ($review->review_id ?? ''),
        ];
    }

    /* ─── submitDeliveryManReview ───────────────────────────── */

    public function submitDeliveryManReview(
        ?StorefrontScope $scope,
        int $orderId,
        int $customerId,
        int $rating,
        string $comment,
        array $imageFiles = [],
    ): array {
        if ($rating < 1 || $rating > 5) {
            return ['success' => false, 'error' => 'Rating must be between 1 and 5.'];
        }
        $comment = trim($comment);
        if ($comment === '') {
            return ['success' => false, 'error' => 'Please share your opinion before submitting.'];
        }

        $order = $this->loadOrder($scope, $orderId, $customerId);
        if (!$order) {
            return ['success' => false, 'error' => 'Order not found.'];
        }
        if (!$order->delivery_man_id || !$order->delivery_man) {
            return ['success' => false, 'error' => 'No delivery partner is assigned to this order.'];
        }

        $deliveryManId = (int) $order->delivery_man_id;

        $existing = DMReview::query()
            ->where('delivery_man_id', $deliveryManId)
            ->where('user_id', $customerId)
            ->where('order_id', $orderId)
            ->exists();
        if ($existing) {
            return ['success' => false, 'error' => 'You have already reviewed this delivery partner.'];
        }

        $attachmentPaths = $this->uploadAttachments($imageFiles, 'dm review');

        try {
            DB::transaction(function () use ($customerId, $deliveryManId, $orderId, $rating, $comment, $attachmentPaths) {
                $review = new DMReview();
                $review->user_id         = $customerId;
                $review->delivery_man_id = $deliveryManId;
                $review->order_id        = $orderId;
                $review->comment         = $comment;
                $review->rating          = $rating;
                $review->attachment      = json_encode($attachmentPaths);
                $review->save();
            });
        } catch (\Throwable $e) {
            Log::warning('DM review submit failed', [
                'order_id'        => $orderId,
                'delivery_man_id' => $deliveryManId,
                'error'           => $e->getMessage(),
            ]);
            return ['success' => false, 'error' => 'Could not submit the review. Please try again.'];
        }

        return ['success' => true, 'message' => 'Thanks for the review!'];
    }

    /* ─── helpers ───────────────────────────────────────────── */

    private function loadOrder(?StorefrontScope $scope, int $orderId, int $customerId): ?Order
    {
        return Order::query()
            ->with(['details', 'delivery_man', 'OrderReference', 'module:id,module_type', 'store:id,name,logo'])
            ->where('id', $orderId)
            ->where('user_id', $customerId)
            ->where('is_guest', 0)
            ->where('order_status', 'delivered')
            ->when(
                $scope?->subTenantId !== null,
                fn ($q) => $q->where('store_id', $scope->subTenantId),
            )
            ->first();
    }

    /**
     * Which of these item ids still exist, as a lookup set. The same query submitItemReview()
     * runs per item, so the drawer, the "fully reviewed" rule and the submit path agree.
     *
     * @return array<int, true>
     */
    private static function existingItemIds(array $itemIds): array
    {
        $itemIds = array_values(array_unique(array_filter(array_map('intval', $itemIds), fn (int $id) => $id > 0)));
        if ($itemIds === []) {
            return [];
        }

        return Item::query()
            ->whereIn('id', $itemIds)
            ->pluck('id')
            ->mapWithKeys(fn ($id) => [(int) $id => true])
            ->all();
    }

    /**
     * Whether the order is reviewed as a whole, against its store, rather than item by item.
     * Pharmacy orders are -- the same rule the customer app applies in ReviewStoreRequest.
     */
    private static function isStoreReview(Order $order): bool
    {
        return $order->module?->module_type === 'pharmacy';
    }

    /** The single card a store-reviewed order shows, shaped like an item card so the drawer reuses it. */
    private function mapStoreForReview(Order $order, ?Review $review): array
    {
        $logo = null;
        try {
            $logo = $order->store?->logo_full_url ?: null;
        } catch (\Throwable) {
            $logo = null;
        }

        return [
            'id'        => (int) $order->store_id,
            'kind'      => 'store',
            'name'      => (string) ($order->store?->name ?? 'Store'),
            'image'     => $logo,
            'qty'       => 0,
            'unitPrice' => 0,
            'reviewed'  => $review !== null,
            'reviewId'  => $review?->review_id,
        ] + $this->reviewFields($review);
    }

    /** What the customer submitted, for the drawer's read-only "Review done" view. */
    private function reviewFields(Review|DMReview|null $review): array
    {
        if ($review === null) {
            return [];
        }

        return [
            'rating'  => (int) $review->rating,
            'comment' => $review->comment !== null && $review->comment !== '' ? (string) $review->comment : null,
            'images'  => $review->attachment_full_url,
        ];
    }

    private function mapItemForReview($detail, ?Review $review): array
    {
        $itemId = (int) ($detail->item_id ?? 0);
        $snapshot = is_string($detail->item_details ?? null)
            ? (json_decode($detail->item_details, true) ?: [])
            : (is_array($detail->item_details ?? null) ? $detail->item_details : []);

        $name = $snapshot['name'] ?? ($detail->item->name ?? 'Item');
        $image = null;
        try {
            $image = $detail->item->image_full_url ?? ($snapshot['image_full_url'] ?? null);
        } catch (\Throwable) {
            $image = $snapshot['image_full_url'] ?? null;
        }

        return [
            'id'        => $itemId,
            'name'      => (string) $name,
            'image'     => $image ?: null,
            'qty'       => (int) ($detail->quantity ?? 0),
            'unitPrice' => (float) ($detail->price ?? 0),
            'reviewed'  => $review !== null,
            'reviewId'  => $review?->review_id,
        ] + $this->reviewFields($review);
    }

    private function mapDeliveryManForReview(DeliveryMan $dm, ?DMReview $review): array
    {
        $ratingRow = $dm->relationLoaded('rating')
            ? $dm->getRelation('rating')->first()
            : $dm->rating()->first();
        $average = (float) ($ratingRow->average ?? 0);
        $count   = (int)   ($ratingRow->rating_count ?? 0);

        $name = trim(((string) ($dm->f_name ?? '')) . ' ' . ((string) ($dm->l_name ?? '')));
        if ($name === '') $name = 'Delivery Partner';

        return [
            'id'          => (int) $dm->id,
            'name'        => $name,
            'image'       => $this->safeImage($dm),
            'avgRating'   => round($average, 1),
            'ratingCount' => $count,
            'reviewed'    => $review !== null,
        ] + $this->reviewFields($review);
    }

    private function safeImage($model): ?string
    {
        try {
            return $model->image_full_url ?: null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function uploadAttachments(array $imageFiles, string $logContext): array
    {
        $paths = [];
        foreach ($imageFiles as $file) {
            if (!$file) continue;
            try {
                $name = FileStorage::upload('review/', $file);
                $paths[] = $name;
            } catch (\Throwable $e) {
                Log::warning("{$logContext} attachment upload failed", [
                    'file_name' => method_exists($file, 'getClientOriginalName') ? $file->getClientOriginalName() : null,
                    'error'     => $e->getMessage(),
                ]);
            }
        }
        return $paths;
    }
}
