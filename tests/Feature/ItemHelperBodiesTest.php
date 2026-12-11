<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Services\Item\ProductVideoService;
use App\Services\Item\VariationService;
use App\Services\System\CurrencyService;
use App\Support\ExportRows;
use App\Support\SeoMeta;
use App\Support\Storage\FileStorage;
use Generator;
use Illuminate\Support\Facades\Storage;
use stdClass;
use Tests\TestCase;

/**
 * The eight bodies lifted out of `Helpers` for `Admin/ItemController` (doc section 125):
 *
 *  - `VariationService::combinations()`         (was `Helpers::combinations`)
 *  - `CurrencyService::minimumStep()`           (was `Helpers::getDecimalPlaces`)
 *  - `SeoMeta::format()`                        (was `Helpers::formatMetaData`)
 *  - `ExportRows::generate()`                   (was `Helpers::Export_generator`)
 *  - `FileStorage::maxUploadSizeMb()` / `sizeToMb()`  (were `Helpers::maxUploadSizeMb` / `sizeToMb`)
 *  - `ProductVideoService::maxUploadSizeMb()` / `duplicateData()`  (were `Helpers::productVideoMaxUploadSizeMb` / `duplicateProductVideoData`)
 *
 * Every `Helpers::` function is a one-line delegate now and still has many callers (the panel's price fields,
 * the SEO forms, three modules), so each delegate is tested to answer exactly what its service answers.
 *
 * No test here touches the database. The disks used are fakes.
 */
class ItemHelperBodiesTest extends TestCase
{
    // ---- combinations

    public function test_combinations_takes_one_value_from_each_list_keyed_by_the_lists_position(): void
    {
        $r = app(VariationService::class)->combinations([['S', 'M'], ['Red', 'Blue']]);

        $this->assertSame([[0 => 'S', 1 => 'Red'], [0 => 'S', 1 => 'Blue'], [0 => 'M', 1 => 'Red'], [0 => 'M', 1 => 'Blue']], $r);
    }

    public function test_combinations_keeps_the_keys_of_the_input_lists(): void
    {
        $r = app(VariationService::class)->combinations(['a' => [1, 2], 'b' => [3]]);

        $this->assertSame([['a' => 1, 'b' => 3], ['a' => 2, 'b' => 3]], $r);
    }

    /** Callers test `count($c[0]) > 0`, so no input must answer ONE empty combination, not none. */
    public function test_combinations_of_nothing_is_one_empty_combination(): void
    {
        $this->assertSame([[]], app(VariationService::class)->combinations([]));
    }

    public function test_combinations_with_an_empty_list_has_no_combination_at_all(): void
    {
        $this->assertSame([], app(VariationService::class)->combinations([['S'], []]));
    }

    public function test_the_combinations_delegate_answers_what_the_service_answers(): void
    {
        $in = [['S', 'M'], ['Red', 'Blue', 'Green'], ['x']];

        $this->assertSame(app(VariationService::class)->combinations($in), Helpers::combinations($in));
    }

    // ---- minimumStep

    public function test_the_minimum_step_is_ten_to_the_minus_the_configured_digits(): void
    {
        foreach ([0 => '1', 1 => '0.1', 2 => '0.01', 3 => '0.001', 4 => '0.0001'] as $digits => $expected) {
            config(['round_up_to_digit' => $digits]);

            $this->assertSame($expected, app(CurrencyService::class)->minimumStep(), "digits=$digits");
        }
    }

    /** ODDITY, pinned: the `?? 2` after the `(int)` cast can never apply, so an unset setting means 0 digits, not 2. */
    public function test_ODDITY_an_unset_digit_setting_gives_a_step_of_one_not_a_hundredth(): void
    {
        config(['round_up_to_digit' => null]);

        $this->assertSame('1', app(CurrencyService::class)->minimumStep());
    }

    public function test_the_minimum_step_delegate_answers_what_the_service_answers(): void
    {
        foreach ([0, 2, 3] as $digits) {
            config(['round_up_to_digit' => $digits]);

            $this->assertSame(app(CurrencyService::class)->minimumStep(), Helpers::getDecimalPlaces());
        }
    }

    // ---- SeoMeta

