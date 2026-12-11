<?php

namespace Modules\Rental\Services\Provider;

use App\CentralLogics\Helpers;
use App\Models\Module;
use App\Models\Store;
use App\Models\Vendor;
use App\Observers\StoreObserver;
use App\Services\BaseService;
use App\Services\Store\StoreService;
use Illuminate\Support\Facades\DB;

/**
 * The admin provider bulk sheet.
 *
 * Lifted out of `Web/Admin/ProviderController` unchanged (doc section 83). Every refusal that used
 * to be a `Toastr::error()` plus `return back()` is now `['error' => <message>, 'total' => 0]`, and
 * a success is `['error' => null, 'total' => <rows>]`; the controller still owns the toast.
 *
 * **Two naming conventions survive in here on purpose, because the screen has them today.** The
 * duplicate checks read `phone` / `email` while every row read uses `Phone` / `Email` /
 * `ProviderName` / `OwnerId`, so a sheet needs both spellings of phone and email to import more
 * than one row -- and no template or export provides that. The shipped
 * `providers_bulk_format.xlsx` uses the Service module's column set, so the update branch is a 500
 * on it (`Undefined array key "OwnerId"`). Recorded as D-86; fixing the sheet contract is a
 * product decision, not part of this move.
 *
 * The owner and provider ids are **predicted** (`$vendor_id + count(...) + 1`,
 * `$store_id + $key + 1`) and the `store_schedule` rows are attached to those predictions rather
 * than to the ids `insertGetId()` hands back a few lines later. Recorded as D-87.
 */
