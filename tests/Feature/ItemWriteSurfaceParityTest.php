<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\Store;
use App\Models\Vendor;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The vendor panel and the vendor API both write items, through two separate implementations:
 * `Vendor/ItemController::update()` against a `Request`, and `ItemService::updateForStore()`
 * against an `array` (doc section 35).
 *
 * Reading them to find where they disagree does not terminate -- the count went nine, then eleven,
 * as I read harder. So this drives both with the same logical input and diffs what each leaves in
 * the database. The diff **is** the delta list.
 *
 * It is a ratchet, like PanelControllerContractTest: the deltas known today are listed in
 * ACCEPTED_DELTAS, and the test fails only on a **new** one. As convergence removes a delta, its
 * entry comes out of the list in the same commit.
 */
class ItemWriteSurfaceParityTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Columns that cannot match by construction and say nothing about parity:
     * timestamps, and the uniqid()-bearing file names.
     */
    private const IGNORED = ['id', 'created_at', 'updated_at', 'image', 'video', 'images', 'slug'];

    /**
     * Known divergences, keyed by `table.column`, with the reason. Shrink only.
     *
     * @var array<string, string>
     */
    private const ACCEPTED_DELTAS = [
        // The panel copies the item's own value (null on a non-pharmacy item); the service writes
        // `$data['condition_id'] ?? 0`. Both mean "no condition" on a grocery item, and nothing
        // reads the column outside the pharmacy module, so this is recorded rather than chased.
        'queued | temp_products.common_condition_id' => 'panel copies the item (null), service defaults to 0',
    ];

    /**
     * The scenarios, and why each is here.
     *
     * The first run of this harness showed a single divergence on a plain payload -- which is the
     * point: a code difference only becomes a behaviour difference on an input that reaches it. The
     * deltas read out of the two implementations in doc section 34.2 live in these inputs.
     *
     * Each carries a precondition. A scenario whose fixture cannot reach the difference it is
     * testing proves nothing, and silently passing it is worse than not running it -- the first
     * version of this harness reported agreement on `no tax_ids` against an item with no taxes
     * attached.
     *
     * @return array<string, array{0: bool, 1: array, 2: ?callable}>
     */
    private function scenarios(Store $store, Item $item): array
    {
        return [
            // Queued for approval: exercises the temp_products path.
            'queued' => [true, [], null],
            // Written straight to the item: the whole else-branch -- video, images, module details,
            // taxes, relation syncs.
            'written' => [false, [], null],
            // Taxes: the panel clears them when none are sent, the service keeps them (delta 11).
            'written, no tax_ids' => [false, ['tax_ids' => []],
                fn () => DB::table('taxables')->where('taxable_type', Item::class)
                    ->where('taxable_id', $item->id)->exists() ?: 'the item has no taxes to clear'],
            // Add-ons: the service filters to the store's own, the panel does not (delta 3).
            'written, addon_ids' => [false, ['addon_ids' => ['FOREIGN_ADDON']],
                fn () => DB::table('add_ons')->where('store_id', '!=', $store->id)->exists()
                    ?: 'no add-on belonging to another store exists'],
            // Images: a remove-list on the panel, a keep-list on the api (delta 1).
            'written, image removed' => [false, ['removedImageKeys' => 'FIRST_IMAGE'],
                fn () => ($item->images ?? []) !== [] ?: 'the item has no images to remove'],
        ];
    }

    public function test_the_two_item_write_surfaces_agree(): void
    {
        $store = Store::withoutGlobalScopes()
            ->whereNotNull('vendor_id')
            ->whereHas('items')
            ->whereHas('vendor', fn ($q) => $q->whereNotNull('auth_token'))
            ->first();

        if (! $store) {
            $this->markTestSkipped('dataset has no store whose vendor holds an api token');
        }

        $vendor = Vendor::find($store->vendor_id);
        $item = Item::withoutGlobalScopes()->where('store_id', $store->id)->first();

        if (! $item) {
            $this->markTestSkipped('the fixture store has no item');
        }

        $deltas = [];
        $skipped = [];

        $vacuous = [];

        foreach ($this->scenarios($store, $item) as $label => [$approval, $extra, $precondition]) {
            if ($precondition && ($why = $precondition()) !== true) {
                $vacuous[$label] = $why;

                continue;
            }

            $this->setProductApproval($approval);
            $extra = $this->resolvePlaceholders($extra, $store, $item);

            $status = [];
            $panel = $this->snapshotAfter(function () use ($vendor, $store, $item, $extra, &$status) {
                $status['panel'] = $this->callPanel($vendor, $store, $item, $extra);
            }, $item);
            $api = $this->snapshotAfter(function () use ($vendor, $store, $item, $extra, &$status) {
                $status['api'] = $this->callApi($vendor, $store, $item, $extra);
            }, $item);

            // A refused call writes nothing, and every column would then read as a divergence --
            // so a scenario either compares two accepted writes or is reported as unusable.
            if ($status['panel']['status'] !== 200 || $status['api']['status'] !== 200) {
                $skipped[$label] = 'panel '.$status['panel']['status'].' / api '.$status['api']['status'];

                continue;
            }

            foreach ($panel as $table => $row) {
                foreach ((array) $row as $column => $value) {
                    if (in_array($column, self::IGNORED, true)) {
                        continue;
                    }

                    $other = array_key_exists($column, (array) ($api[$table] ?? []))
                        ? $api[$table][$column]
                        : '__absent__';

                    if ($value !== $other) {
                        $deltas[$label.' | '.$table.'.'.$column] = [$value, $other];
                    }
                }
            }
        }

        foreach ($deltas as $key => [$a, $b]) {
            fwrite(STDERR, sprintf("\nDELTA %-52s panel=%s api=%s", $key, json_encode($a), json_encode($b)));
        }
        foreach ($skipped as $label => $why) {
            fwrite(STDERR, sprintf("\nUNUSABLE %-49s %s", $label, $why));
        }
        foreach ($vacuous as $label => $why) {
            fwrite(STDERR, sprintf("\nVACUOUS  %-49s %s", $label, $why));
        }
        fwrite(STDERR, sprintf("\n\n%d divergence(s) across %d scenario(s); %d accepted, %d unusable, %d vacuous\n",
            count($deltas), count($this->scenarios($store, $item)), count(self::ACCEPTED_DELTAS),
            count($skipped), count($vacuous)));

        $new = array_diff_key($deltas, self::ACCEPTED_DELTAS);

        $this->assertSame([], array_keys($new),
            "the two item write surfaces diverge in a way doc section 35 has not recorded:\n  "
            .implode("\n  ", array_map(fn ($k) => $k.' => '.json_encode($deltas[$k]), array_keys($new))));
    }

    private function setProductApproval(bool $on): void
    {
        \App\CentralLogics\Helpers::businessUpdateOrInsert(['key' => 'product_approval'], ['value' => $on ? 1 : 0]);
        \App\CentralLogics\Helpers::clearBusinessSettingsCache();
    }

    /** Fixture-dependent values a scenario cannot name up front. */
    private function resolvePlaceholders(array $extra, Store $store, Item $item): array
    {
        foreach ($extra as $key => $value) {
            if ($value === ['FOREIGN_ADDON']) {
                $extra[$key] = [(string) (DB::table('add_ons')->where('store_id', '!=', $store->id)->value('id') ?? '')];
            }

            if ($value === 'FIRST_IMAGE') {
                $first = ($item->images ?? [])[0] ?? null;
                $extra[$key] = (string) (is_array($first) ? ($first['img'] ?? '') : ($first ?? ''));
            }
        }

        return $extra;
    }

    /** Run one surface inside a savepoint, snapshot, then roll the savepoint back. */
    private function snapshotAfter(callable $call, Item $item): array
    {
        DB::beginTransaction();

        try {
            $call();

            return [
                'items' => (array) DB::table('items')->where('id', $item->id)->first(),
                'temp_products' => (array) (DB::table('temp_products')->where('item_id', $item->id)
                    ->orderByDesc('id')->first() ?? []),
                'pharmacy_item_details' => (array) (DB::table('pharmacy_item_details')->where('item_id', $item->id)->first() ?? []),
                'ecommerce_item_details' => (array) (DB::table('ecommerce_item_details')->where('item_id', $item->id)->first() ?? []),
                'taxes' => ['ids' => DB::table('taxables')->where('taxable_type', Item::class)
                    ->where('taxable_id', $item->id)->orderBy('tax_id')->pluck('tax_id')->implode(',')],
                'translations' => ['rows' => DB::table('translations')
                    ->where('translationable_type', 'App\\Models\\Item')->where('translationable_id', $item->id)
                    ->orderBy('key')->orderBy('locale')->get(['key', 'locale', 'value'])->toJson()],
            ];
        } finally {
            DB::rollBack();
        }
    }

    /** The panel's form shape. */
    private function callPanel(Vendor $vendor, Store $store, Item $item, array $extra = []): array
    {
        $response = $this->actingAs($vendor, 'vendor')
            ->withSession([
                'login_remember_token' => $vendor->login_remember_token,
                StoreContext::SESSION_KEY => $store->id,
            ])
            ->post(route('vendor.item.update', $item->id), $this->panelPayload($item, $extra));

        return ['status' => $response->getStatusCode(), 'body' => $response->json()];
    }

    /** The same logical input in the API's payload shape. */
    private function callApi(Vendor $vendor, Store $store, Item $item, array $extra = []): array
    {
        StoreContext::forget();

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$vendor->auth_token,
            'vendorType' => 'owner',
            'Accept' => 'application/json',
            'moduleId' => (string) $store->module_id,
            'zoneId' => json_encode([$store->zone_id]),
        ])->putJson('/api/v1/vendor/item/update', $this->apiPayload($item, $extra));

        StoreContext::forget();

        return ['status' => $response->getStatusCode(), 'body' => $response->json()];
    }

    private function shared(Item $item): array
    {
        return [
            'category_id' => $item->category_id,
            'store_category_id' => $item->store_category_id,
            'price' => 123.45,
            'discount' => 5,
            'discount_type' => 'percent',
            'available_time_starts' => '01:00:00',
            'available_time_ends' => '22:00:00',
            'veg' => 0,
            'current_stock' => 7,
            'maximum_cart_quantity' => 3,
            'organic' => 0,
            'is_halal' => 0,
            'unit' => $item->unit_id,
        ];
    }

    private function panelPayload(Item $item, array $extra = []): array
    {
        return $extra + $this->shared($item) + [
            // The panel writes translation rows from `lang[]` + the parallel value arrays, and
            // skips the `default` slot because that one is the item's own columns. The api is told
            // `locale: en` explicitly, so the panel is told the same thing -- otherwise the two
            // are being asked to do different work and `translations` diverges for that reason
            // alone, which is what the first run of this harness reported.
            'lang' => ['default', 'en'],
            'name' => ['ZZparity name', 'ZZparity name'],
            'description' => ['ZZparity description', 'ZZparity description'],
            'removedImageKeys' => '',
        ];
    }

    /**
     * The same scenario input, in the API's vocabulary.
     *
     * This method **is** the contract difference between the two surfaces, written out:
     *
     * - images: the panel names what to **remove** (`removedImageKeys`), the API names what to
     *   **keep** (`images`). The translation is a derivation from the item's current list.
     * - add-ons: the panel sends an **array** of ids, the API a **comma string** -- `ownAddonIds()`
     *   explodes on commas.
     *
     * Anything a scenario does not translate is passed through unchanged, so a key that means the
     * same thing on both sides needs no entry here.
     */
    private function apiExtras(array $extra, Item $item): array
    {
        $out = $extra;

        if (array_key_exists('removedImageKeys', $extra)) {
            $removed = array_filter(explode(',', (string) $extra['removedImageKeys']));
            $kept = [];

            foreach ($item->images ?? [] as $image) {
                $name = is_array($image) ? ($image['img'] ?? null) : $image;

                if (! in_array($name, $removed, true)) {
                    $kept[] = $image;
                }
            }

            unset($out['removedImageKeys']);
            $out['images'] = json_encode($kept);
        }

        if (array_key_exists('addon_ids', $extra)) {
            $out['addon_ids'] = implode(',', array_filter((array) $extra['addon_ids']));
        }

        return $out;
    }

    private function apiPayload(Item $item, array $extra = []): array
    {
        return $this->apiExtras($extra, $item) + $this->shared($item) + [
            'id' => $item->id,
            'translations' => [
                ['locale' => 'en', 'key' => 'name', 'value' => 'ZZparity name'],
                ['locale' => 'en', 'key' => 'description', 'value' => 'ZZparity description'],
            ],
            'images' => json_encode($item->images ?? []),
        ];
    }
}
