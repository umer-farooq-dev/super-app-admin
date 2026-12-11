<?php

namespace App\Services\Item;

use App\CentralLogics\Helpers;
use App\Models\Item;
use App\Models\Store;
use App\Models\TempProduct;
use App\Observers\ItemObserver;
use App\Services\Promotion\BundleService;
use App\Support\Storage\FileStorage;
use App\Traits\Report\ExportRowFormatTrait;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Rap2hpoutre\FastExcel\FastExcel;

/**
 * The vendor's bulk item import and export.
 *
 * Ported out of a single 398-line method in Vendor/ItemController (Phase 3, doc section 31). It is
 * a faithful port: the row rules, the message wording, the chunk size and the two branches' quirks
 * are all as they were, including the ones recorded as findings in section 31.2. Changing any of
 * them is a behaviour change and the owner's call, not a refactor's.
 *
 * Both branches write with `DB::table()` rather than the model, which is why each chunk is followed
 * by `ItemObserver::syncDerived()` and `BundleService::repriceForItems()` -- raw writes fire no
 * model events, so the derived columns and any bundle holding the item would otherwise go stale.
 */
class ItemBulkService
{
    use ExportRowFormatTrait;

    private const CHUNK = 100;

    public function summaryFor(mixed $storeId): array
    {
        return Helpers::bulkDataSummary(Item::where('store_id', $storeId));
    }

    /** The uploaded sheet, or null when it is not a format FastExcel can read. */
    public function parse(UploadedFile $file): mixed
    {
        try {
            return (new FastExcel)->import($file);
        } catch (\Exception) {
            return null;
        }
    }

    /**
     * New products from the sheet.
     *
     * The ids in the file are ignored -- each row is given `last id + offset` instead -- but a row
     * with an empty `Id` is still refused, which is how it has always behaved.
     *
     * @return array{error?: string, count?: int, message?: string}
     */
    public function importNew(mixed $rows, Store $store): array
    {
        $lastId = Item::withoutGlobalScopes()->orderBy('id', 'desc')->select('id')->first()?->id;
        [$approvalActive, $approvalData] = $this->approvalSettings();
        $queueNew = $approvalActive && data_get($approvalData, 'Add_new_product', null) == 1;

        $data = [];
        $tempData = [];

        try {
            foreach ($rows as $key => $row) {
                if ($error = $this->rowError($row, maxDiscount: false)) {
                    return ['error' => $error];
                }

                $item = $this->itemRow($row, $store) + ['id' => $lastId + $key + 1, 'created_at' => now()];

                if ($queueNew) {
                    $item['is_approved'] = 0;
                    $tempData[] = $this->tempRow($item, forInsert: true);
                }

                $data[] = $item;
            }
        } catch (\Exception $e) {
            info(["line___{$e->getLine()}", $e->getMessage()]);

            return ['error' => $e->getMessage()];
        }

        if ($quota = $this->quotaRefusal($store, count($data))) {
            return $quota;
        }

        $message = $tempData
            ? translate('messages.Products are added for the admin approval')
            : translate('messages.Products imported successfully');

        try {
            DB::transaction(function () use ($data, $tempData) {
                foreach (array_chunk($data, self::CHUNK) as $chunk) {
                    $ids = [];

                    foreach ($chunk as $item) {
                        $ids[] = $insertedId = DB::table('items')->insertGetId($item);
                        Helpers::updateStorageTable(Item::class, $insertedId, $item['image']);
                    }

                    ItemObserver::syncDerived($ids);
                    app(BundleService::class)->repriceForItems($ids);
                }

                foreach (array_chunk($tempData, self::CHUNK) as $chunk) {
                    foreach ($chunk as $item) {
                        $insertedId = DB::table('temp_products')->insertGetId($item);
                        Helpers::updateStorageTable(TempProduct::class, $insertedId, $item['image']);
                    }
                }
            });
        } catch (\Exception $e) {
            info(["line___{$e->getLine()}", $e->getMessage()]);

            return ['error' => $e->getMessage()];
        }

        return ['count' => count($data), 'message' => $message];
    }

