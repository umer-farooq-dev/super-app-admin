<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The admin panel's order proof upload and removal (doc section 123 swapped `Helpers::upload`,
 * `getDisk` and `check_and_delete` for `FileStorage`).
 *
 * Both disks `FileStorage::delete()` touches, `public` and `s3`, are faked, so no real file and no real
 * bucket is involved even on a machine with S3 credentials.
 *
 * TWO TESTS HERE PIN DEFECTS, NOT DESIRED BEHAVIOUR (D-102, D-103 in `remaining-work.md`). They exist so
 * that fixing the controller is a deliberate act: the test fails, the fixer reads this, and updates it.
 * Nothing about the section 123 swap changed either behaviour; both were measured identical before and after.
 */
class AdminOrderProofImageTest extends TestCase
{
    use DatabaseTransactions;

    private const A = 'probe-A.webp';
    private const B = 'probe-B.webp';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('s3');
    }

    private function orderId(): int
    {
        $row = DB::table('orders')->where('order_type', '!=', 'parcel')->whereNotNull('module_id')->orderBy('id')->first();
        if (! $row) {
            $this->markTestSkipped('no ordinary order');
        }
        $admin = Admin::where('role_id', 1)->first();
        $this->actingAs($admin, 'admin')->withSession([
            'admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token, 'current_module' => $row->module_id,
        ]);

        return (int) $row->id;
    }

    private function seedProofs(int $orderId, array $names): void
    {
        DB::table('orders')->where('id', $orderId)->update([
            'order_proof' => json_encode(array_map(fn ($n) => ['img' => $n, 'storage' => 'public'], $names)),
        ]);
        foreach ($names as $name) {
            Storage::disk('public')->put('order/'.$name, 'x');
        }
    }

    private function proofs(int $orderId): array
    {
        return array_map(fn ($p) => is_array($p) ? $p['img'] : $p,
            json_decode((string) DB::table('orders')->where('id', $orderId)->value('order_proof'), true) ?: []);
    }

    public function test_uploading_a_proof_stores_the_file_and_records_it_with_its_disk(): void
    {
        $id = $this->orderId();
        DB::table('orders')->where('id', $id)->update(['order_proof' => null]);

        $this->post("admin/order/add-order-proof/$id", ['order_proof' => [UploadedFile::fake()->image('p.png', 30, 30)]])
            ->assertRedirect();

        $proof = json_decode((string) DB::table('orders')->where('id', $id)->value('order_proof'), true);
        $this->assertCount(1, $proof);
        $this->assertSame('public', $proof[0]['storage'], 'the disk comes from FileStorage::getDisk()');
        Storage::disk('public')->assertExists('order/'.$proof[0]['img']);
    }

    public function test_removing_a_proof_deletes_its_file(): void
    {
        $id = $this->orderId();
        $this->seedProofs($id, [self::A, self::B]);

        $this->get('admin/order/remove-proof-image?'.http_build_query(['id' => $id, 'name' => self::A]))->assertRedirect();

        Storage::disk('public')->assertMissing('order/'.self::A);
        Storage::disk('public')->assertExists('order/'.self::B);
    }

    public function test_the_last_proof_cannot_be_removed(): void
    {
        $id = $this->orderId();
        $this->seedProofs($id, [self::A]);

        $this->get('admin/order/remove-proof-image?'.http_build_query(['id' => $id, 'name' => self::A]))->assertRedirect();

        Storage::disk('public')->assertExists('order/'.self::A);
    }

    /**
     * KNOWN DEFECT D-102: removing a proof deletes the FILE but leaves it in the order's proof list.
     *
     * The controller drops entries with `$image != $request['name']`. Current proofs are arrays
     * (`['img' => name, 'storage' => disk]`), so that comparison is always true and nothing is ever
     * dropped. The vendor panel's version handles both shapes. After this runs the order lists a proof
     * whose file no longer exists. Pinned as it is; when it is fixed this assertion flips to `[B]`.
     */
    public function test_KNOWN_DEFECT_removing_a_proof_leaves_a_dangling_entry_on_the_order(): void
    {
        $id = $this->orderId();
        $this->seedProofs($id, [self::A, self::B]);

        $this->get('admin/order/remove-proof-image?'.http_build_query(['id' => $id, 'name' => self::A]))->assertRedirect();

        Storage::disk('public')->assertMissing('order/'.self::A);
        $this->assertSame([self::A, self::B], $this->proofs($id),
            'D-102: the deleted file is still listed. If this fails because it is now [B], the defect is fixed: update this test.');
    }

    /**
     * KNOWN DEFECT D-103: the admin route deletes any file by name, not only this order's proofs.
     *
     * The vendor panel refuses a name that is not one of the order's own proofs (404). This one passes the
     * query-string name straight to `FileStorage::delete()`, and it is a GET, so a link is enough.
     * This test pins the plain case (another file in `order/`); the next one pins the worse one.
     */
    public function test_KNOWN_DEFECT_any_file_under_the_order_directory_can_be_deleted_by_name(): void
    {
        $id = $this->orderId();
        $this->seedProofs($id, [self::A, self::B]);
        Storage::disk('public')->put('order/not-a-proof-of-this-order.webp', 'x');

        $this->get('admin/order/remove-proof-image?'.http_build_query(['id' => $id, 'name' => 'not-a-proof-of-this-order.webp']))
            ->assertRedirect();

        Storage::disk('public')->assertMissing('order/not-a-proof-of-this-order.webp');
    }

    /**
     * KNOWN DEFECT D-103, the wider half: `..` reaches files OUTSIDE `order/`, on both disks.
     *
     * The path is `'order/'.$name`, and the disk normaliser resolves `order/../x` to `x`, which is still
     * inside the disk root and so not refused. Measured on fake disks, with stand-ins for real assets:
     *
     *   name=../store/logo.png   -> deleted from the `public` disk AND the `s3` disk (a sibling folder)
     *   name=../root.txt         -> deleted from the disk root
     *   name=../../root.txt      -> NOT deleted (it would leave the root; the exception is swallowed)
     *
     * So one GET with a crafted `name` can delete any file on the public disk one level up from `order/`:
     * store logos, product images, anything. A link or an `<img src>` shown to a logged-in admin is enough.
     * "Admin is trusted" is a weak mitigation for a state-changing GET. Pinned, not fixed: when it is fixed
     * these assertions flip to `assertExists`.
     */
    public function test_KNOWN_DEFECT_dotdot_in_the_name_reaches_files_outside_the_order_directory(): void
    {
        $id = $this->orderId();
        $this->seedProofs($id, [self::A, self::B]);

        foreach (['store/logo-stand-in.png' => '../store/logo-stand-in.png', 'root-stand-in.txt' => '../root-stand-in.txt'] as $path => $name) {
            Storage::disk('public')->put($path, 'x');
            Storage::disk('s3')->put($path, 'x');

            $this->get('admin/order/remove-proof-image?'.http_build_query(['id' => $id, 'name' => $name]))->assertRedirect();

            Storage::disk('public')->assertMissing($path);   // D-103: gone from outside order/
            Storage::disk('s3')->assertMissing($path);        // and from the s3 disk as well
        }

        // the one traversal that IS stopped, so the pin does not overstate the hole
        Storage::disk('public')->put('root-stand-in.txt', 'x');
        $this->get('admin/order/remove-proof-image?'.http_build_query(['id' => $id, 'name' => '../../root-stand-in.txt']))->assertRedirect();
        Storage::disk('public')->assertExists('root-stand-in.txt');
    }
}