    public function test_seo_meta_defaults(): void
    {
        $this->assertSame([
            'meta_index' => 1, 'meta_no_follow' => null, 'meta_no_image_index' => null, 'meta_no_archive' => null, 'meta_no_snippet' => null,
            'meta_max_snippet' => 0, 'meta_max_snippet_value' => null, 'meta_max_video_preview' => 0, 'meta_max_video_preview_value' => null,
            'meta_max_image_preview' => 0, 'meta_max_image_preview_value' => null,
        ], SeoMeta::format([]));
    }

    public function test_seo_meta_casts_the_numbers_and_passes_the_flags_and_the_image_preview_through(): void
    {
        $m = SeoMeta::format([
            'meta_index' => 0, 'meta_no_follow' => 1, 'meta_max_snippet' => '1', 'meta_max_snippet_value' => '50',
            'meta_max_video_preview' => '1', 'meta_max_video_preview_value' => '7', 'meta_max_image_preview' => '1', 'meta_max_image_preview_value' => 'large',
        ]);

        $this->assertSame(0, $m['meta_index']);
        $this->assertSame(1, $m['meta_no_follow']);
        $this->assertSame(1, $m['meta_max_snippet']);
        $this->assertSame(50, $m['meta_max_snippet_value']);
        $this->assertSame(7, $m['meta_max_video_preview_value']);
        $this->assertSame('large', $m['meta_max_image_preview_value'], 'the image preview value is kept as submitted');
    }

    public function test_a_present_but_zero_snippet_value_is_kept_as_zero_not_null(): void
    {
        $this->assertSame(0, SeoMeta::format(['meta_max_snippet_value' => '0'])['meta_max_snippet_value']);
    }

    public function test_seo_meta_keeps_keys_it_does_not_manage_from_the_old_value(): void
    {
        $m = SeoMeta::format(['meta_index' => 0], ['custom' => 'kept', 'meta_index' => 1]);

        $this->assertSame('kept', $m['custom']);
        $this->assertSame(0, $m['meta_index'], 'a managed key is overwritten');
    }

    public function test_seo_meta_treats_a_null_old_value_as_empty(): void
    {
        $this->assertSame(1, SeoMeta::format([], null)['meta_index']);
    }

    public function test_the_seo_meta_delegate_answers_what_the_class_answers(): void
    {
        $in = ['meta_index' => 0, 'meta_no_snippet' => 1, 'meta_max_snippet_value' => '9', 'meta_max_image_preview_value' => 'standard'];

        $this->assertSame(SeoMeta::format($in, ['x' => 1]), Helpers::formatMetaData($in, ['x' => 1]));
        $this->assertSame(SeoMeta::format($in), Helpers::formatMetaData($in));
    }

    // ---- ExportRows

    public function test_export_rows_yields_every_row_in_order_and_returns_true_when_done(): void
    {
        $g = ExportRows::generate([['a' => 1], ['a' => 2]]);

        $this->assertInstanceOf(Generator::class, $g);
        $this->assertSame([['a' => 1], ['a' => 2]], iterator_to_array($g));
        $this->assertTrue($g->getReturn());
    }

    public function test_export_rows_is_lazy_nothing_is_read_until_the_first_row_is_asked_for(): void
    {
        $read = 0;
        $source = (function () use (&$read) {
            $read++;
            yield 1;
        })();

        $g = ExportRows::generate($source);
        $this->assertSame(0, $read);

        $g->current();
        $this->assertSame(1, $read);
    }

    public function test_the_export_rows_delegate_returns_a_generator_with_the_same_rows(): void
    {
        $g = Helpers::Export_generator([[1], [2]]);

        $this->assertInstanceOf(Generator::class, $g);
        $this->assertSame([[1], [2]], iterator_to_array($g));
        $this->assertTrue($g->getReturn());
    }

    // ---- sizeToMb / maxUploadSizeMb

    public function test_size_to_mb_reads_ini_style_sizes(): void
    {
        $this->assertSame(8, FileStorage::sizeToMb('8M'));
        $this->assertSame(8, FileStorage::sizeToMb('8m'));
        $this->assertSame(2048, FileStorage::sizeToMb('2G'));
        $this->assertSame(1, FileStorage::sizeToMb('512K'), 'K rounds UP');
        $this->assertSame(2, FileStorage::sizeToMb('1500K'));
        $this->assertSame(5, FileStorage::sizeToMb('5'), 'a bare number is taken as MB');
        $this->assertSame(3, FileStorage::sizeToMb(' 3m '), 'surrounding space is trimmed');
        $this->assertSame(0, FileStorage::sizeToMb(''));
    }

