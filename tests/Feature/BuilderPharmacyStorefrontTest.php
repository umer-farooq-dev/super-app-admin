<?php

namespace Tests\Feature;

use App\Builder\CartProvider;
use App\Builder\CategoryProvider;
use App\Builder\CheckoutProvider;
use App\Builder\ItemProvider;
use App\Builder\Support\PharmacyStorefront;
use App\Models\Cart;
use App\Models\Item;
use App\Models\Order;
use App\Models\PharmacyItemDetails;
use App\Models\PharmacyStoreItem;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Builder\Services\StorefrontContext;
use Modules\Builder\ValueObjects\StorefrontScope;
use ReflectionMethod;
use Tests\TestCase;

/**
 * A pharmacy storefront lists the medicines its store has an active listing for, at the
 * listing's price, and carries them through cart and checkout. Runs against the shared demo
 * database inside a transaction.
 */
class BuilderPharmacyStorefrontTest extends TestCase
{
    use DatabaseTransactions;

    private ?PharmacyStoreItem $listing = null;

    private ?StorefrontScope $scope = null;

    private ?User $user = null;

    protected function setUp(): void
    {
        parent::setUp();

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

        // A storefront's customers are its own (HostScope: tenant = vendor, sub-tenant = store),
        // so the shopper is created for this store rather than borrowed from the platform.
        $user = $this->user = User::withoutGlobalScopes()->forceCreate([
            'f_name' => 'Storefront',
            'l_name' => 'Shopper',
            'email' => 'builder-pharmacy-'.uniqid().'@example.com',
            'phone' => '+88017'.random_int(10000000, 99999999),
            'password' => bcrypt('secret'),
            'tenant_id' => (int) $this->scope->tenantId,
            'sub_tenant_id' => (int) $this->scope->subTenantId,
        ]);
        app(StorefrontContext::class)->setScope($this->scope);
        app(StorefrontContext::class)->setShopper($user->id, null);
        Cart::where('user_id', $user->id)->where('is_guest', 0)->where('module_id', $this->scope->moduleId)->delete();
    }

    private function card(array $products): ?array
    {
        return collect($products)->firstWhere('id', $this->listing->item_id);
    }

    public function test_the_listing_shows_the_medicine_at_this_stores_price(): void
    {
        $card = $this->card(app(ItemProvider::class)->listing($this->scope, [], 100)['products']);

        $this->assertNotNull($card, 'the store\'s medicine is listed');
        $this->assertEqualsWithDelta(123.45, $card['price'], 0.001);
        $this->assertSame(7, $card['stock']);
    }

    public function test_the_price_filter_and_range_read_the_listing(): void
    {
        $items = app(ItemProvider::class);

        $this->assertNotNull($this->card($items->listing($this->scope, ['priceMin' => 123, 'priceMax' => 124], 100)['products']));
        $this->assertNull($this->card($items->listing($this->scope, ['priceMax' => 100], 100)['products']));

        $range = $items->priceRange($this->scope);
        $this->assertLessThanOrEqual(123, $range['min']);
        $this->assertGreaterThanOrEqual(124, $range['max']);
    }

    public function test_search_details_and_categories_find_the_medicine(): void
    {
        $items = app(ItemProvider::class);
        $name = (string) Item::withoutGlobalScopes()->whereKey($this->listing->item_id)->value('name');

        $this->assertNotNull($this->card($items->search($this->scope, $name, 50)));
        $this->assertNotNull($items->details($this->scope, $this->listing->item_id));

        $counted = collect(app(CategoryProvider::class)->forScope($this->scope))->sum('itemCount');
        $this->assertGreaterThan(0, $counted);
    }

    public function test_a_medicine_is_added_to_the_cart_at_this_store(): void
    {
        $cart = app(CartProvider::class)->add(['model' => 'Item', 'item_id' => $this->listing->item_id, 'quantity' => 2, 'price' => 246.9]);

        $line = collect($cart['items'])->firstWhere('item_id', $this->listing->item_id);
        $this->assertNotNull($line, 'the cart shows the line');
        $this->assertSame(7, $line['stock']);
        $this->assertSame($this->listing->store_id, (int) Cart::find($line['id'])->store_id);
    }

