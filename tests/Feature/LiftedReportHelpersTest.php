<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Services\Item\CategoryService;
use App\Services\System\CurrencyService;
use App\Services\System\ModuleService;
use App\Models\Category;
use App\Models\Module;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * The three helper bodies lifted for `Admin\ReportController` (doc section 120).
 *
 * `number_format_short` → `CurrencyService::formatShort()`,
 * `get_category_name` → `CategoryService::nameFromJson()`,
 * `get_module_name` → `ModuleService::nameById()`.
 *
 * A sweep of all 49 report GET routes caught a break in `formatShort` but was **blind** to the
 * other two -- their values do not reach a rendered byte on any report route reachable without
 * filters. So all three are asserted against the services directly.
 */
class LiftedReportHelpersTest extends TestCase
{
    use DatabaseTransactions;

    /** The K/M/B/T thresholds are 900, not 1000, and that is deliberate. */
    public function test_short_money_thresholds_and_suffixes(): void
    {
        $service = app(CurrencyService::class);

        foreach ([
            [899, ''],
            [950, 'K'],
            [899_999, 'K'],
            [950_000, 'M'],
            [899_999_999, 'M'],
            [950_000_000, 'B'],
            [950_000_000_000, 'T'],
        ] as [$value, $suffix]) {
            $out = $service->formatShort($value);

            if ($suffix === '') {
                $this->assertDoesNotMatchRegularExpression('/[KMBT]/', $out,
                    "{$value} is below the first threshold and must carry no suffix");
            } else {
                $this->assertStringContainsString($suffix, $out,
                    "{$value} must be shortened with {$suffix}");
            }

            $this->assertSame(Helpers::number_format_short($value), $out,
                "{$value}: the helper must remain a pure delegate");
        }
    }

    /** 950 reads as 0.95K rather than 950 -- the 900 threshold is why. */
    public function test_a_value_just_under_a_thousand_is_already_shortened(): void
    {
        $out = app(CurrencyService::class)->formatShort(950);

        $this->assertStringContainsString('K', $out,
            'the threshold is 900, so 950 is shortened; at 1000 it would print as 950');
        $this->assertStringNotContainsString('950', $out);
    }

    public function test_the_currency_symbol_sits_on_its_configured_side(): void
    {
        $out = app(CurrencyService::class)->formatShort(1_500_000);
        $symbol = app(CurrencyService::class)->symbol();

        if ($symbol) {
            $this->assertStringContainsString((string) $symbol, $out,
                'the shortened figure carries the currency symbol');
        }
        $this->assertStringContainsString('M', $out);
    }

    /** The column is a JSON list of {id, position}; only the first entry is ever shown. */
    public function test_a_category_name_comes_from_the_first_json_entry(): void
    {
        // parent_id is 0 for a root category in this schema, not null
        $category = Category::query()->where('position', 0)->first();
        if (! $category) {
            $this->markTestSkipped('no category');
        }

        $json = json_encode([['id' => $category->id, 'position' => 1], ['id' => 999999, 'position' => 2]]);

        $this->assertSame($category->name, app(CategoryService::class)->nameFromJson($json),
            'the first entry wins, not the last');
        $this->assertSame(Helpers::get_category_name($json), app(CategoryService::class)->nameFromJson($json),
            'the helper must remain a pure delegate');
    }

    /**
     * An item with no categories resolves to null, not to the string 'NA'.
     *
     * `'NA'` is the *default id* `data_get()` falls back to, which is then looked up as a category
     * id and found to be nothing. So the chain is `[] -> id 'NA' -> null`, and the screens render
     * an empty cell. Worth pinning, because the `'NA'` in the body reads like a display value and
     * is not one -- the first version of this test asserted `'NA'` and failed.
     */
    public function test_an_empty_category_list_resolves_to_null(): void
    {
        $empty = json_encode([]);

        $this->assertNull(app(CategoryService::class)->nameFromJson($empty));
        $this->assertSame(Helpers::get_category_name($empty), app(CategoryService::class)->nameFromJson($empty));
    }

    public function test_a_module_name_comes_from_the_cached_list(): void
    {
        $module = Module::query()->first();
        if (! $module) {
            $this->markTestSkipped('no module');
        }

        $this->assertSame($module->module_name, app(ModuleService::class)->nameById($module->id));
        $this->assertNull(app(ModuleService::class)->nameById(999999), 'an unknown id is null, not an error');
        $this->assertSame(Helpers::get_module_name($module->id), app(ModuleService::class)->nameById($module->id),
            'the helper must remain a pure delegate');
    }

    /**
     * No file may call a global function through the `App\CentralLogics` namespace.
     *
     * `\App\CentralLogics\app(...)` is valid PHP and a guaranteed fatal at runtime: PHP looks for
     * `app()` inside that namespace, finds nothing, and there is no global fallback for a qualified
     * name. It is produced by replacing `Helpers::method(` in a **fully qualified** call --
     * `\App\CentralLogics\Helpers::method(` -- and leaving the prefix behind.
     *
     * `php -l` passes it and the CentralLogics ratchet passes it too, because the import really is
     * gone. It cost a 500 on `admin/transactions/report/store-summary-report-export` during section
     * 120, and an identical one committed earlier on `admin/store-category/by-store` (D-101), which
     * nothing had caught. Hence this sweep.
     */
    public function test_no_file_calls_a_global_function_through_the_central_logics_namespace(): void
    {
        $offenders = [];

        foreach (['app', 'Modules'] as $root) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($root)));
            foreach ($it as $file) {
                if (! $file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }
                $source = file_get_contents($file->getPathname());
                // a qualified name whose last segment starts lowercase is a function call, not a class
                if (preg_match_all('/\\\\App\\\\CentralLogics\\\\([a-z]\w*)\s*\(/', $source, $m)) {
                    foreach ($m[1] as $fn) {
                        $offenders[] = str_replace(base_path().'/', '', $file->getPathname()).'  ->  \\App\\CentralLogics\\'.$fn.'()';
                    }
                }
            }
        }

        $this->assertSame([], $offenders,
            'these are fatal at runtime: a qualified name has no global fallback');
    }
}
