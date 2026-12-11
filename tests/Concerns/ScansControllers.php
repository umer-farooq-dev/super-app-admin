<?php

namespace Tests\Concerns;

/**
 * What both controller ratchets (panel and non-panel) share: which folders are "panel", and how
 * a static model call is recognised. One definition, so the two ratchets are exact complements --
 * a controller is guarded by one of them, never both and never neither.
 */
trait ScansControllers
{
    /** @return list<string> repo-relative folders holding admin/vendor Blade panel controllers */
    protected function panelControllerRoots(): array
    {
        $roots = ['app/Http/Controllers/Admin', 'app/Http/Controllers/Vendor'];

        // A module's panel controllers do not all live under `Http/Controllers/Web`. ReelsModule
        // keeps its under `Http/Controllers/{Admin,Vendor}` and the AI module under
        // `app/Http/Controllers/Admin/Web/...`, so a glob for `Web` alone missed 1,920 lines of
        // admin and vendor screens -- no sweep watched them at all.
        //
        // The rule: any module controller directory with an `Admin` or `Vendor` path segment, plus
        // the `Web` roots. That takes in ReelsModule and AI and deliberately leaves out Gateways'
        // payment callbacks and Builder's Inertia storefront, which are neither admin nor vendor
        // Blade panels.
        //
        // Still not covered, and not by accident: `TaxModule/Http/Controllers/{TaxVat,
        // SystemTaxVatSetup}Controller` and `Service/Http/Controllers/ServiceAutoFillController`
        // sit at a module root with no Admin/Vendor segment, and TaxModule's serve
        // `api/v1/taxvat/*` alongside `taxvat/*` -- part API, so a panel sweep is the wrong
        // instrument. They need their own decision, not inclusion by a path trick.
        foreach (glob(base_path('Modules/*/Http/Controllers/Web'), GLOB_ONLYDIR) ?: [] as $dir) {
            $roots[] = str_replace(base_path().'/', '', $dir);
        }

        foreach (['Modules/*/Http/Controllers', 'Modules/*/app/Http/Controllers'] as $pattern) {
            foreach (glob(base_path($pattern), GLOB_ONLYDIR) ?: [] as $dir) {
                foreach (['Admin', 'Vendor'] as $surface) {
                    if (is_dir($dir.'/'.$surface)) {
                        $roots[] = str_replace(base_path().'/', '', $dir.'/'.$surface);
                    }
                }
            }
        }

        return $roots;
    }

    /**
     * Matches a controller that makes a **static call on a model**, e.g. `Item::where(...)`.
     *
     * @return callable(string):bool
     */
    protected function modelStaticCallMatcher(): callable
    {
        $importRe = '/^use\s+((?:App\\\\Models|Modules\\\\[A-Za-z]+\\\\(?:app\\\\)?(?:Models|Entities))\\\\[A-Za-z0-9_]+)\s*(?:as\s+([A-Za-z0-9_]+))?\s*;/m';

        return function (string $source) use ($importRe): bool {
            if (! preg_match_all($importRe, $source, $matches, PREG_SET_ORDER)) {
                return false;
            }

            // Drop the import block so `use App\Models\Item;` is not itself read as a reference,
            // and drop comments so a docblock naming `Item::someAccessor()` does not count.
            $body = (string) preg_replace(['/^use\s+[^;]+;/m', '#/\*.*?\*/#s', '#//[^\n]*#'], '', $source);

            foreach ($matches as $match) {
                $alias = ($match[2] ?? '') !== ''
                    ? $match[2]
                    : substr($match[1], strrpos($match[1], '\\') + 1);

                // `Model::CONSTANT` and `Model::class` are not queries -- a controller is allowed
                // to name a status constant. Anything else after `::` is a static call on the
                // model, which is what this sweep is about.
                if (preg_match('/(?<![A-Za-z0-9_\\\\])'.preg_quote($alias, '/').'::(?![A-Z0-9_]+\\b|class\\b)/', $body)) {
                    return true;
                }
            }

            return false;
        };
    }

    /**
     * Matches a controller that reaches a helper, model or facade by its FULL name inline, e.g.
     * `\App\Models\Zone::where(...)` or `\App\CentralLogics\Helpers::x()`. The import-based markers cannot see these,
     * which is how a controller can look clean while still querying. Constants (`::TYPE_X`) and `::class` do not count.
     *
     * @return callable(string):bool
     */
    protected function inlineFullNameMatcher(): callable
    {
        $re = '/(?<![A-Za-z0-9_\\\\])\\\\(?:App\\\\CentralLogics\\\\[A-Za-z0-9_]+|Illuminate\\\\Support\\\\Facades\\\\(?:DB|Validator)'
            .'|App\\\\Models\\\\[A-Za-z0-9_]+|Modules\\\\[A-Za-z]+\\\\(?:app\\\\)?(?:Models|Entities)\\\\[A-Za-z0-9_]+)::(?![A-Z0-9_]+\\b|class\\b)/';

        return function (string $source) use ($re): bool {
            $body = (string) preg_replace(['/^use\s+[^;]+;/m', '#/\*.*?\*/#s', '#//[^\n]*#'], '', $source);

            return (bool) preg_match($re, $body);
        };
    }
}