    /**
     * Updating products already in the catalogue from the sheet.
     *
     * Carries one rule the import branch does not: a discount above 100 is refused. See section
     * 31.2 -- the asymmetry is preserved, not corrected.
     *
     * @return array{error?: string, count?: int, message?: string}
     */
    public function updateExisting(mixed $rows, Store $store): array
    {
        [$approvalActive, $approvalData] = $this->approvalSettings();
        $queueEdit = $approvalActive && (
            data_get($approvalData, 'Update_anything_in_product_details', null) == 1
            || data_get($approvalData, 'Update_product_price', null) == 1
            || data_get($approvalData, 'Update_product_variation', null) == 1
        );

        $data = [];
        $tempData = [];

        try {
            foreach ($rows as $row) {
                if ($error = $this->rowError($row, maxDiscount: true)) {
                    return ['error' => $error];
                }

                $item = $this->itemRow($row, $store) + ['id' => $row['Id'], 'updated_at' => now()];
                $data[] = $item;

                if ($queueEdit) {
                    $tempData[] = $this->tempRow($item, forInsert: false);
                }
            }

            // Two checks, in this order. First: not one id in the sheet resolves for this store,
            // which is reported without naming an id.
            if (Item::whereIn('id', array_column($data, 'id'))->doesntExist()) {
                return ['error' => translate('messages.Item doesnt exist at the database')];
            }

            // Then: one foreign id anywhere in the sheet refuses the whole upload. Read unscoped,
            // because the scope would hide exactly the rows being looked for, and the writes below
            // go through DB::table() which the scope never sees -- so a foreign id would overwrite
            // that item and move it to this store.
            $foreignId = Item::withoutGlobalScopes()
                ->whereIn('id', array_column($data, 'id'))
                ->where('store_id', '!=', $store->id)
                ->value('id');

            if ($foreignId !== null) {
                return ['error' => translate('Item ID :id does not exist in the database.', ['id' => $foreignId])];
            }
        } catch (\Exception $e) {
            info(["line___{$e->getLine()}", $e->getMessage()]);

            return ['error' => $e->getMessage()];
        }

        $message = $tempData
            ? translate('messages.Products are added for the admin approval')
            : translate('messages.Products imported successfully');

        try {
            DB::transaction(function () use ($data, $tempData, $store) {
                // Either the edits are queued for approval, or they are written -- never both.
                if ($tempData) {
                    foreach (array_chunk($tempData, self::CHUNK) as $chunk) {
                        foreach ($chunk as $item) {
                            if (isset($item['id']) && DB::table('temp_products')->where('id', $item['id'])->exists()) {
                                DB::table('temp_products')->where('id', $item['id'])->update($item);
                                Helpers::updateStorageTable(TempProduct::class, $item['id'], $item['image']);
                            } else {
                                $insertedId = DB::table('temp_products')->insertGetId($item);
                                Helpers::updateStorageTable(TempProduct::class, $insertedId, $item['image']);
                            }
                        }
                    }

                    return;
                }

                foreach (array_chunk($data, self::CHUNK) as $chunk) {
                    $ids = [];

                    foreach ($chunk as $item) {
                        if (isset($item['id']) && DB::table('items')->where('id', $item['id'])->exists()) {
                            DB::table('items')->where('id', $item['id'])->where('store_id', $item['store_id'])->update($item);
                            $ids[] = $item['id'];
                            Helpers::updateStorageTable(Item::class, $item['id'], $item['image']);
                        } else {
                            $ids[] = $insertedId = DB::table('items')->insertGetId($item);
                            Helpers::updateStorageTable(Item::class, $insertedId, $item['image']);
                        }
                    }

                    ItemObserver::syncDerived($ids);
                    app(BundleService::class)->repriceForItems($ids);
                }
            });
        } catch (\Exception $e) {
            info(["line___{$e->getLine()}", $e->getMessage()]);

            return ['error' => $e->getMessage()];
        }

        return ['count' => count($data), 'message' => $message];
    }

