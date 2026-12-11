<?php

namespace App\Services\Store;

use App\CentralLogics\Helpers;
use App\Models\Module;
use App\Models\Store;
use App\Models\Vendor;
use App\Observers\StoreObserver;
use App\Services\BaseService;
use App\Services\Store\StoreService;
use Illuminate\Support\Facades\DB;

/**
 * The admin store bulk sheet.
 *
 * Lifted out of `Admin/VendorController` unchanged (doc section 85). Every refusal that used to be
 * a `Toastr::error()` plus `return back()` is now `['error' => <message>, 'total' => 0]`, and a
 * success is `['error' => null, 'total' => <rows>]`; the controller still owns the toast.
 *
 * This surface is **coherent**, unlike the rental one: the 32 columns read here are exactly the
 * keys `StoreService::getExportData()` writes and exactly those in
 * `public/assets/stores_bulk_format.xlsx`, so both the template and an export re-import cleanly.
 * The Service module's copy (`Modules\Service\Traits\ProviderListTrait`) is the same shape with
 * different domain words -- `providerName` for `storeName`, `ScheduleBooking` for `ScheduleOrder`,
 * `providerOpen` for `storeOpen`, `MinimumBookingAmount` for `MinimumOrderAmount` -- so the two
 * could share this behind a column map. That map is also what would fix the rental copy's D-86,
 * and it is deliberately not invented here for a single caller.
 */
class StoreBulkImportService extends BaseService
{
    /** The sheet's own duplicate rows, before anything is written. */
    public function panelBulkDuplicateError(mixed $collections, bool $isImport): ?string
    {
        // One owner may now have several rows -- a store each -- so a repeated email is fine on an
        // import. A repeated phone is not: every store keeps its own phone.
        $duplicate_phones = $collections->duplicates('phone');
        $duplicate_emails = $isImport ? collect() : $collections->duplicates('email');

        if ($duplicate_emails->isNotEmpty()) {
            return translate('messages.Duplicate data on column') . ': ' . translate('messages.email');
        }

        if ($duplicate_phones->isNotEmpty()) {
            return translate('messages.Duplicate data on column') . ': ' . translate('Phone');
        }

        return null;
    }

