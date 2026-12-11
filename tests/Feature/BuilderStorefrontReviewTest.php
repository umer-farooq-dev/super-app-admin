<?php

namespace Tests\Feature;

use App\Builder\CartProvider;
use App\Builder\CheckoutProvider;
use App\Builder\ItemProvider;
use App\Builder\OrderProvider;
use App\Builder\ReviewProvider;
use App\Builder\Support\PharmacyStorefront;
use App\Models\Cart;
use App\Models\DeliveryMan;
use App\Models\Item;
use App\Models\Order;
use App\Models\PharmacyItemDetails;
use App\Models\PharmacyStoreItem;
use App\Models\Review;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Builder\Contracts\CategoryProvider as CategoryProviderContract;
use Modules\Builder\Contracts\ItemProvider as ItemProviderContract;
use Modules\Builder\Http\Controllers\Storefront\SearchFilterPageController;
use Modules\Builder\Services\StorefrontContext;
use Modules\Builder\ValueObjects\StorefrontScope;
use ReflectionProperty;
use Tests\TestCase;

/**
 * A pharmacy storefront order is reviewed once, against its store; its medicines' pages show
 * that store's reviews of orders holding them. Every storefront's review drawer returns what was
 * submitted, and stops offering a review once nothing is left. Runs against the shared demo
 * database inside a transaction.
 */
class BuilderStorefrontReviewTest extends TestCase
{
    use DatabaseTransactions;

    private ?PharmacyStoreItem $listing = null;

    private ?StorefrontScope $scope = null;

    private ?User $user = null;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('s3');

        foreach (PharmacyStoreItem::withoutGlobalScopes()->where('status', 1)->with('store')->get() as $listing) {
            $store = $listing->store;
            if (! $store) {
                continue;
            }

            $scope = new StorefrontScope(
                tenantId: $store->vendor_id,
                subTenantId: $store->id,
                moduleId: $store->module_id,
                regionId: $store->zone_id,
                moduleType: 'pharmacy',
            );

            if (PharmacyStorefront::itemQuery($scope)->whereKey($listing->item_id)->exists()) {
                [$this->listing, $this->scope] = [$listing, $scope];
                break;
            }
        }

        if (! $this->listing) {
            $this->markTestSkipped('a sellable pharmacy listing must exist');
        }

        $this->listing->update(['price' => 123.45, 'discount' => 0, 'stock' => 7, 'variations' => []]);
        PharmacyItemDetails::where('item_id', $this->listing->item_id)->update(['is_prescription_required' => 0]);