    /** The admin's bulk import of NEW items: every row in one transaction, chunks of 100, each row's sidecar values read from the sheet by its position. */
    public function insertImported(array $data, $collections, string $module_type): void
    {
        try {
            DB::beginTransaction();
            $chunkSize = 100;
            $chunk_items = array_chunk($data, $chunkSize);
            foreach ($chunk_items as $key => $chunk_item) {
                $syncItemIds = [];
                // $data is built one-to-one from $collections -- any row failing
                // validation aborts the whole import -- so the position within the
                // chunk maps straight back to the row the sidecar values came from.
                foreach ($chunk_item as $index => $item) {
                    $insertedId = DB::table('items')->insertGetId($item);
                    $syncItemIds[] = $insertedId;
                    FileStorage::updateStorageTable(get_class(new Item), $insertedId, $item['image']);
                    if ($module_type === 'pharmacy') {
                        DB::table('pharmacy_item_details')->insert([
                            'item_id' => $insertedId,
                            'is_prescription_required' =>
                                $collections[$key * $chunkSize + $index]['IsPrescriptionRequired'] ?? 0,
                            'common_condition_id' =>
                                $collections[$key * $chunkSize + $index]['CommonConditions'] ?? 0,
                            'is_basic' =>
                                $collections[$key * $chunkSize + $index]['IsBasic'] ?? 0,
                            'unit_value' =>
                                $collections[$key * $chunkSize + $index]['UnitValue'] ?? null,
                            'manufacturer' =>
                                $collections[$key * $chunkSize + $index]['Manufacturer'] ?? null,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                    if (in_array($module_type, ['ecommerce', 'grocery'], true)) {
                        DB::table('ecommerce_item_details')->insert([
                            'item_id' => $insertedId,
                            'brand_id' =>
                                $collections[$key * $chunkSize + $index]['BrandId'] ?? null,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
                // DB::table() writes fire no model events, so ItemObserver did not run
                // for these rows and both derived columns would stay unset.
                ItemObserver::syncDerived($syncItemIds);
                app(BundleService::class)->repriceForItems($syncItemIds);
            }
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /** The admin's bulk UPDATE import: rows that exist are updated, unknown ones inserted, each row's sidecar values read from the sheet by its position. */
    public function updateImported(array $data, $collections, string $module_type): void
    {
        try {
            DB::beginTransaction();
            $chunkSize = 100;
            $chunk_items = array_chunk($data, $chunkSize);
            foreach ($chunk_items as $key => $chunk_item) {
                $syncItemIds = [];
                // $data is built one-to-one from $collections -- any row failing
                // validation aborts the whole import -- so the position within the
                // chunk maps straight back to the row the sidecar values came from.
                foreach ($chunk_item as $index => $item) {
                    if (isset($item['id']) && DB::table('items')->where('id', $item['id'])->whereNull('store_id')->exists()) {
                        continue;
                    }

                    if (isset($item['id']) && DB::table('items')->where('id', $item['id'])->exists()) {
                        DB::table('items')->where('id', $item['id'])->update($item);
                        $syncItemIds[] = $item['id'];
                        FileStorage::updateStorageTable(get_class(new Item), $item['id'], $item['image']);
                    } else {
                        $insertedId = DB::table('items')->insertGetId($item);
                        $syncItemIds[] = $insertedId;
                        FileStorage::updateStorageTable(get_class(new Item), $insertedId, $item['image']);
                    }

                    if (in_array($module_type, ['ecommerce', 'grocery'], true)) {
                        $brandId = $collections[$key * $chunkSize + $index]['BrandId'] ?? null;
                        DB::table('ecommerce_item_details')->updateOrInsert(
                            ['item_id' => $item['id']],
                            [
                                'brand_id' => $brandId,
                                'updated_at' => now(),
                            ]
                        );
                    }

                    if ($module_type === 'pharmacy') {

                        $isPrescriptionRequired = $collections[$key * $chunkSize + $index]['IsPrescriptionRequired'] ?? 0;
                        $commonConditionId = $collections[$key * $chunkSize + $index]['CommonConditions'] ?? 0;
                        $isBasic = $collections[$key * $chunkSize + $index]['IsBasic'] ?? 0;
                        $unitValue = $collections[$key * $chunkSize + $index]['UnitValue'] ?? null;
                        $manufacturer = $collections[$key * $chunkSize + $index]['Manufacturer'] ?? null;
                        if (
                            DB::table('pharmacy_item_details')
                                ->where('item_id', $item['id'])
                                ->exists()
                        ) {
                            DB::table('pharmacy_item_details')
                                ->where('item_id', $item['id'])
                                ->update([
                                    'is_prescription_required' => $isPrescriptionRequired,
                                    'common_condition_id' => $commonConditionId,
                                    'is_basic' => $isBasic,
                                    'unit_value' => $unitValue,
                                    'manufacturer' => $manufacturer,
                                    'updated_at' => now(),
                                ]);
                        } else {
                            DB::table('pharmacy_item_details')
                                ->insert([
                                    'item_id' => $item['id'],
                                    'is_prescription_required' => $isPrescriptionRequired,
                                    'common_condition_id' => $commonConditionId,
                                    'is_basic' => $isBasic,
                                    'unit_value' => $unitValue,
                                    'manufacturer' => $manufacturer,
                                    'created_at' => now(),
                                    'updated_at' => now(),
                                ]);
                        }
                    }
                }
                // DB::table() writes fire no model events, so ItemObserver did not run
                // for these rows and both derived columns would stay unset.
                ItemObserver::syncDerived($syncItemIds);
            }
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * The finished export rows, ready to hand to FastExcel.
     *
     * Export_generator() and formatExportItems() are both part of shaping the sheet, so they run
     * here rather than leaving the controller to call the helper and the trait itself.
     */
    public function exportRows(array $filters, Store $store): mixed
    {
        return self::formatExportItems(
            Helpers::Export_generator($this->exportCollection($filters, $store)),
            $store->module->module_type
        );
    }

    public function exportCollection(array $filters, Store $store): mixed
    {
        return Item::with('ecommerce_item_details')->when(($filters['type'] ?? null) === 'date_wise', fn ($query) => $query->whereBetween(
            'created_at',
            [$filters['from_date'].' 00:00:00', $filters['to_date'].' 23:59:59']
        ))
            ->when(($filters['type'] ?? null) === 'id_wise', fn ($query) => $query->whereBetween(
                'id',
                [$filters['start_id'], $filters['end_id']]
            ))
            ->where('store_id', $store->id)
            ->get();
    }

    /** @return array{0: mixed, 1: array|null} */
    private function approvalSettings(): array
    {
        $data = Helpers::get_business_settings('product_approval_datas', false) ?? '';

        return [Helpers::get_business_settings('product_approval'), json_decode($data, true)];
    }

    /**
     * The first thing wrong with a row, worded as the vendor has always seen it.
     *
     * `$maxDiscount` is the one rule the two branches disagree about (section 31.2).
     */
    private function rowError(mixed $row, bool $maxDiscount): ?string
    {
        if ($row['Id'] === '' || $row['Name'] === '' || $row['CategoryId'] === '' || $row['SubCategoryId'] === ''
            || $row['Price'] === '' || $row['Discount'] === '' || $row['DiscountType'] === '') {
            return translate('messages.Please fill all required fields');
        }

        if (isset($row['Price']) && $row['Price'] < 0) {
            return translate('Price cannot be negative for item ID :id.', ['id' => $row['Id']]);
        }

        if (isset($row['Discount']) && $row['Discount'] < 0) {
            return translate('Discount cannot be negative for item ID :id.', ['id' => $row['Id']]);
        }

        if ($maxDiscount && isset($row['Discount']) && $row['Discount'] > 100) {
            return translate('Discount cannot be more than 100% for item ID :id.', ['id' => $row['Id']]);
        }

        if (data_get($row, 'Image') != '' && strlen(data_get($row, 'Image')) > 30) {
            return translate('Image name is too long for item ID :id. Keep it within 30 characters.', ['id' => $row['Id']]);
        }

        try {
            if (Carbon::parse($row['AvailableTimeStarts'])->gt(Carbon::parse($row['AvailableTimeEnds']))) {
                return translate('messages.AvailableTimeEnds must be greater then AvailableTimeStarts on id').' '.$row['Id'];
            }
        } catch (\Exception $e) {
            info(["line___{$e->getLine()}", $e->getMessage()]);

            return translate('messages.Invalid AvailableTimeEnds or AvailableTimeStarts on id').' '.$row['Id'];
        }

        return null;
    }

    /** One sheet row as an `items` row, without the id or the timestamps the branch decides. */
    private function itemRow(mixed $row, Store $store): array
    {
        $isFood = $store->module->module_type === 'food';

        return [
            'name' => $row['Name'],
            'description' => $row['Description'],
            'image' => $row['Image'],
            'images' => $row['Images'] ?? json_encode([]),
            'category_id' => $row['SubCategoryId'] ?: $row['CategoryId'],
            'category_ids' => json_encode([
                ['id' => $row['CategoryId'], 'position' => 1],
                ['id' => $row['SubCategoryId'], 'position' => 2],
            ]),
            'unit_id' => is_int($row['UnitId']) ? $row['UnitId'] : null,
            'stock' => is_numeric($row['Stock']) ? abs($row['Stock']) : 0,
            'price' => $row['Price'],
            'discount' => $row['Discount'],
            'discount_type' => $row['DiscountType'],
            'available_time_starts' => $row['AvailableTimeStarts'] ?? '00:00:00',
            'available_time_ends' => $row['AvailableTimeEnds'] ?? '23:59:59',
            'variations' => $isFood ? json_encode([]) : $row['Variations'] ?? json_encode([]),
            'food_variations' => $isFood ? $row['Variations'] ?? json_encode([]) : json_encode([]),
            'add_ons' => $row['AddOns'] ? ($row['AddOns'] == '' ? json_encode([]) : $row['AddOns']) : json_encode([]),
            'attributes' => $row['Attributes'] ? ($row['Attributes'] == '' ? json_encode([]) : $row['Attributes']) : json_encode([]),
            'store_id' => $store->id,
            'module_id' => $store->module_id,
            'choice_options' => $isFood ? json_encode([]) : $row['ChoiceOptions'] ?? json_encode([]),
            'status' => $row['Status'] == 'active' ? 1 : 0,
            'veg' => $row['Veg'] == 'yes' ? 1 : 0,
            ...(isset($row['Recommended']) ? ['recommended' => $row['Recommended'] == 'yes' ? 1 : 0] : []),
            'updated_at' => now(),
        ];
    }

    /**
     * The same row as a `temp_products` row.
     *
     * The two branches build all but two fields identically; a new product additionally carries a
     * `slug` and a `created_at`, an edit does not.
     */
    private function tempRow(array $item, bool $forInsert): array
    {
        $row = [
            'name' => $item['name'],
            'description' => $item['description'],
            'image' => $item['image'],
            'images' => $item['images'],
            'category_id' => $item['category_id'],
            'category_ids' => $item['category_ids'],
            'store_id' => $item['store_id'],
            'module_id' => $item['module_id'],
            'unit_id' => $item['unit_id'],
            'item_id' => $item['id'],
            'tag_ids' => json_encode([]),
            'nutrition_ids' => json_encode([]),
            'allergy_ids' => json_encode([]),
            'generic_ids' => json_encode([]),
            'choice_options' => $item['choice_options'],
            'food_variations' => $item['food_variations'],
            'variations' => $item['variations'],
            'add_ons' => $item['add_ons'],
            'attributes' => $item['attributes'],
            'price' => $item['price'],
            'discount' => $item['discount'],
            'discount_type' => $item['discount_type'],
            'available_time_starts' => $item['available_time_starts'],
            'available_time_ends' => $item['available_time_ends'],
            'veg' => $item['veg'],
            'stock' => $item['stock'],
            'status' => $item['status'],
            'recommended' => $item['recommended'] ?? 0,
            'updated_at' => now(),
        ];

        return $forInsert
            ? $row + ['slug' => Str::slug($item['name']).'_'.$item['store_id'], 'created_at' => now()]
            : $row;
    }

    /**
     * The subscription quota check, ported exactly — **including its inverted branch**, which
     * section 31.2 records: it refuses the upload when quota REMAINS and silently switches
     * `item_section` off when it runs out. Left as found.
     */
    private function quotaRefusal(Store $store, int $total): ?array
    {
        if ($store->store_business_model !== 'subscription') {
            return null;
        }

        // The held plan counts while the store is under review (decision #15), as for a single item.
        $sub = $store->effective_subscription;

        if (! isset($sub)) {
            return ['error' => translate('messages.You are not subscribed to any package'), 'code' => 'unauthorized'];
        }

        if ($sub->max_product != 'unlimited' && $sub->max_product > 0 && $sub->max_product >= $total) {
            $sub->decrement('max_product', $total);

            if ($sub->max_product <= 0) {
                $store->update(['item_section' => 0]);
            } else {
                return ['error' => translate('messages.You have reached the maximum limit of item')];
            }
        }

        if ($sub->max_product != 'unlimited' && $sub->max_product > 0) {
            if (Item::where('store_id', $store->id)->count() + $total > $sub->max_product) {
                return ['error' => translate('messages.You have reached the maximum limit of item')];
            }
        }

        return null;
    }
}