    public function test_the_upload_limit_is_the_smaller_of_the_configured_and_the_servers(): void
    {
        $server = FileStorage::sizeToMb(ini_get('post_max_size'));

        $this->assertSame(0, FileStorage::maxUploadSizeMb(0));
        $this->assertSame($server, FileStorage::maxUploadSizeMb(PHP_INT_MAX), 'a configured limit above the server limit is cut to it');
        $this->assertSame(min(2, $server), FileStorage::maxUploadSizeMb());
        $this->assertSame(min(MAX_FILE_SIZE, $server), FileStorage::maxUploadSizeMb(MAX_FILE_SIZE));
    }

    public function test_the_upload_limit_and_size_delegates_answer_what_the_storage_class_answers(): void
    {
        $this->assertSame(FileStorage::maxUploadSizeMb(), Helpers::maxUploadSizeMb());
        $this->assertSame(FileStorage::maxUploadSizeMb(7), Helpers::maxUploadSizeMb(7));
        $this->assertSame(FileStorage::sizeToMb('3G'), Helpers::sizeToMb('3G'));
    }

    // ---- ProductVideoService

    public function test_the_product_video_limit_is_the_video_constant_cut_to_the_server_limit(): void
    {
        $this->assertSame(FileStorage::maxUploadSizeMb(PRODUCT_VIDEO_MAX_FILE_SIZE), app(ProductVideoService::class)->maxUploadSizeMb());
        $this->assertLessThanOrEqual(PRODUCT_VIDEO_MAX_FILE_SIZE, app(ProductVideoService::class)->maxUploadSizeMb());
        $this->assertSame(app(ProductVideoService::class)->maxUploadSizeMb(), Helpers::productVideoMaxUploadSizeMb());
    }

    public function test_duplicating_a_missing_product_answers_nothing(): void
    {
        $this->assertSame(['video' => null, 'video_link' => null], app(ProductVideoService::class)->duplicateData(null));
    }

    public function test_duplicating_a_product_with_a_link_keeps_the_link_and_no_file(): void
    {
        $p = new stdClass();
        $p->video = null;
        $p->video_link = 'https://example.com/v.mp4';

        $this->assertSame(['video' => null, 'video_link' => 'https://example.com/v.mp4'], app(ProductVideoService::class)->duplicateData($p));
    }

    public function test_duplicating_a_product_with_neither_answers_nothing_and_an_empty_link_is_null(): void
    {
        $p = new stdClass();
        $p->video = null;
        $p->video_link = '';

        $this->assertSame(['video' => null, 'video_link' => null], app(ProductVideoService::class)->duplicateData($p));
    }

    public function test_duplicating_a_product_with_a_file_copies_it_to_a_new_name_and_drops_the_link(): void
    {
        Storage::fake('public');
        Storage::fake('s3');
        Storage::disk('public')->put('product/orig.mp4', 'video-bytes');
        $p = new stdClass();
        $p->video = 'orig.mp4';
        $p->video_link = 'https://example.com/ignored';
        $p->storage = [];

        $r = app(ProductVideoService::class)->duplicateData($p);

        $this->assertNull($r['video_link'], 'a file wins over a link');
        $this->assertNotNull($r['video']);
        $this->assertNotSame('orig.mp4', $r['video']);
        Storage::disk('public')->assertExists('product/'.$r['video']);
        Storage::disk('public')->assertExists('product/orig.mp4');
        $this->assertSame('video-bytes', Storage::disk('public')->get('product/'.$r['video']));
    }

    public function test_the_duplicate_delegate_answers_what_the_service_answers(): void
    {
        $this->assertSame(app(ProductVideoService::class)->duplicateData(null), Helpers::duplicateProductVideoData(null));

        $p = new stdClass();
        $p->video = null;
        $p->video_link = 'https://example.com/x';
        $this->assertSame(app(ProductVideoService::class)->duplicateData($p), Helpers::duplicateProductVideoData($p));
    }
}