    public function test_a_medicine_this_store_does_not_list_is_refused(): void
    {
        $unlisted = Item::storelessQuery()
            ->where('module_id', $this->scope->moduleId)
            ->whereDoesntHave('pharmacyStoreItems', fn ($listing) => $listing->where('store_id', $this->listing->store_id))
            ->value('id');

        if (! $unlisted) {
            $this->markTestSkipped('needs a medicine this store does not list');
        }

        $this->expectException(ValidationException::class);
        app(CartProvider::class)->add(['model' => 'Item', 'item_id' => $unlisted, 'quantity' => 1, 'price' => 1]);
    }

    public function test_checkout_passes_the_chosen_variant_to_the_order(): void
    {
        $row = new Cart(['variation' => json_encode([['type' => 'Strip']])]);
        $row->forceFill(['id' => 1, 'item_id' => $this->listing->item_id, 'item_type' => Item::class, 'quantity' => 1, 'price' => 1]);

        $line = (new ReflectionMethod(CheckoutProvider::class, 'cartRowForOrderDetails'))->invoke(app(CheckoutProvider::class), $row);

        $this->assertSame('Strip', $line['variant']);
    }

    public function test_the_checkout_asks_for_a_prescription_only_when_one_is_needed(): void
    {
        app(CartProvider::class)->add(['model' => 'Item', 'item_id' => $this->listing->item_id, 'quantity' => 1, 'price' => 123.45]);
        $checkout = app(CheckoutProvider::class);

        $prescription = $checkout->snapshot($this->scope, null)->toArray()['features']['prescription'] ?? null;
        $this->assertTrue($prescription['enabled'] ?? false);
        $this->assertFalse($prescription['required']);

        PharmacyItemDetails::where('item_id', $this->listing->item_id)->update(['is_prescription_required' => 1]);
        $this->assertTrue($checkout->snapshot($this->scope, null)->toArray()['features']['prescription']['required']);
    }

    public function test_a_prescription_medicine_is_ordered_with_the_uploaded_image(): void
    {
        Storage::fake('public');
        Storage::fake('s3');
        PharmacyItemDetails::where('item_id', $this->listing->item_id)->update(['is_prescription_required' => 1]);
        app(CartProvider::class)->add(['model' => 'Item', 'item_id' => $this->listing->item_id, 'quantity' => 1, 'price' => 123.45]);

        $result = app(CheckoutProvider::class)->placeOrder($this->scope, $this->user->id, $this->pickupState([UploadedFile::fake()->image('prescription.jpg')]));

        $this->assertTrue($result['success'] ?? false, json_encode($result['errors'] ?? $result));
        $order = Order::with('details')->find($result['orderId']);
        $this->assertCount(1, json_decode($order->order_attachment, true));
        $this->assertSame($this->listing->item_id, (int) $order->details->first()->item_id);
        $this->assertEqualsWithDelta(123.45, (float) $order->details->first()->price, 0.001);
    }

    public function test_a_prescription_medicine_is_refused_without_an_image(): void
    {
        PharmacyItemDetails::where('item_id', $this->listing->item_id)->update(['is_prescription_required' => 1]);
        app(CartProvider::class)->add(['model' => 'Item', 'item_id' => $this->listing->item_id, 'quantity' => 1, 'price' => 123.45]);

        $result = app(CheckoutProvider::class)->placeOrder($this->scope, $this->user->id, $this->pickupState([]));

        $this->assertFalse($result['success'] ?? true);
        $this->assertSame('prescription', $result['errors'][0]['code'] ?? null, json_encode($result['errors'] ?? $result));
    }

