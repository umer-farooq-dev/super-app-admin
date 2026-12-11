<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The admin item screen's "remove image" link (`GET admin/item/remove-image`), which really deletes files
 * (doc section 125 swapped `Helpers::check_and_delete` for `FileStorage::delete`).
 *
 * Both disks `FileStorage::delete()` touches, `public` and `s3`, are faked, so no real file and no real bucket is
 * involved even on a machine with S3 credentials.
 *
 * TWO TESTS PIN A DEFECT, NOT DESIRED BEHAVIOUR (D-105 in `remaining-work.md`), the same shape as D-103 on the order
 * proof screen. They exist so that fixing the controller is a deliberate act: the test fails, the fixer reads this,
 * and flips the assertions. The section 125 swap changed neither; both were measured identical before and after.
 */
class AdminItemImageRemovalTest extends TestCase
{
    use DatabaseTransactions;

    private const A = '2026-01-01-aaaaaaaaaaaaa.webp';
    private const B = '2026-01-01-bbbbbbbbbbbbb.webp';
    private const C = '2026-01-01-ccccccccccccc.webp';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('s3');
    }

    /** An approved, ordinary (non-pharmacy) item, given three images that exist on the fake disk. Returns its id. */
    private function itemWithImages(array $names = [self::A, self::B, self::C]): int
    {
        $row = DB::table('items')->join('modules', 'modules.id', '=', 'items.module_id')
            ->where('items.status', 1)->where('items.is_approved', 1)->where('modules.module_type', '!=', 'pharmacy')
            ->orderBy('items.id')->first(['items.id', 'items.module_id']);
        if (! $row) {
            $this->markTestSkipped('no ordinary approved item');
        }
        $admin = Admin::where('role_id', 1)->first();
        $this->actingAs($admin, 'admin')->withSession([
            'admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token, 'current_module' => $row->module_id,
        ]);
        DB::table('items')->where('id', $row->id)->update(['images' => json_encode(array_map(fn ($n) => ['img' => $n, 'storage' => 'public'], $names))]);
        foreach ($names as $n) {
            Storage::disk('public')->put('product/'.$n, 'x');
        }

        return (int) $row->id;
    }

    private function images(int $id): array
    {
        return array_map(fn ($p) => is_array($p) ? $p['img'] : $p,
            json_decode((string) DB::table('items')->where('id', $id)->value('images'), true) ?: []);
    }

    private function remove(int $id, string $name)
    {
        return $this->get('admin/item/remove-image?'.http_build_query(['id' => $id, 'name' => $name]));
    }

    public function test_removing_one_of_the_items_images_deletes_its_file_and_drops_it_from_the_item(): void
    {
        $id = $this->itemWithImages();

        $this->remove($id, self::B)->assertRedirect();

        Storage::disk('public')->assertMissing('product/'.self::B);
        Storage::disk('public')->assertExists('product/'.self::A);
        Storage::disk('public')->assertExists('product/'.self::C);
        $this->assertSame([self::A, self::C], $this->images($id));
    }

    public function test_the_last_image_cannot_be_removed(): void
    {
        $id = $this->itemWithImages([self::A]);

        $this->remove($id, self::A)->assertRedirect();

        Storage::disk('public')->assertExists('product/'.self::A);
        $this->assertSame([self::A], $this->images($id));
    }

    public function test_an_unknown_item_deletes_nothing(): void
    {
        $this->itemWithImages();
        Storage::disk('public')->put('product/'.self::A, 'x');

        $this->remove(999999999, self::A)->assertRedirect();

        Storage::disk('public')->assertExists('product/'.self::A);
    }

    /**
     * KNOWN DEFECT D-105 (a): the file is deleted BEFORE the name is checked against the item's own images, so any
     * file under `product/` can be deleted by name through any item that has two or more images. The vendor panel's
     * order-proof screen refuses such a name with a 404; this screen does not. It is a GET, so a link is enough.
     */
    public function test_KNOWN_DEFECT_a_file_that_is_not_one_of_the_items_images_is_deleted_anyway(): void
    {
        $id = $this->itemWithImages();
        Storage::disk('public')->put('product/not-an-image-of-this-item.webp', 'x');

        $this->remove($id, 'not-an-image-of-this-item.webp')->assertRedirect();

        Storage::disk('public')->assertMissing('product/not-an-image-of-this-item.webp');   // D-105: gone
        $this->assertSame([self::A, self::B, self::C], $this->images($id), 'the item itself is untouched');
    }

    /**
     * KNOWN DEFECT D-105 (b): `..` in the name reaches files OUTSIDE `product/`, on both disks. Same hole as D-103
     * (`admin/order/remove-proof-image`): the path is `'product/'.$name`, which the disk normaliser resolves to a
     * sibling of `product/`, still inside the disk root, so it is not refused.
     *
     *   name=../store/x.png   -> deleted from the `public` disk AND the `s3` disk
     *   name=../x.txt         -> deleted from the disk root
     *   name=../../x.txt      -> NOT deleted (it would leave the root; the exception is swallowed)
     *
     * Pinned, not fixed: when it is fixed the first two assertions flip to `assertExists`.
     */
    public function test_KNOWN_DEFECT_dotdot_in_the_name_reaches_files_outside_the_product_directory(): void
    {
        $id = $this->itemWithImages();

        foreach (['store/logo-stand-in.png' => '../store/logo-stand-in.png', 'root-stand-in.txt' => '../root-stand-in.txt'] as $path => $name) {
            Storage::disk('public')->put($path, 'x');
            Storage::disk('s3')->put($path, 'x');

            $this->remove($id, $name)->assertRedirect();

            Storage::disk('public')->assertMissing($path);   // D-105: gone from outside product/
            Storage::disk('s3')->assertMissing($path);        // and from the s3 disk as well
        }

        // the one traversal that IS stopped, so the pin does not overstate the hole
        Storage::disk('public')->put('root-stand-in.txt', 'x');
        $this->remove($id, '../../root-stand-in.txt')->assertRedirect();
        Storage::disk('public')->assertExists('root-stand-in.txt');
    }
}
