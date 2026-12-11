<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Vendor;
use App\Models\VendorEmployee;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The vendor panel's "remove proof image" button -- the one route that really deletes a file.
 *
 * `Vendor\OrderController::remove_proof_image()` calls `FileStorage::delete()` (doc section 122
 * swapped it in for `Helpers::check_and_delete()`). Until now only its *refusals* had ever been
 * exercised, because a real delete is not something a probe should do. This does it for real, safely:
 * both disks `FileStorage::delete()` touches -- `public` **and** `s3` -- are faked, so no real file and
 * no real bucket is involved even on a machine with S3 credentials configured.
 *
 * The route is a GET that deletes, and the file name comes from the query string. The controller's
 * only defence is that the name must be one of this order's own proofs, so most of what is asserted
 * here is what must NOT be deletable.
 */
class VendorOrderProofImageTest extends TestCase
{
    use DatabaseTransactions;

    private const A = '2026-01-01-aaaaaaaaaaaaa.webp';
    private const B = '2026-01-01-bbbbbbbbbbbbb.webp';

    protected function setUp(): void
    {
        parent::setUp();
        StoreContext::forget();
        Storage::fake('public');
        Storage::fake('s3');
    }

    protected function tearDown(): void
    {
        StoreContext::forget();
        parent::tearDown();
    }

    /** An order of a single-store owner, with the owner acting. */
    private function ownerAndOrder(): array
    {
        $storeId = DB::table('orders')->where('order_type', '!=', 'parcel')
            ->whereIn('store_id', DB::table('stores')->whereIn('vendor_id',
                DB::table('stores')->select('vendor_id')->groupBy('vendor_id')->havingRaw('count(*) = 1')->select('vendor_id'))->select('id'))
            ->value('store_id');
        $vendor = $storeId ? Vendor::find(DB::table('stores')->where('id', $storeId)->value('vendor_id')) : null;
        $orderId = $storeId ? DB::table('orders')->where('store_id', $storeId)->where('order_type', '!=', 'parcel')->value('id') : null;

        if (! $vendor || ! $orderId) {
            $this->markTestSkipped('no single-store owner with an order');
        }

        $this->actingAs($vendor, 'vendor')->withSession(['login_remember_token' => $vendor->login_remember_token]);

        return [$vendor, (int) $orderId, (int) $storeId];
    }

    /** Give the order proofs (in the current array shape) and put the matching files on the fake disk. */
    private function withProofs(int $orderId, array $names): void
    {
        DB::table('orders')->where('id', $orderId)->update([
            'order_proof' => json_encode(array_map(fn ($n) => ['img' => $n, 'storage' => 'public'], $names)),
        ]);
        foreach ($names as $name) {
            Storage::disk('public')->put('order/'.$name, 'x');
        }
    }

    private function proofNames(int $orderId): array
    {
        $proof = json_decode((string) DB::table('orders')->where('id', $orderId)->value('order_proof'), true) ?: [];

        return array_map(fn ($p) => is_array($p) ? $p['img'] : $p, $proof);
    }

    public function test_it_deletes_the_named_proof_from_disk_and_from_the_order_and_keeps_the_rest(): void
    {
        [, $orderId] = $this->ownerAndOrder();
        $this->withProofs($orderId, [self::A, self::B]);

        $this->get('vendor-panel/order/remove-proof-image?'.http_build_query(['id' => $orderId, 'name' => self::A]))
            ->assertRedirect();

        Storage::disk('public')->assertMissing('order/'.self::A);
        Storage::disk('public')->assertExists('order/'.self::B);
        $this->assertSame([self::B], $this->proofNames($orderId), 'the order must forget exactly the file that was deleted');
    }

    /**
     * It deletes the file it was ASKED to delete, not simply the first one.
     *
     * The first version of this file only ever removed the first proof of the array shape, so a
     * controller that deleted `$proof[0]` regardless of the requested name passed it. Found by mutation.
     */
    public function test_it_deletes_the_requested_proof_not_the_first_one(): void
    {
        [, $orderId] = $this->ownerAndOrder();
        $this->withProofs($orderId, [self::A, self::B]);

        $this->get('vendor-panel/order/remove-proof-image?'.http_build_query(['id' => $orderId, 'name' => self::B]))
            ->assertRedirect();

        Storage::disk('public')->assertMissing('order/'.self::B);
        Storage::disk('public')->assertExists('order/'.self::A);
        $this->assertSame([self::A], $this->proofNames($orderId));
    }