    private function pickupState(array $images): array
    {
        $user = $this->user;

        return [
            'deliveryType' => 'pickup',
            'paymentMethod' => 'cash_on_delivery',
            'contactName' => trim($user->f_name.' '.$user->l_name) ?: 'Test',
            'contactPhone' => $user->phone ?: '+8801700000000',
            'contactEmail' => $user->email ?: 'test@example.com',
            'tip' => 0,
            'extraPackaging' => false,
            'prescriptionImages' => $images,
        ];
    }

    public function test_other_storefronts_offer_no_prescription_upload(): void
    {
        $store = Store::withoutGlobalScopes()->whereHas('module', fn ($module) => $module->where('module_type', 'grocery'))->first()
            ?? $this->markTestSkipped('a grocery store must exist');
        $scope = new StorefrontScope(subTenantId: $store->id, moduleId: $store->module_id, regionId: $store->zone_id, moduleType: 'grocery');
        app(StorefrontContext::class)->setScope($scope);

        $this->assertArrayNotHasKey('prescription', app(CheckoutProvider::class)->snapshot($scope, null)->toArray()['features']);
    }

    /**
     * An order of this store for the shopper, copied from an existing order row, with one line for
     * the listed medicine. `$snapshot` is what order_details.item_details holds for that line.
     */
    private function pastOrder(string $snapshot): int
    {
        $orderRow = (array) (\Illuminate\Support\Facades\DB::table('orders')->whereNotNull('store_id')->orderByDesc('id')->first() ?? $this->markTestSkipped('needs an order row to copy'));
        $detailRow = (array) (\Illuminate\Support\Facades\DB::table('order_details')->orderByDesc('id')->first() ?? $this->markTestSkipped('needs an order line to copy'));

        $orderId = \Illuminate\Support\Facades\DB::table('orders')->insertGetId(array_merge($orderRow, [
            'id' => null, 'user_id' => $this->user->id, 'is_guest' => 0, 'store_id' => $this->listing->store_id,
            'module_id' => $this->scope->moduleId, 'order_type' => 'delivery', 'order_status' => 'delivered',
            'repeat_type' => null, 'parent_order_id' => null, 'display_id' => null,
        ]));
        \Illuminate\Support\Facades\DB::table('order_details')->insert(array_merge($detailRow, [
            'id' => null, 'order_id' => $orderId, 'item_id' => $this->listing->item_id, 'item_campaign_id' => null,
            'item_details' => $snapshot, 'variation' => '[]', 'variant' => null, 'add_ons' => '[]',
            'quantity' => 1, 'price' => 123.45,
        ]));

        return $orderId;
    }

    // The storefront's item page showed only the generic name; the panels' "Item Information"
    // facts (strength, manufacturer, ...) now reach it too.
    public function test_the_item_page_carries_the_medicine_facts(): void
    {
        PharmacyItemDetails::where('item_id', $this->listing->item_id)->update(['strength' => '500 mg', 'manufacturer' => 'Acme Labs', 'is_prescription_required' => 1]);

        $info = app(ItemProvider::class)->details($this->scope, $this->listing->item_id)['pharmacyInfo'] ?? null;

        $this->assertIsArray($info);
        $this->assertSame('500 mg', $info['strength']);
        $this->assertSame('Acme Labs', $info['manufacturer']);
        $this->assertTrue($info['prescriptionRequired']);
    }

    // Reorder compared the medicine's own store_id (NULL -- it is shared by every pharmacy) with
    // the storefront's store, so every line was "from a different store".
    public function test_a_past_order_is_reordered_from_this_stores_listing(): void
    {
        $name = (string) Item::withoutGlobalScopes()->whereKey($this->listing->item_id)->value('name');
        $orderId = $this->pastOrder(json_encode(['id' => $this->listing->item_id, 'name' => $name]));

        $result = app(\App\Builder\OrderActionsProvider::class)->reorder($this->scope, $orderId, $this->user->id);

        $this->assertTrue($result['success'], implode(' ', $result['errors'] ?? []));
        $this->assertTrue(Cart::where('user_id', $this->user->id)->where('item_id', $this->listing->item_id)->where('store_id', $this->listing->store_id)->exists());
    }