class ProviderBulkService extends BaseService
{
    /** The sheet's own duplicate rows, before anything is written. */
    public function panelBulkDuplicateError(mixed $collections, bool $isImport): ?string
    {
        $duplicate_phones = $collections->duplicates('phone');
        // One owner may have several rows on an import; each provider keeps its own phone.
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



            if (Store::whereIn('phone', $phone)->exists()) {
                return ['error' => translate('messages.Email or phone exists'), 'total' => 0];
            }

            // Rows are matched to owners by email: an existing vendor gets the new provider, a new
            // owner is created once however many rows they have.
            $existingVendorIds = Vendor::whereIn('email', $email)->pluck('id', 'email');
            $sheetVendorIds = [];

            $vendors = [];
            $stores = [];
            $vendor = Vendor::orderBy('id', 'desc')->first('id');
            $vendor_id = $vendor?$vendor->id:0;
            $store = Store::orderBy('id', 'desc')->first('id');
            $store_id = $store?$store->id:0;
            $store_ids = [];
            foreach ($collections as $key => $collection) {
                if ($collection['OwnerFirstName'] === "" || $collection['ProviderName'] === "" || $collection['Phone'] === ""
                    || $collection['Email'] === "" || $collection['Latitude'] === "" || $collection['Longitude'] === ""
                    || $collection['ZoneId'] === "" ||  $collection['PickupTime'] === ""  || $collection['Logo'] === ""  ) {
                return ['error' => translate('messages.Please fill all required fields'), 'total' => 0];
                }
                if(isset($collection['PickupTime']) && (int) explode("-", (string)$collection['PickupTime'])[0] >= (int) (explode("-", (string)$collection['PickupTime'])[1] ?? 0)){
                return ['error' => 'messages.max_pickup_time_must_be_greater_than_min_delivery_time', 'total' => 0];
                }
                if(isset($collection['Comission']) && ($collection['Comission'] < 0 ||  $collection['Comission'] > 100) ) {
                return ['error' => 'messages.Comission_must_be_in_0_to_100', 'total' => 0];
                }

                if(isset($collection['Latitude']) && ($collection['Latitude'] < -90 ||  $collection['Latitude'] > 90 )) {
                return ['error' => 'messages.latitude_must_be_in_-90_to_90', 'total' => 0];
                }
                if(isset($collection['Longitude']) && ($collection['Longitude'] < -180 ||  $collection['Longitude'] > 180 )) {
                return ['error' => 'messages.longitude_must_be_in_-180_to_180', 'total' => 0];
                }



                $ownerId = $existingVendorIds[$collection['Email']] ?? $sheetVendorIds[$collection['Email']] ?? null;
                if ($ownerId === null) {
                    $ownerId = $vendor_id + count($sheetVendorIds) + 1;
                    $sheetVendorIds[$collection['Email']] = $ownerId;
                    // The admin is importing them, so the account is approved (decision #7).
                    $vendors[] = [
                        'id' => $ownerId,
                        'f_name' => $collection['OwnerFirstName'],
                        'l_name' => $collection['OwnerLastName'],
                        'password' => bcrypt(12345678),
                        'phone' => $collection['Phone'],
                        'email' => $collection['Email'],
                        'approval_status' => Vendor::APPROVAL_APPROVED,
                        'status' => 1,
                        'created_at' => now(),
                        'updated_at' => now()
                    ];
                }

                $stores[] = [
                    'name' => $collection['ProviderName'],
                    'phone' => $collection['Phone'],
                    'email' => $collection['Email'],
                    'logo' => $collection['Logo'],
                    'cover_photo' => $collection['CoverPhoto'],
                    'latitude' => $collection['Latitude'],
                    'longitude' => $collection['Longitude'],
                    'address' => $collection['Address'],
                    'zone_id' => $collection['ZoneId'],
                    'module_id' => $collection['ModuleId'],
                    'comission' => $collection['Comission'],

                    'delivery_time' => (isset($collection['PickupTime']) && preg_match('([0-9]+[\-][0-9]+\s[min|hours|days])', $collection['PickupTime'])) ? $collection['PickupTime'] : '30-40 min',
                    'schedule_order' => $collection['ScheduleTrip'] == 'yes' ? 1 : 0,
                    'status' => $collection['Status'] == 'active' ? 1 : 0,
                    'reviews_section' => $collection['ReviewsSection'] == 'active' ? 1 : 0,
                    'active' => $collection['StoreOpen'] == 'yes' ? 1 : 0,
                    'vendor_id' => $ownerId,
                    'approval_status' => Store::APPROVAL_APPROVED,
                    'approved_at' => now(),
                    'pickup_zone_id' => $collection['PickupZoneId'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
                if($module = Module::select('module_type')->where('id', $collection['ModuleId'])->first())
                {
                    if(config('module.'.$module->module_type))
                    {
                        $store_ids[] = $store_id+$key+1;
                    }
                }

            }

            $data = array_map(function($id){
                return array_map(function($item)use($id){
                    return     ['store_id'=>$id,'day'=>$item,'opening_time'=>'00:00:00','closing_time'=>'23:59:59'];
                },[0,1,2,3,4,5,6]);
            },$store_ids);

            try{
                DB::beginTransaction();

                $chunkSize = 100;
                $chunk_stores= array_chunk($stores,$chunkSize);
                // Owners first: an owner's providers can sit in any chunk now.

                foreach (array_chunk($vendors, $chunkSize) as $chunk_vendor) {

                    DB::table('vendors')->insert($chunk_vendor);

                }


                foreach ($chunk_stores as $key => $chunk_store) {
                    foreach ($chunk_store as $store) {
                        $insertedId = DB::table('stores')->insertGetId($store);
                        Helpers::updateStorageTable(get_class(new Store), $insertedId, $store['logo']);
                        Helpers::updateStorageTable(get_class(new Store), $insertedId, $store['cover_photo']);
                    }
                }
                DB::table('store_schedule')->insert(array_merge(...$data));
                DB::commit();
            }catch(\Exception $e)
            {
                DB::rollBack();
                info(["line___{$e->getLine()}",$e->getMessage()]);
                return ['error' => translate('messages.Failed to import data'), 'total' => 0];
            }


        

        return ['error' => null, 'total' => count($stores)];
    }

    /** Update mode. `['error' => ?string, 'total' => int]`. */
    public function panelBulkUpdate(mixed $collections): array
    {
        $email = $collections->pluck('email')->toArray();
        $phone = $collections->pluck('phone')->toArray();

        if(Store::whereIn('email', $email)->orWhereIn('phone', $phone)->doesntExist()
        ){
                return ['error' => translate('messages.Email or phone doesnt exist at the database'), 'total' => 0];
        }


        $vendors = [];
        $stores = [];
        $vendor = Vendor::orderBy('id', 'desc')->first('id');
        $vendor_id = $vendor?$vendor->id:0;
        $store = Store::orderBy('id', 'desc')->first('id');
        $store_id = $store?$store->id:0;
        $store_ids = [];
        foreach ($collections as $key => $collection) {
            if ($collection['id'] === "" || $collection['OwnerId'] === "" || $collection['OwnerFirstName'] === "" || $collection['ProviderName'] === "" || $collection['Phone'] === ""
                || $collection['Email'] === "" || $collection['Latitude'] === "" || $collection['Longitude'] === ""
                || $collection['ZoneId'] === "" ||  $collection['PickupTime'] === ""  || $collection['Logo'] === ""  ) {
                return ['error' => translate('messages.Please fill all required fields'), 'total' => 0];
            }
            if(isset($collection['PickupTime']) && (int) explode("-", (string)$collection['PickupTime'])[0] >= (int) (explode("-", (string)$collection['PickupTime'])[1] ?? 0)){
                return ['error' => 'messages.max_pickup_time_must_be_greater_than_min_pickup_time', 'total' => 0];
            }
            if(isset($collection['Comission']) && ($collection['Comission'] < 0 ||  $collection['Comission'] > 100) ) {
                return ['error' => 'messages.Comission_must_be_in_0_to_100', 'total' => 0];
            }

            if(isset($collection['Latitude']) && ($collection['Latitude'] < -90 ||  $collection['Latitude'] > 90 )) {
                return ['error' => 'messages.latitude_must_be_in_-90_to_90', 'total' => 0];
            }
            if(isset($collection['Longitude']) && ($collection['Longitude'] < -180 ||  $collection['Longitude'] > 180 )) {
                return ['error' => 'messages.longitude_must_be_in_-180_to_180', 'total' => 0];
            }

            $vendors[] = [
                'id' => $collection['OwnerId'],
                'f_name' => $collection['OwnerFirstName'],
                'l_name' => $collection['OwnerLastName'],
                'password' => bcrypt(12345678),
                'phone' => $collection['Phone'],
                'email' => $collection['Email'],
                'created_at' => now(),
                'updated_at' => now()
            ];

            $stores[] = [
                'id' => $collection['id'],
                'name' => $collection['ProviderName'],
                'phone' => $collection['Phone'],
                'email' => $collection['Email'],
                'logo' => $collection['Logo'],
                'cover_photo' => $collection['CoverPhoto'],
                'latitude' => $collection['Latitude'],
                'longitude' => $collection['Longitude'],
                'address' => $collection['Address'],
                'zone_id' => $collection['ZoneId'],
                'module_id' => $collection['ModuleId'],
                'comission' => $collection['Comission'],
                'delivery_time' => (isset($collection['PickupTime']) && preg_match('([0-9]+[\-][0-9]+\s[min|hours|days])', $collection['PickupTime'])) ? $collection['PickupTime'] : '30-40 min',
                'schedule_order' => $collection['ScheduleTrip'] == 'yes' ? 1 : 0,
                'status' => $collection['Status'] == 'active' ? 1 : 0,
                'reviews_section' => $collection['ReviewsSection'] == 'active' ? 1 : 0,
                'active' => $collection['storeOpen'] == 'yes' ? 1 : 0,
                'vendor_id' => $collection['OwnerId'],
                'pickup_zone_id' => $collection['PickupZoneId'],
                'updated_at' => now(),
            ];
        }

        try{
            $chunkSize = 100;
            $chunk_stores= array_chunk($stores,$chunkSize);
            $chunk_vendors= array_chunk($vendors,$chunkSize);


            DB::beginTransaction();

            foreach($chunk_stores as $key=> $chunk_store){
                $syncStoreIds = [];
                // password is deliberately not in the update list: the sheet carries no password,
                // so every existing owner was being reset to the 12345678 placeholder.
                DB::table('vendors')->upsert($chunk_vendors[$key],['id','email','phone'],['f_name','l_name']);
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
        }catch(\Exception $e)
        {
            DB::rollBack();
            info(["line___{$e->getLine()}",$e->getMessage()]);

            return ['error' => translate('messages.Failed to import data'), 'total' => 0];
        }

        return ['error' => null, 'total' => count($stores)];
    }

    /**
     * Row count and id / date bounds for the bulk screens.
     *
     * Counted over the owners that have a provider in this module, which is what the export writes
     * out, so the bounds on the form match it.
     */
    public function panelBulkSummary(): array
    {
        return Helpers::bulkDataSummary($this->moduleProviderQuery());
    }

    /** The rows a bulk export covers, as the generator FastExcel streams. */
    public function panelBulkExportRows(array $filters): iterable
    {
        $moduleId = (int) config('module.current_module_id');

        $vendors = Vendor::query()
            ->with(['stores'])
            ->when(($filters['type'] ?? null) == 'date_wise', fn ($query) => $query->whereBetween('created_at', [
                ($filters['from_date'] ?? '').' 00:00:00',
                ($filters['to_date'] ?? '').' 23:59:59',
            ]))
            ->when(($filters['type'] ?? null) == 'id_wise', fn ($query) => $query->whereBetween('id', [
                $filters['start_id'] ?? null,
                $filters['end_id'] ?? null,
            ]))
            ->whereHas('stores', fn ($query) => $query->where('module_id', $moduleId))
            ->get();

        return app(StoreService::class)->getExportData(Helpers::Export_generator($vendors), $moduleId);
    }

    private function moduleProviderQuery()
    {
        return Vendor::whereHas('stores', function ($query) {
            $query->where('module_id', config('module.current_module_id'));
        });
    }
}