        $user = $this->user = User::withoutGlobalScopes()->forceCreate([
            'f_name' => 'Storefront',
            'l_name' => 'Reviewer',
            'email' => 'builder-review-'.uniqid().'@example.com',
            'phone' => '+88017'.random_int(10000000, 99999999),
            'password' => bcrypt('secret'),
            'tenant_id' => (int) $this->scope->tenantId,
            'sub_tenant_id' => (int) $this->scope->subTenantId,
        ]);
        app(StorefrontContext::class)->setScope($this->scope);
        app(StorefrontContext::class)->setShopper($user->id, null);
        Cart::where('user_id', $user->id)->where('is_guest', 0)->where('module_id', $this->scope->moduleId)->delete();
    }

    private function deliveredPharmacyOrder(): Order
    {
        app(CartProvider::class)->add(['model' => 'Item', 'item_id' => $this->listing->item_id, 'quantity' => 1, 'price' => 123.45]);

        $result = app(CheckoutProvider::class)->placeOrder($this->scope, $this->user->id, [
            'deliveryType' => 'pickup',
            'paymentMethod' => 'cash_on_delivery',
            'contactName' => 'Storefront Reviewer',
            'contactPhone' => $this->user->phone,
            'contactEmail' => $this->user->email,
            'tip' => 0,
            'extraPackaging' => false,
            'prescriptionImages' => [],
        ]);

        $this->assertTrue($result['success'] ?? false, json_encode($result['errors'] ?? $result));
        Order::withoutGlobalScopes()->whereKey($result['orderId'])->update(['order_status' => 'delivered']);

        return Order::withoutGlobalScopes()->findOrFail($result['orderId']);
    }

    private function storeReview(Order $order, int $rating = 4, array $images = []): array
    {
        return app(ReviewProvider::class)->submitStoreReview($this->scope, (int) $order->id, $this->user->id, $rating, 'Quick and careful.', $images);
    }

    private function medicine(): Item
    {
        return Item::withoutGlobalScopes()->findOrFail($this->listing->item_id);
    }

    public function test_a_pharmacy_order_writes_one_store_review_and_no_item_rating(): void
    {
        $order = $this->deliveredPharmacyOrder();
        $before = $this->medicine();
        $storeRatingBefore = DB::table('stores')->where('id', $order->store_id)->value('rating');
        $reviews = Review::count();
        $this->assertSame(1, DB::table('order_references')->where('order_id', $order->id)->count(), 'the order has its reference row');

        $result = $this->storeReview($order, 4, [UploadedFile::fake()->image('shelf.jpg')]);

        $this->assertTrue($result['success'] ?? false, json_encode($result));
        $this->assertSame($reviews + 1, Review::count());

        $review = Review::where('order_id', $order->id)->where('user_id', $this->user->id)->sole();
        $this->assertNull($review->item_id);
        $this->assertSame((int) $order->store_id, $review->store_id);
        $this->assertSame(4, $review->rating);
        $this->assertCount(1, json_decode($review->attachment, true));

        $after = $this->medicine();
        $this->assertSame((int) $before->rating_count, (int) $after->rating_count);
        $this->assertEquals((float) $before->avg_rating, (float) $after->avg_rating);

        $this->assertSame(1, (int) DB::table('order_references')->where('order_id', $order->id)->value('is_reviewed'));
        $this->assertNotSame($storeRatingBefore, DB::table('stores')->where('id', $order->store_id)->value('rating'), 'the store rating moved');
    }

    public function test_a_second_store_review_for_the_order_is_refused(): void
    {
        $order = $this->deliveredPharmacyOrder();
        $this->assertTrue($this->storeReview($order)['success'] ?? false);
        $reviews = Review::count();

        $again = $this->storeReview($order, 2);

        $this->assertFalse($again['success'] ?? true);
        $this->assertSame($reviews, Review::count());
    }

    public function test_a_pharmacy_order_takes_no_item_review(): void
    {
        $order = $this->deliveredPharmacyOrder();
        $reviews = Review::count();

        $result = app(ReviewProvider::class)->submitItemReview($this->scope, (int) $order->id, $this->user->id, $this->listing->item_id, 5, null);

        $this->assertFalse($result['success'] ?? true);
        $this->assertSame($reviews, Review::count());
    }

    public function test_the_context_offers_one_store_card_and_returns_what_was_submitted(): void
    {
        $order = $this->deliveredPharmacyOrder();
        $provider = app(ReviewProvider::class);

        $context = $provider->reviewContext($this->scope, (int) $order->id, $this->user->id);
        $this->assertSame('store', $context['target'] ?? null);
        $this->assertCount(1, $context['items']);
        $this->assertSame('store', $context['items'][0]['kind']);
        $this->assertSame((int) $order->store_id, $context['items'][0]['id']);
        $this->assertFalse($context['items'][0]['reviewed']);

        $this->storeReview($order, 5, [UploadedFile::fake()->image('a.jpg')]);

        $card = $provider->reviewContext($this->scope, (int) $order->id, $this->user->id)['items'][0];
        $this->assertTrue($card['reviewed']);
        $this->assertSame(5, $card['rating']);
        $this->assertSame('Quick and careful.', $card['comment']);
        $this->assertCount(1, $card['images']);
    }

    public function test_the_medicine_page_shows_this_stores_reviews_of_orders_holding_it(): void
    {
        $order = $this->deliveredPharmacyOrder();
        $this->storeReview($order, 3);
        $mine = Review::where('order_id', $order->id)->where('user_id', $this->user->id)->sole();

        $otherStoreId = (int) Store::withoutGlobalScopes()->whereKeyNot($order->store_id)->value('id');
        $orderWithout = (int) DB::table('orders')
            ->whereNotIn('id', DB::table('order_details')->select('order_id')->where('item_id', $this->listing->item_id))
            ->value('id');
        $elsewhere = $this->rawReview($order->id, $otherStoreId);
        $unrelated = $this->rawReview($orderWithout, (int) $order->store_id);

        $expected = DB::table('reviews')
            ->where('store_id', $order->store_id)->whereNull('item_id')->where('status', 1)
            ->whereIn('order_id', DB::table('order_details')->select('order_id')->where('item_id', $this->listing->item_id));
        $expectedCount = (clone $expected)->count();
        $expectedAvg = round((float) (clone $expected)->avg('rating'), 1);
        $expectedThrees = (clone $expected)->where('rating', 3)->count();

        $items = app(ItemProvider::class);
        $details = $items->details($this->scope, $this->listing->item_id);
        $shown = collect($details['reviews'])->pluck('id');

        $this->assertTrue($shown->contains($mine->id) || $expectedCount > 12, 'the store review is shown');
        $this->assertFalse($shown->contains($elsewhere));
        $this->assertFalse($shown->contains($unrelated));
        $this->assertSame($expectedCount, $details['ratingCount']);
        $this->assertSame($expectedCount, $details['reviewCount']);
        $this->assertEqualsWithDelta($expectedAvg, $details['rating'], 0.001);
        $this->assertSame($expectedThrees, (int) $details['ratingDistribution'][3]);

        $viewed = $items->view($this->scope, $this->listing->item_id);
        $this->assertSame($shown->all(), collect($viewed['reviews'])->pluck('id')->all(), 'the item page reads the same reviews');
        $this->assertSame($expectedCount, $viewed['ratingCount']);

        $listed = $items->listReviews($this->scope, $this->listing->item_id, 1, 50);
        $listedIds = collect($listed['reviews'])->pluck('id');
        $this->assertSame($expectedCount, $listed['total']);
        $this->assertTrue($listedIds->contains($mine->id) || $expectedCount > 50);
        $this->assertFalse($listedIds->contains($elsewhere));
        $this->assertFalse($listedIds->contains($unrelated));
    }

    public function test_a_pharmacy_order_stops_being_reviewable_once_store_and_delivery_man_are_reviewed(): void
    {
        $dmId = DeliveryMan::withoutGlobalScopes()->value('id') ?? $this->markTestSkipped('a delivery man must exist');
        $order = $this->deliveredPharmacyOrder();
        Order::withoutGlobalScopes()->whereKey($order->id)->update(['delivery_man_id' => $dmId]);
        $orders = app(OrderProvider::class);
        $provider = app(ReviewProvider::class);

        $this->assertTrue($orders->customerOrderDetails($this->scope, $this->user->id, (int) $order->id)['reviewable']);

        $this->storeReview($order);
        $this->assertTrue($orders->customerOrderDetails($this->scope, $this->user->id, (int) $order->id)['reviewable'], 'the delivery man is still to review');

        $dm = $provider->submitDeliveryManReview($this->scope, (int) $order->id, $this->user->id, 5, 'On time.');
        $this->assertTrue($dm['success'] ?? false, json_encode($dm));

        $this->assertFalse($orders->customerOrderDetails($this->scope, $this->user->id, (int) $order->id)['reviewable']);
        $this->assertFalse($this->listedReviewable($this->scope, (int) $order->id));

        $context = $provider->reviewContext($this->scope, (int) $order->id, $this->user->id);
        $this->assertTrue($context['allReviewed']);
        $this->assertSame(5, $context['deliveryMan']['rating']);
        $this->assertSame('On time.', $context['deliveryMan']['comment']);
        $this->assertSame([], $context['deliveryMan']['images']);
    }

    public function test_a_non_pharmacy_order_returns_item_reviews_and_stops_being_reviewable(): void
    {
        [$scope, $orderId] = $this->copiedNonPharmacyOrder();
        $provider = app(ReviewProvider::class);
        $orders = app(OrderProvider::class);

        $context = $provider->reviewContext($scope, $orderId, $this->user->id);
        $this->assertArrayNotHasKey('target', $context);
        $this->assertNotEmpty($context['items']);
        $this->assertTrue($orders->customerOrderDetails($scope, $this->user->id, $orderId)['reviewable']);

        foreach ($context['items'] as $item) {
            $result = $provider->submitItemReview($scope, $orderId, $this->user->id, $item['id'], 4, 'Fresh.');
            $this->assertTrue($result['success'] ?? false, json_encode($result));
        }

        $after = $provider->reviewContext($scope, $orderId, $this->user->id);
        foreach ($after['items'] as $item) {
            $this->assertTrue($item['reviewed']);
            $this->assertSame(4, $item['rating']);
            $this->assertSame('Fresh.', $item['comment']);
            $this->assertSame([], $item['images']);
        }
        $this->assertTrue($after['allReviewed']);
        $this->assertFalse($orders->customerOrderDetails($scope, $this->user->id, $orderId)['reviewable']);
        $this->assertFalse($this->listedReviewable($scope, $orderId));
    }

    public function test_a_deleted_delivery_man_is_not_waited_for(): void
    {
        $order = $this->deliveredPharmacyOrder();
        $ghost = (int) DeliveryMan::withoutGlobalScopes()->max('id') + 100000;
        Order::withoutGlobalScopes()->whereKey($order->id)->update(['delivery_man_id' => $ghost]);
        $provider = app(ReviewProvider::class);

        $this->assertTrue($this->listedReviewable($this->scope, (int) $order->id));
        $this->storeReview($order);

        $context = $provider->reviewContext($this->scope, (int) $order->id, $this->user->id);
        $this->assertNull($context['deliveryMan']);
        $this->assertTrue($context['allReviewed']);
        $this->assertFalse(app(OrderProvider::class)->customerOrderDetails($this->scope, $this->user->id, (int) $order->id)['reviewable']);
        $this->assertFalse($this->listedReviewable($this->scope, (int) $order->id));
    }

    public function test_a_deleted_item_is_not_waited_for(): void
    {
        [$scope, $orderId, $liveItemId] = $this->copiedNonPharmacyOrder();
        $detail = (array) DB::table('order_details')->where('order_id', $orderId)->where('item_id', $liveItemId)->first();
        unset($detail['id']);
        $ghost = (int) DB::table('items')->max('id') + 100000;
        DB::table('order_details')->insert(['item_id' => $ghost] + $detail);
        $provider = app(ReviewProvider::class);

        $context = $provider->reviewContext($scope, $orderId, $this->user->id);
        $this->assertNotContains($ghost, collect($context['items'])->pluck('id')->all(), 'no card for an item that no longer exists');
        $this->assertFalse($provider->submitItemReview($scope, $orderId, $this->user->id, $ghost, 4, null)['success']);

        foreach ($context['items'] as $item) {
            $this->assertTrue($provider->submitItemReview($scope, $orderId, $this->user->id, $item['id'], 4, null)['success'] ?? false);
        }

        $this->assertTrue($provider->reviewContext($scope, $orderId, $this->user->id)['allReviewed']);
        $this->assertFalse(app(OrderProvider::class)->customerOrderDetails($scope, $this->user->id, $orderId)['reviewable']);
        $this->assertFalse($this->listedReviewable($scope, $orderId));
    }

    public function test_the_pharmacy_search_page_has_no_rating_filter_and_ignores_one(): void
    {
        $products = app(ItemProvider::class)->listing($this->scope, ['rating' => 4], 100)['products'];
        $this->assertNotNull(collect($products)->firstWhere('id', $this->listing->item_id), 'a rating param does not empty the results');

        $props = $this->searchPageProps($this->scope, ['rating' => 4]);
        $this->assertSame([], $props['filterOptions']['ratings']);
        $this->assertSame([], $props['activeFilters']['ratings']);
    }

    public function test_other_storefronts_keep_the_rating_filter(): void
    {
        $store = Store::withoutGlobalScopes()->whereHas('module', fn ($module) => $module->where('module_type', 'grocery'))->first()
            ?? $this->markTestSkipped('a grocery store must exist');
        $scope = new StorefrontScope(subTenantId: $store->id, moduleId: $store->module_id, regionId: $store->zone_id, moduleType: 'grocery');
        app(StorefrontContext::class)->setScope($scope);

        $props = $this->searchPageProps($scope, ['rating' => 4]);
        $this->assertSame([5, 4, 3, 2, 1], $props['filterOptions']['ratings']);
        $this->assertSame([4], $props['activeFilters']['ratings']);
    }

    /**
     * A delivered non-pharmacy order of the demo data, copied onto the test customer with no
     * delivery man, so its items can be reviewed without touching anyone else's order.
     *
     * @return array{0: StorefrontScope, 1: int, 2: int}
     */
    private function copiedNonPharmacyOrder(): array
    {
        $source = Order::withoutGlobalScopes()
            ->where('order_status', 'delivered')
            ->where('order_type', '!=', 'parcel')
            ->whereHas('module', fn ($module) => $module->whereIn('module_type', ['grocery', 'food', 'ecommerce']))
            ->whereHas('details', fn ($details) => $details->whereHas('item'))
            ->whereDoesntHave('details', fn ($details) => $details->whereDoesntHave('item'))
            ->with('module:id,module_type')
            ->first() ?? $this->markTestSkipped('a delivered non-pharmacy order must exist');

        $row = (array) DB::table('orders')->where('id', $source->id)->first();
        unset($row['id']);
        $orderId = DB::table('orders')->insertGetId(['user_id' => $this->user->id, 'is_guest' => 0, 'delivery_man_id' => null] + $row);
        foreach (DB::table('order_details')->where('order_id', $source->id)->get() as $detail) {
            $detail = (array) $detail;
            unset($detail['id']);
            DB::table('order_details')->insert(['order_id' => $orderId] + $detail);
        }

        $store = Store::withoutGlobalScopes()->findOrFail($source->store_id);
        $scope = new StorefrontScope(subTenantId: $store->id, moduleId: $store->module_id, regionId: $store->zone_id, moduleType: $source->module->module_type);
        app(StorefrontContext::class)->setScope($scope);

        $itemId = (int) DB::table('order_details')->where('order_id', $orderId)->where('item_id', '>', 0)->value('item_id');

        return [$scope, (int) $orderId, $itemId];
    }

    private function listedReviewable(StorefrontScope $scope, int $orderId): ?bool
    {
        $rows = app(OrderProvider::class)->customerOrderListing($scope, $this->user->id, 'previous', ['delivered'], 50, 1, 'page')->toArray();
        $row = collect($rows['data'] ?? $rows['items'] ?? [])->firstWhere('id', $orderId);
        $this->assertNotNull($row, 'the order is listed');

        return $row['reviewable'];
    }

    private function searchPageProps(StorefrontScope $scope, array $query): array
    {
        $context = app(StorefrontContext::class);
        $context->setScope($scope);
        $response = app(SearchFilterPageController::class)(
            Request::create('/search', 'GET', $query),
            $context,
            app(CategoryProviderContract::class),
            app(ItemProviderContract::class),
        );

        return (new ReflectionProperty($response, 'props'))->getValue($response);
    }

    private function rawReview(int $orderId, int $storeId): int
    {
        return (int) DB::table('reviews')->insertGetId([
            'user_id' => $this->user->id,
            'item_id' => null,
            'order_id' => $orderId,
            'store_id' => $storeId,
            'module_id' => $this->scope->moduleId,
            'rating' => 1,
            'comment' => 'Not this store or not this medicine.',
            'attachment' => '[]',
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
