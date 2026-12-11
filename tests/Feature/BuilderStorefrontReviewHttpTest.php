<?php

namespace Tests\Feature;

use App\Builder\CartProvider;
use App\Builder\CheckoutProvider;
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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Modules\Builder\Services\StorefrontContext;
use Modules\Builder\ValueObjects\StorefrontScope;
use Tests\TestCase;

/**
 * The storefront review routes end to end: a pharmacy order's store review over HTTP, the
 * validation limits, who may not review, the non-pharmacy item path, and the JSON the drawer
 * reads. Runs against the shared demo database inside a transaction.
 */
class BuilderStorefrontReviewHttpTest extends TestCase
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

        // Storefront routes are registered at boot only for hosts other than app.host_domain, so
        // the test host gets none; register the module's routes on this test's own application.
        // Each test boots a fresh application, so they do not leak into other tests.
        if (! Route::has('storefront.order.review.item')) {
            Route::middleware('web')->namespace('Modules\Builder\Http\Controllers')->group(module_path('Builder', '/routes/web.php'));
            app('router')->getRoutes()->refreshNameLookups();
        }

        foreach (PharmacyStoreItem::withoutGlobalScopes()->where('status', 1)->with('store')->get() as $listing) {
            $store = $listing->store;
            if (! $store) {
                continue;
            }
            $scope = new StorefrontScope(tenantId: $store->vendor_id, subTenantId: $store->id, moduleId: $store->module_id, regionId: $store->zone_id, moduleType: 'pharmacy');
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
        $this->user = $this->makeUser((int) $this->scope->tenantId, (int) $this->scope->subTenantId);
        app(StorefrontContext::class)->setScope($this->scope);
        app(StorefrontContext::class)->setShopper($this->user->id, null);
    }

    private function makeUser(int $tenant, int $sub): User
    {
        return User::withoutGlobalScopes()->forceCreate([
            'f_name' => 'Storefront', 'l_name' => 'Reviewer',
            'email' => 'builder-review-http-'.uniqid().'@example.com',
            'phone' => '+88019'.random_int(10000000, 99999999),
            'password' => bcrypt('secret'),
            'tenant_id' => $tenant, 'sub_tenant_id' => $sub,
        ]);
    }

    private function placedPharmacyOrder(string $status = 'delivered'): Order
    {
        Cart::where('user_id', $this->user->id)->where('is_guest', 0)->delete();
        app(StorefrontContext::class)->setScope($this->scope);
        app(StorefrontContext::class)->setShopper($this->user->id, null);
        app(CartProvider::class)->add(['model' => 'Item', 'item_id' => $this->listing->item_id, 'quantity' => 1, 'price' => 123.45]);
        $result = app(CheckoutProvider::class)->placeOrder($this->scope, $this->user->id, [
            'deliveryType' => 'pickup', 'paymentMethod' => 'cash_on_delivery',
            'contactName' => 'Storefront Reviewer', 'contactPhone' => $this->user->phone, 'contactEmail' => $this->user->email,
            'tip' => 0, 'extraPackaging' => false, 'prescriptionImages' => [],
        ]);
        $this->assertTrue($result['success'] ?? false, json_encode($result));
        Order::withoutGlobalScopes()->whereKey($result['orderId'])->update(['order_status' => $status]);
        return Order::withoutGlobalScopes()->findOrFail($result['orderId']);
    }

    private function url(Order|int $order, int $storeId): string
    {
        $id = $order instanceof Order ? $order->id : $order;
        return "/order/{$id}/review/item?store_id={$storeId}";
    }

    private function reviewsFor(int $orderId): int
    {
        return Review::withoutGlobalScopes()->where('order_id', $orderId)->count();
    }

    public function test_http_pharmacy_store_review_without_item_id_with_image(): void
    {
        $order = $this->placedPharmacyOrder();
        $storeBefore = DB::table('stores')->where('id', $order->store_id)->value('rating');
        $itemBefore = DB::table('items')->where('id', $this->listing->item_id)->first(['rating', 'avg_rating', 'rating_count']);

        // The order observer creates the order_references row on create.
        $this->assertSame(1, DB::table('order_references')->where('order_id', $order->id)->count(), 'order_references row exists');
        $this->assertSame(0, (int) DB::table('order_references')->where('order_id', $order->id)->value('is_reviewed'));

        $response = $this->actingAs($this->user, 'customer')
            ->from('/profile')
            ->post($this->url($order, (int) $order->store_id), [
                'rating' => 5,
                'comment' => 'Fast and friendly.',
                'attachment' => [UploadedFile::fake()->image('one.jpg')],
            ]);

        $response->assertRedirect('/profile');
        $response->assertSessionHasNoErrors();
        $this->assertSame('Thanks for the review!', session('flash')['success'] ?? json_encode(session('flash')));

        $rows = Review::withoutGlobalScopes()->where('order_id', $order->id)->get();
        $this->assertCount(1, $rows);
        $this->assertNull($rows[0]->item_id);
        $this->assertSame((int) $order->store_id, (int) $rows[0]->store_id);
        $this->assertSame(5, (int) $rows[0]->rating);
        $this->assertSame('Fast and friendly.', $rows[0]->comment);
        $this->assertCount(1, json_decode($rows[0]->attachment, true));
        $this->assertSame(1, (int) DB::table('order_references')->where('order_id', $order->id)->value('is_reviewed'));

        $storeAfter = DB::table('stores')->where('id', $order->store_id)->value('rating');
        $this->assertNotSame($storeBefore, $storeAfter, 'store rating histogram updated');
        $itemAfter = DB::table('items')->where('id', $this->listing->item_id)->first(['rating', 'avg_rating', 'rating_count']);
        $this->assertEquals($itemBefore, $itemAfter, 'medicine rating untouched');

        // second HTTP submit refused, delta 0
        $again = $this->actingAs($this->user, 'customer')->from('/profile')
            ->post($this->url($order, (int) $order->store_id), ['rating' => 1]);
        $again->assertRedirect('/profile');
        $this->assertArrayHasKey('error', session('flash') ?? []);
        $this->assertSame(1, $this->reviewsFor($order->id));
    }

    public function test_http_validation_edges_write_nothing(): void
    {
        $order = $this->placedPharmacyOrder();
        $url = $this->url($order, (int) $order->store_id);
        $cases = [
            'comment' => ['rating' => 4, 'comment' => str_repeat('x', 2001)],
            'attachment' => ['rating' => 4, 'attachment' => array_map(fn ($i) => UploadedFile::fake()->image("p{$i}.jpg"), range(1, 6))],
            'rating0' => ['rating' => 0],
            'rating6' => ['rating' => 6],
            'ratingMissing' => ['comment' => 'no rating'],
        ];
        foreach ($cases as $label => $payload) {
            $field = str_starts_with($label, 'rating') ? 'rating' : $label;
            $this->actingAs($this->user, 'customer')->from('/profile')->post($url, $payload)
                ->assertSessionHasErrors($field);
            $this->assertSame(0, $this->reviewsFor($order->id), "{$label} wrote nothing");
        }

        // boundaries accepted: comment 2000, 5 images
        $this->actingAs($this->user, 'customer')->from('/profile')->post($url, [
            'rating' => 1, 'comment' => str_repeat('y', 2000),
            'attachment' => array_map(fn ($i) => UploadedFile::fake()->image("q{$i}.jpg"), range(1, 5)),
        ])->assertSessionHasNoErrors();
        $row = Review::withoutGlobalScopes()->where('order_id', $order->id)->sole();
        $this->assertSame(2000, strlen($row->comment));
        $this->assertCount(5, json_decode($row->attachment, true));
    }

    public function test_guest_undelivered_foreign_and_other_customer_are_refused(): void
    {
        $provider = app(ReviewProvider::class);

        $undelivered = $this->placedPharmacyOrder('confirmed');
        $this->assertFalse($provider->submitStoreReview($this->scope, $undelivered->id, $this->user->id, 5, null)['success']);
        $this->assertSame(0, $this->reviewsFor($undelivered->id));

        $guest = $this->placedPharmacyOrder();
        Order::withoutGlobalScopes()->whereKey($guest->id)->update(['is_guest' => 1]);
        $this->assertFalse($provider->submitStoreReview($this->scope, $guest->id, $this->user->id, 5, null)['success']);
        $this->assertSame(0, $this->reviewsFor($guest->id));

        $order = $this->placedPharmacyOrder();
        $otherStore = Store::withoutGlobalScopes()->whereKeyNot($order->store_id)->first();
        $otherScope = new StorefrontScope(tenantId: $otherStore->vendor_id, subTenantId: $otherStore->id, moduleId: $otherStore->module_id, regionId: $otherStore->zone_id, moduleType: 'pharmacy');
        $this->assertFalse($provider->submitStoreReview($otherScope, $order->id, $this->user->id, 5, null)['success']);
        $stranger = $this->makeUser((int) $this->scope->tenantId, (int) $this->scope->subTenantId);
        $this->assertFalse($provider->submitStoreReview($this->scope, $order->id, $stranger->id, 5, null)['success']);
        $this->assertSame(0, $this->reviewsFor($order->id));

        // and over HTTP, another store's storefront cannot review it
        $this->actingAs($this->user, 'customer')->from('/profile')
            ->post($this->url($order, (int) $otherStore->id), ['rating' => 5]);
        $this->assertSame(0, $this->reviewsFor($order->id));
    }

    public function test_http_non_pharmacy_requires_item_id_and_item_review_works(): void
    {
        $source = Order::withoutGlobalScopes()
            ->where('order_status', 'delivered')->where('order_type', '!=', 'parcel')
            ->whereHas('module', fn ($m) => $m->whereIn('module_type', ['grocery', 'ecommerce']))
            ->whereHas('details', fn ($d) => $d->whereHas('item'))
            ->with('module:id,module_type')->first() ?? $this->markTestSkipped('a delivered grocery or ecommerce order must exist');
        $store = Store::withoutGlobalScopes()->findOrFail($source->store_id);
        $user = $this->makeUser((int) $store->vendor_id, (int) $store->id);

        $row = (array) DB::table('orders')->where('id', $source->id)->first();
        unset($row['id']);
        $orderId = DB::table('orders')->insertGetId(['user_id' => $user->id, 'is_guest' => 0, 'delivery_man_id' => null] + $row);
        foreach (DB::table('order_details')->where('order_id', $source->id)->get() as $detail) {
            $detail = (array) $detail;
            unset($detail['id']);
            DB::table('order_details')->insert(['order_id' => $orderId] + $detail);
        }
        $itemId = (int) DB::table('order_details')->where('order_id', $orderId)->where('item_id', '>', 0)->value('item_id');
        $itemBefore = DB::table('items')->where('id', $itemId)->value('rating_count');

        $this->actingAs($user, 'customer')->from('/profile')
            ->post("/order/{$orderId}/review/item?store_id={$store->id}", ['rating' => 4])
            ->assertSessionHasErrors('item_id');
        $this->assertSame(0, $this->reviewsFor($orderId));

        $this->actingAs($user, 'customer')->from('/profile')
            ->post("/order/{$orderId}/review/item?store_id={$store->id}", ['rating' => 4, 'item_id' => $itemId, 'comment' => 'ok', 'attachment' => [UploadedFile::fake()->image('g.jpg')]])
            ->assertSessionHasNoErrors();
        $this->assertSame('Thanks for the review!', session('flash')['success'] ?? json_encode(session('flash')));
        $review = Review::withoutGlobalScopes()->where('order_id', $orderId)->sole();
        $this->assertSame($itemId, (int) $review->item_id);
        $this->assertSame((int) $itemBefore + 1, (int) DB::table('items')->where('id', $itemId)->value('rating_count'));

        // store review path refuses a non-pharmacy order
        $scope = new StorefrontScope(tenantId: $store->vendor_id, subTenantId: $store->id, moduleId: $store->module_id, regionId: $store->zone_id, moduleType: $source->module->module_type);
        $this->assertFalse(app(ReviewProvider::class)->submitStoreReview($scope, $orderId, $user->id, 5, null)['success']);
        $this->assertSame(1, $this->reviewsFor($orderId));
    }

    public function test_http_review_context_and_item_reviews_endpoint(): void
    {
        $order = $this->placedPharmacyOrder();
        $ctx = $this->actingAs($this->user, 'customer')->getJson("/order/{$order->id}/review-context?store_id={$order->store_id}");
        $ctx->assertOk()->assertJsonPath('target', 'store')->assertJsonCount(1, 'items')->assertJsonPath('items.0.kind', 'store');

        $this->actingAs($this->user, 'customer')->from('/profile')->post($this->url($order, (int) $order->store_id), ['rating' => 3, 'comment' => 'fine']);
        $ctx = $this->actingAs($this->user, 'customer')->getJson("/order/{$order->id}/review-context?store_id={$order->store_id}");
        $ctx->assertOk()->assertJsonPath('items.0.reviewed', true)->assertJsonPath('items.0.rating', 3)->assertJsonPath('items.0.comment', 'fine')->assertJsonPath('allReviewed', true);

        $list = $this->getJson("/items/{$this->listing->item_id}/reviews?store_id={$order->store_id}&per_page=50");
        $list->assertOk();
        $mine = Review::withoutGlobalScopes()->where('order_id', $order->id)->value('id');
        $this->assertContains($mine, collect($list->json('reviews'))->pluck('id')->all());
    }

    public function test_a_deleted_delivery_man_does_not_leave_the_order_reviewable(): void
    {
        $order = $this->placedPharmacyOrder();
        $ghostDm = (int) DeliveryMan::withoutGlobalScopes()->max('id') + 100000;
        Order::withoutGlobalScopes()->whereKey($order->id)->update(['delivery_man_id' => $ghostDm]);

        $provider = app(ReviewProvider::class);
        $this->assertTrue($provider->submitStoreReview($this->scope, $order->id, $this->user->id, 5, null)['success']);

        $context = $provider->reviewContext($this->scope, $order->id, $this->user->id);
        $this->assertNull($context['deliveryMan'], 'no DM card for a deleted DM');
        $this->assertTrue($context['items'][0]['reviewed']);

        $dm = $provider->submitDeliveryManReview($this->scope, $order->id, $this->user->id, 5, 'x');
        $this->assertFalse($dm['success'] ?? true, 'deleted DM cannot be reviewed');

        $details = app(OrderProvider::class)->customerOrderDetails($this->scope, $this->user->id, $order->id);
        $this->assertTrue($context['allReviewed'], 'nothing left that can be reviewed');
        $this->assertFalse($details['reviewable'], 'the order offers View Review, not Give Review');
    }

    public function test_delivery_man_card_shape_same_for_pharmacy_and_other_modules(): void
    {
        $dmId = DeliveryMan::withoutGlobalScopes()->value('id') ?? $this->markTestSkipped('a delivery man must exist');
        $order = $this->placedPharmacyOrder();
        Order::withoutGlobalScopes()->whereKey($order->id)->update(['delivery_man_id' => $dmId]);
        $ctx = app(ReviewProvider::class)->reviewContext($this->scope, $order->id, $this->user->id);
        $this->assertSame(['id', 'name', 'image', 'avgRating', 'ratingCount', 'reviewed'], array_keys($ctx['deliveryMan']));
    }
}