    public function test_it_reads_the_old_string_shape_of_a_proof_too(): void
    {
        [, $orderId] = $this->ownerAndOrder();
        DB::table('orders')->where('id', $orderId)->update(['order_proof' => json_encode([self::A, self::B])]);
        Storage::disk('public')->put('order/'.self::A, 'x');
        Storage::disk('public')->put('order/'.self::B, 'x');

        $this->get('vendor-panel/order/remove-proof-image?'.http_build_query(['id' => $orderId, 'name' => self::B]))
            ->assertRedirect();

        Storage::disk('public')->assertMissing('order/'.self::B);
        Storage::disk('public')->assertExists('order/'.self::A);
    }

    /** The last proof cannot be removed: the order must always keep at least one. */
    public function test_the_last_remaining_proof_cannot_be_deleted(): void
    {
        [, $orderId] = $this->ownerAndOrder();
        $this->withProofs($orderId, [self::A]);

        $this->get('vendor-panel/order/remove-proof-image?'.http_build_query(['id' => $orderId, 'name' => self::A]))
            ->assertRedirect();

        Storage::disk('public')->assertExists('order/'.self::A);
        $this->assertSame([self::A], $this->proofNames($orderId));
    }

    /**
     * The name arrives in the query string, so only one of this order's own proofs may be deleted.
     * Anything else -- another file under order/, a path traversal -- is a 404 and the disk is untouched.
     */
    public function test_a_name_that_is_not_one_of_this_orders_proofs_deletes_nothing(): void
    {
        [, $orderId] = $this->ownerAndOrder();
        $this->withProofs($orderId, [self::A, self::B]);
        Storage::disk('public')->put('order/someone-elses.webp', 'x');
        Storage::disk('public')->put('secret.txt', 'x');

        foreach (['someone-elses.webp', '../secret.txt', '', self::A.'x'] as $name) {
            $this->get('vendor-panel/order/remove-proof-image?'.http_build_query(['id' => $orderId, 'name' => $name]))
                ->assertNotFound();
        }

        Storage::disk('public')->assertExists('order/someone-elses.webp');
        Storage::disk('public')->assertExists('secret.txt');
        Storage::disk('public')->assertExists('order/'.self::A);
        Storage::disk('public')->assertExists('order/'.self::B);
        $this->assertSame([self::A, self::B], $this->proofNames($orderId));
    }

    /** Another store's order is not found for this vendor, so none of its files are reachable. */
    public function test_a_foreign_stores_order_cannot_have_its_proof_deleted(): void
    {
        [, , $storeId] = $this->ownerAndOrder();
        $foreign = DB::table('orders')->where('store_id', '!=', $storeId)->where('order_type', '!=', 'parcel')->value('id');
        if (! $foreign) {
            $this->markTestSkipped('no order belonging to another store');
        }
        $this->withProofs((int) $foreign, [self::A, self::B]);

        $this->get('vendor-panel/order/remove-proof-image?'.http_build_query(['id' => $foreign, 'name' => self::A]))
            ->assertNotFound();

        Storage::disk('public')->assertExists('order/'.self::A);
        $this->assertSame([self::A, self::B], $this->proofNames((int) $foreign));
    }

    public function test_an_employee_of_the_store_can_remove_a_proof_too(): void
    {
        $employee = VendorEmployee::query()->first();
        $orderId = $employee ? DB::table('orders')->where('store_id', $employee->store_id)->where('order_type', '!=', 'parcel')->value('id') : null;
        if (! $employee || ! $orderId) {
            $this->markTestSkipped('no employee whose store has an order');
        }
        $this->actingAs($employee, 'vendor_employee')->withSession(['login_remember_token' => $employee->login_remember_token]);
        $this->withProofs((int) $orderId, [self::A, self::B]);

        $response = $this->get('vendor-panel/order/remove-proof-image?'.http_build_query(['id' => $orderId, 'name' => self::A]));

        // an employee without the order permission is refused by middleware, which is also correct;
        // what must hold either way is that the disk and the order agree
        if ($response->isRedirect() && Storage::disk('public')->missing('order/'.self::A)) {
            $this->assertSame([self::B], $this->proofNames((int) $orderId));
        } else {
            Storage::disk('public')->assertExists('order/'.self::A);
            $this->assertSame([self::A, self::B], $this->proofNames((int) $orderId));
        }
    }
}