    // order_details.item_details is TEXT: a long item snapshot is cut off at 65,535 bytes and no
    // longer decodes. The invoice then failed on the line's name and the order page said "Item".
    public function test_an_order_line_with_a_cut_off_snapshot_still_has_its_invoice_and_name(): void
    {
        $name = (string) Item::withoutGlobalScopes()->whereKey($this->listing->item_id)->value('name');
        $orderId = $this->pastOrder('{"id":'.$this->listing->item_id.',"name":"'.$name.'","description":"cut off here');

        $actions = app(\App\Builder\OrderActionsProvider::class);
        $order = (new ReflectionMethod($actions, 'loadOrder'))->invoke($actions, $this->scope, $orderId, $this->user->id, null);
        $business = \App\Models\BusinessSetting::query()->whereIn('key', ['footer_text', 'email_address'])->pluck('value', 'key');
        $logo = \App\Models\BusinessSetting::query()->where('key', 'logo')->first();

        $html = \Illuminate\Support\Facades\View::make('storefront-order-invoice', ['order' => $order, 'BusinessData' => $business, 'logo' => $logo])->render();
        $this->assertStringContainsString(e(\Illuminate\Support\Str::limit($name, 40, '...')), $html);

        $line = app(\App\Builder\OrderProvider::class)->formatOrder($order->fresh(['details', 'store', 'customer', 'module:id,module_type', 'delivery_man.rating', 'delivery_man.last_location']))['items'][0];
        $this->assertSame($name, $line['name']);
    }

    // A variant the store switched off is left out of its listing, but the option buttons came
    // from the shared medicine's choice groups, so the storefront still offered it.
    public function test_a_variant_the_store_switched_off_is_not_offered(): void
    {
        \Illuminate\Support\Facades\DB::table('items')->where('id', $this->listing->item_id)->update([
            'choice_options' => json_encode([['name' => 'choice_1', 'title' => 'Colour', 'options' => ['yel', 'blue']], ['name' => 'choice_2', 'title' => 'Pack', 'options' => ['type']]]),
            'variations' => json_encode([['type' => 'yel-type', 'price' => 10, 'stock' => 0], ['type' => 'blue-type', 'price' => 10, 'stock' => 0]]),
        ]);
        $this->listing->update(['variations' => [['type' => 'blue-type', 'price' => 50, 'stock' => 3]]]);

        $variations = collect(app(ItemProvider::class)->details($this->scope, $this->listing->item_id)['variations']);
        $colour = $variations->firstWhere('title', 'Colour');

        $this->assertNotNull($colour);
        $this->assertSame(['blue'], collect($colour['options'])->pluck('label')->all(), 'yel is not on sale at this store');
        $this->assertSame(['type'], collect($variations->firstWhere('title', 'Pack')['options'])->pluck('label')->all());
    }

    // The prescription uploaded at checkout was stored on the order but never shown back to the
    // customer on the storefront's order page.
    public function test_the_order_page_shows_the_uploaded_prescription(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('order/rx-test-upload.png', 'image');
        $orderId = $this->pastOrder(json_encode(['id' => $this->listing->item_id, 'name' => 'Medicine']));
        \Illuminate\Support\Facades\DB::table('orders')->where('id', $orderId)->update([
            'order_attachment' => json_encode([['img' => 'rx-test-upload.png', 'storage' => 'public']]),
        ]);

        $order = Order::with(['details', 'store', 'customer', 'module:id,module_type', 'delivery_man.rating', 'delivery_man.last_location'])->findOrFail($orderId);
        $images = app(\App\Builder\OrderProvider::class)->formatOrder($order)['prescriptionImages'];

        $this->assertCount(1, $images);
        $this->assertStringContainsString('rx-test-upload.png', $images[0]);
    }
}