    /** Create mode. `['error' => ?string, 'total' => int]`. */
    public function panelBulkInsert(mixed $collections): array
    {
        $email = $collections->pluck('email')->toArray();
        $phone = $collections->pluck('phone')->toArray();


            if ($collections->isEmpty()) {
            return ['error' => translate('Please upload a file with valid data'), 'total' => 0];
            }

            if (Store::whereIn('phone', $phone)->exists()) {
            return ['error' => translate('messages.Email or phone exists'), 'total' => 0];
            }

            // Rows are matched to owners by email: an existing vendor gets the new store, and an
            // owner new to the platform is created once however many rows they have.
            $existingVendorIds = Vendor::whereIn('email', $email)->pluck('id', 'email');
            $sheetVendorIds = [];

            $vendors = [];
            $stores = [];
            $vendor = Vendor::orderBy('id', 'desc')->first('id');
            $vendor_id = $vendor ? $vendor->id : 0;
            $store = Store::orderBy('id', 'desc')->first('id');
            $store_id = $store ? $store->id : 0;
            $store_ids = [];
            foreach ($collections as $key => $collection) {
                if ($collection['ownerFirstName'] === '' || $collection['storeName'] === '' || $collection['phone'] === ''
                || $collection['email'] === '' || $collection['latitude'] === '' || $collection['longitude'] === ''
                || $collection['zone_id'] === '' || $collection['DeliveryTime'] === '' || $collection['logo'] === '') {
            return ['error' => translate('messages.Please fill all required fields'), 'total' => 0];
                }
                if (isset($collection['DeliveryTime']) && explode('-', (string) $collection['DeliveryTime'])[0] > explode('-', (string) $collection['DeliveryTime'])[1]) {
            return ['error' => 'messages.max_delivery_time_must_be_greater_than_min_delivery_time', 'total' => 0];
                }
                if (isset($collection['Comission']) && ($collection['Comission'] < 0 || $collection['Comission'] > 100)) {
            return ['error' => 'messages.Comission_must_be_in_0_to_100', 'total' => 0];
                }

                if (isset($collection['latitude']) && ($collection['latitude'] < -90 || $collection['latitude'] > 90)) {
            return ['error' => 'messages.latitude_must_be_in_-90_to_90', 'total' => 0];
                }
                if (isset($collection['longitude']) && ($collection['longitude'] < -180 || $collection['longitude'] > 180)) {
            return ['error' => 'messages.longitude_must_be_in_-180_to_180', 'total' => 0];
                }
                if (isset($collection['MinimumDeliveryFee']) && ($collection['MinimumDeliveryFee'] < 0)) {
            return ['error' => 'messages.Enter_valid_Minimum_Delivery_Fee', 'total' => 0];
                }
                if (isset($collection['MinimumOrderAmount']) && ($collection['MinimumOrderAmount'] < 0)) {
            return ['error' => 'messages.Enter_valid_Minimum_Order_Amount', 'total' => 0];
                }
                if (isset($collection['PerKmDeliveryFee']) && ($collection['PerKmDeliveryFee'] < 0)) {
            return ['error' => 'messages.Enter_valid_Per_Km_Delivery_Fee', 'total' => 0];
                }
                if (isset($collection['MaximumDeliveryFee']) && ($collection['MaximumDeliveryFee'] < 0)) {
            return ['error' => 'messages.Enter_valid_Maximum_Delivery_Fee', 'total' => 0];
                }

                $ownerId = $existingVendorIds[$collection['email']] ?? $sheetVendorIds[$collection['email']] ?? null;
                if ($ownerId === null) {
                    $ownerId = $vendor_id + count($sheetVendorIds) + 1;
                    $sheetVendorIds[$collection['email']] = $ownerId;
                    // The admin is importing them, so the account is approved (decision #7).
                    array_push($vendors, [
                        'id' => $ownerId,
                        'f_name' => $collection['ownerFirstName'],
                        'l_name' => $collection['ownerLastName'],
                        'password' => bcrypt(12345678),
                        'phone' => $collection['phone'],
                        'email' => $collection['email'],
                        'approval_status' => Vendor::APPROVAL_APPROVED,
                        'status' => 1,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                array_push($stores, [
                    'name' => $collection['storeName'],
                    'phone' => $collection['phone'],
                    'email' => $collection['email'],
                    'logo' => $collection['logo'],
                    'cover_photo' => $collection['CoverPhoto'],
                    'latitude' => $collection['latitude'],
                    'longitude' => $collection['longitude'],
                    'address' => $collection['Address'],
                    'zone_id' => $collection['zone_id'],
                    'module_id' => $collection['module_id'],
                    'minimum_order' => $collection['MinimumOrderAmount'],
                    'comission' => $collection['Comission'],

                    'delivery_time' => (isset($collection['DeliveryTime']) && preg_match('([0-9]+[\-][0-9]+\s[min|hours|days])', $collection['DeliveryTime'])) ? $collection['DeliveryTime'] : '30-40 min',
                    'minimum_shipping_charge' => $collection['MinimumDeliveryFee'],
                    'per_km_shipping_charge' => $collection['PerKmDeliveryFee'],
                    'maximum_shipping_charge' => $collection['MaximumDeliveryFee'],
                    'schedule_order' => $collection['ScheduleOrder'] == 'yes' ? 1 : 0,
                    'status' => $collection['Status'] == 'active' ? 1 : 0,
                    'self_delivery_system' => $collection['SelfDeliverySystem'] == 'active' ? 1 : 0,
                    'veg' => $collection['Veg'] == 'yes' ? 1 : 0,
                    'non_veg' => $collection['NonVeg'] == 'yes' ? 1 : 0,
                    'free_delivery' => $collection['FreeDelivery'] == 'yes' ? 1 : 0,
                    'take_away' => $collection['TakeAway'] == 'yes' ? 1 : 0,
                    'delivery' => $collection['Delivery'] == 'yes' ? 1 : 0,
                    'reviews_section' => $collection['ReviewsSection'] == 'active' ? 1 : 0,
                    'pos_system' => $collection['PosSystem'] == 'active' ? 1 : 0,
                    'active' => $collection['storeOpen'] == 'yes' ? 1 : 0,
                    'featured' => $collection['FeaturedStore'] == 'yes' ? 1 : 0,
                    'vendor_id' => $ownerId,
                    'approval_status' => Store::APPROVAL_APPROVED,
                    'approved_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                if ($module = Module::select('module_type')->where('id', $collection['module_id'])->first()) {
                    if (config('module.'.$module->module_type)) {
                        $store_ids[] = $store_id + $key + 1;
                    }
                }

            }


            try {
                DB::beginTransaction();

                $chunkSize = 100;
                $chunk_stores = array_chunk($stores, $chunkSize);

                // Owners first: stores of an owner can sit in any chunk now.
                foreach (array_chunk($vendors, $chunkSize) as $chunk_vendor) {
                    DB::table('vendors')->insert($chunk_vendor);
                }

                foreach ($chunk_stores as $key => $chunk_store) {
                    foreach ($chunk_store as $store) {
                        $insertedId = DB::table('stores')->insertGetId($store);
                        Helpers::updateStorageTable(get_class(new Store), $insertedId, $store['logo']);
                        Helpers::updateStorageTable(get_class(new Store), $insertedId, $store['cover_photo']);
                        app(StoreService::class)->createSchedule($insertedId);
                    }
                }
                DB::commit();
            } catch (\Exception $e) {
                DB::rollBack();
                info(["line___{$e->getLine()}", $e->getMessage()]);
            return ['error' => translate('messages.Failed to import data'), 'total' => 0];
            }



        return ['error' => null, 'total' => count($stores)];
    }

    /** Update mode. `['error' => ?string, 'total' => int]`. */
    public function panelBulkUpdate(mixed $collections): array
    {
        $email = $collections->pluck('email')->toArray();
        $phone = $collections->pluck('phone')->toArray();


        if (Store::whereIn('email', $email)->orWhereIn('phone', $phone)->doesntExist()
        ) {
            return ['error' => translate('messages.Email or phone doesnt exist at the database'), 'total' => 0];
        }

        $vendors = [];
        $stores = [];
        $vendor = Vendor::orderBy('id', 'desc')->first('id');
        $vendor_id = $vendor ? $vendor->id : 0;
        $store = Store::orderBy('id', 'desc')->first('id');
        $store_id = $store ? $store->id : 0;
        $store_ids = [];
        foreach ($collections as $key => $collection) {
            if ($collection['id'] === '' || $collection['ownerId'] === '' || $collection['ownerFirstName'] === '' || $collection['storeName'] === '' || $collection['phone'] === ''
            || $collection['email'] === '' || $collection['latitude'] === '' || $collection['longitude'] === ''
            || $collection['zone_id'] === '' || $collection['DeliveryTime'] === '' || $collection['logo'] === '') {
            return ['error' => translate('messages.Please fill all required fields'), 'total' => 0];
            }
            if (isset($collection['DeliveryTime']) && explode('-', (string) $collection['DeliveryTime'])[0] > explode('-', (string) $collection['DeliveryTime'])[1]) {
            return ['error' => 'messages.max_delivery_time_must_be_greater_than_min_delivery_time', 'total' => 0];
            }
            if (isset($collection['Comission']) && ($collection['Comission'] < 0 || $collection['Comission'] > 100)) {
            return ['error' => 'messages.Comission_must_be_in_0_to_100', 'total' => 0];
            }

            if (isset($collection['latitude']) && ($collection['latitude'] < -90 || $collection['latitude'] > 90)) {
            return ['error' => 'messages.latitude_must_be_in_-90_to_90', 'total' => 0];
            }
            if (isset($collection['longitude']) && ($collection['longitude'] < -180 || $collection['longitude'] > 180)) {
            return ['error' => 'messages.longitude_must_be_in_-180_to_180', 'total' => 0];
            }
            if (isset($collection['MinimumDeliveryFee']) && ($collection['MinimumDeliveryFee'] < 0)) {
            return ['error' => 'messages.Enter_valid_Minimum_Delivery_Fee', 'total' => 0];
            }
            if (isset($collection['MinimumOrderAmount']) && ($collection['MinimumOrderAmount'] < 0)) {
            return ['error' => 'messages.Enter_valid_Minimum_Order_Amount', 'total' => 0];
            }
            if (isset($collection['PerKmDeliveryFee']) && ($collection['PerKmDeliveryFee'] < 0)) {
            return ['error' => 'messages.Enter_valid_Per_Km_Delivery_Fee', 'total' => 0];
            }
            if (isset($collection['MaximumDeliveryFee']) && ($collection['MaximumDeliveryFee'] < 0)) {
            return ['error' => 'messages.Enter_valid_Maximum_Delivery_Fee', 'total' => 0];
            }

            array_push($vendors, [
                'id' => $collection['ownerId'],
                'f_name' => $collection['ownerFirstName'],
                'l_name' => $collection['ownerLastName'],
                'password' => bcrypt(12345678),
                'phone' => $collection['phone'],
                'email' => $collection['email'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            array_push($stores, [
                'id' => $collection['id'],
                'name' => $collection['storeName'],
                'phone' => $collection['phone'],
                'email' => $collection['email'],
                'logo' => $collection['logo'],
                'cover_photo' => $collection['CoverPhoto'],
                'latitude' => $collection['latitude'],
                'longitude' => $collection['longitude'],
                'address' => $collection['Address'],
                'zone_id' => $collection['zone_id'],
                'module_id' => $collection['module_id'],
                'minimum_order' => $collection['MinimumOrderAmount'],
                'comission' => $collection['Comission'],

                'delivery_time' => (isset($collection['DeliveryTime']) && preg_match('([0-9]+[\-][0-9]+\s[min|hours|days])', $collection['DeliveryTime'])) ? $collection['DeliveryTime'] : '30-40 min',
                'minimum_shipping_charge' => $collection['MinimumDeliveryFee'],
                'per_km_shipping_charge' => $collection['PerKmDeliveryFee'],
                'maximum_shipping_charge' => $collection['MaximumDeliveryFee'],
                'schedule_order' => $collection['ScheduleOrder'] == 'yes' ? 1 : 0,
                'status' => $collection['Status'] == 'active' ? 1 : 0,
                'self_delivery_system' => $collection['SelfDeliverySystem'] == 'active' ? 1 : 0,
                'veg' => $collection['Veg'] == 'yes' ? 1 : 0,
                'non_veg' => $collection['NonVeg'] == 'yes' ? 1 : 0,
                'free_delivery' => $collection['FreeDelivery'] == 'yes' ? 1 : 0,
                'take_away' => $collection['TakeAway'] == 'yes' ? 1 : 0,
                'delivery' => $collection['Delivery'] == 'yes' ? 1 : 0,
                'reviews_section' => $collection['ReviewsSection'] == 'active' ? 1 : 0,
                'pos_system' => $collection['PosSystem'] == 'active' ? 1 : 0,
                'active' => $collection['storeOpen'] == 'yes' ? 1 : 0,
                'featured' => $collection['FeaturedStore'] == 'yes' ? 1 : 0,
                'vendor_id' => $collection['ownerId'],
                'updated_at' => now(),
            ]);
        }

        try {
            $chunkSize = 100;
            $chunk_stores = array_chunk($stores, $chunkSize);
            $chunk_vendors = array_chunk($vendors, $chunkSize);

            DB::beginTransaction();

            foreach ($chunk_stores as $key => $chunk_store) {
                $syncStoreIds = [];
                // password is deliberately not in the update list: the sheet carries no password,
                // so every existing owner was being reset to the 12345678 placeholder.
                DB::table('vendors')->upsert($chunk_vendors[$key], ['id', 'email', 'phone'], ['f_name', 'l_name']);
                foreach ($chunk_store as $store) {
                    if (isset($store['id']) && DB::table('stores')->where('id', $store['id'])->exists()) {
                        DB::table('stores')->where('id', $store['id'])->update($store);
                        $syncStoreIds[] = $store['id'];
                        Helpers::updateStorageTable(get_class(new Store), $store['id'], $store['logo']);
                        Helpers::updateStorageTable(get_class(new Store), $store['id'], $store['cover_photo']);
                    } else {
                        $insertedId = DB::table('stores')->insertGetId($store);
                        Helpers::updateStorageTable(get_class(new Store), $insertedId, $store['logo']);
                        Helpers::updateStorageTable(get_class(new Store), $insertedId, $store['cover_photo']);
                    }
                }
                // DB::table() writes fire no model events, so StoreObserver did not run; an
                // imported zone change would otherwise leave the store's items in the old zone.
                StoreObserver::syncItemZones($syncStoreIds);
            }
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            info(["line___{$e->getLine()}", $e->getMessage()]);
            return ['error' => translate('messages.Failed to import data'), 'total' => 0];
        }


    

        return ['error' => null, 'total' => count($stores)];
    }

    /**
     * Row count and id / date bounds for the bulk screens.
     *
     * Counted over the owners that have a store in this module, which is what the export writes
     * out, so the bounds printed on the form match it.
     */
    public function panelBulkSummary(): array
    {
        return Helpers::bulkDataSummary($this->moduleVendorQuery());
    }

    /**
     * The rows a bulk export covers, as the generator FastExcel streams.
     *
     * Returns null when an id range names no owner -- the screen reports that rather than handing
     * back an empty sheet.
     */
    public function panelBulkExportRows(array $filters): ?iterable
    {
        $moduleId = (int) config('module.current_module_id');
        $type = $filters['type'] ?? null;

        if ($type == 'id_wise' && $this->ownersInIdRange($filters, $moduleId)->isEmpty()) {
            return null;
        }

        $vendors = Vendor::query()
            ->with(['stores'])
            ->when($type == 'date_wise', fn ($query) => $query->whereBetween('created_at', [
                ($filters['from_date'] ?? '').' 00:00:00',
                ($filters['to_date'] ?? '').' 23:59:59',
            ]))
            ->when($type == 'id_wise', fn ($query) => $query->whereBetween('id', [
                $filters['start_id'] ?? null,
                $filters['end_id'] ?? null,
            ]))
            ->whereHas('stores', fn ($query) => $query->where('module_id', $moduleId))
            ->get();

        return app(StoreService::class)->getExportData(Helpers::Export_generator($vendors), $moduleId);
    }

    private function ownersInIdRange(array $filters, int $moduleId): mixed
    {
        return Vendor::with(['stores'])
            ->whereBetween('id', [$filters['start_id'] ?? null, $filters['end_id'] ?? null])
            ->whereHas('stores', fn ($query) => $query->where('module_id', $moduleId))
            ->get();
    }

    private function moduleVendorQuery()
    {
        return Vendor::whereHas('stores', function ($query) {
            $query->where('module_id', config('module.current_module_id'));
        });
    }
}
