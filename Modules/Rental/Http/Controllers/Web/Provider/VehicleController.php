<?php

namespace Modules\Rental\Http\Controllers\Web\Provider;

use App\Support\Vendor\StoreContext;
use App\Traits\Report\ExportRowFormatTrait;
use App\Models\Store;
use Brian2694\Toastr\Facades\Toastr;
use Modules\Rental\Services\Vehicle\VehiclePriceService;
use Modules\Rental\Services\Vehicle\VehicleService;
use Modules\Rental\Services\Vehicle\VehicleReviewService;
use Modules\Rental\Support\VehicleFormInput;
use Modules\Rental\Support\VehiclePricingInput;
use Illuminate\Contracts\Support\Renderable;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Application;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Config;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Rental\Entities\Vehicle;
use Modules\Rental\Entities\VehicleBrand;
use Modules\Rental\Entities\VehicleCategory;
use Modules\Rental\Entities\VehicleIdentity;
use Modules\Rental\Entities\VehicleReview;
use Modules\Rental\Exports\VehicleExport;
use Modules\Rental\Exports\VehicleReviewExport;
use OpenSpout\Common\Exception\InvalidArgumentException;
use OpenSpout\Common\Exception\IOException;
use OpenSpout\Common\Exception\UnsupportedTypeException;
use OpenSpout\Writer\Exception\WriterNotOpenedException;
use Rap2hpoutre\FastExcel\FastExcel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use App\Support\Storage\FileStorage;

class VehicleController extends Controller
{
    use ExportRowFormatTrait;
    private Vehicle $vehicle;
    private VehicleCategory $vehicleCategory;
    private VehicleBrand $vehicleBrand;
    private VehicleIdentity $vehicleIdentity;
    private VehicleReview $vehicleReview;
    private Store $store;

    public function __construct(Vehicle $vehicle, VehicleCategory $vehicleCategory, VehicleBrand $vehicleBrand, Store $store, VehicleIdentity $vehicleIdentity, VehicleReview $vehicleReview)
    {
        $this->vehicle = $vehicle;
        $this->store = $store;
        $this->vehicleCategory = $vehicleCategory;
        $this->vehicleBrand = $vehicleBrand;
        $this->vehicleIdentity = $vehicleIdentity;
        $this->vehicleReview = $vehicleReview;
    }

    /**
     * Display a listing of the resource.
     * @param Request $request
     * @return Renderable
     */
    public function index(Request $request): Renderable
    {
        $providerId = StoreContext::id();

        $vehicles = app(VehicleService::class)->panelListQuery($request->only(['search', 'category_id', 'brand_id', 'vehicle_type']), $providerId)
            ->with(['category', 'brand', 'prices'])
            ->paginate(config('default_pagination'));
        // One store: share the already-hydrated vendor store (with its flow settings) for Start From.
        if ($store = StoreContext::store()) {
            $store->loadMissing('storeConfig');
            $vehicles->getCollection()->each->setRelation('provider', $store);
        }

        $categories = $this->vehicleCategory->ofStatus(1)->get();
        $brands = $this->vehicleBrand->ofStatus(1)->get();
        $language = getWebConfig('language');
        $defaultLang = str_replace('_', '-', app()->getLocale());

        return view('rental::provider.vehicle.list', compact('vehicles', 'language', 'defaultLang', 'categories', 'brands'));
    }

    /**
     * Show the form for creating a new resource.
     * @return Renderable
     */
    public function create(): Renderable|RedirectResponse
    {

        if(!StoreContext::store()->item_section)
        {
            Toastr::error(translate('messages.Your vehicle upload limit is over'));
            return back();
        }
        $categories = $this->vehicleCategory->ofStatus(1)->latest()->get();
        $brands = $this->vehicleBrand->ofStatus(1)->latest()->get();
        $allowedTripTypes = VehiclePricingInput::allowedTypes($this->store->find(StoreContext::id()));

        return view('rental::provider.vehicle.create', compact('categories', 'brands', 'allowedTripTypes'));
    }

    /**
     * Store a newly created resource in storage.
     * @param Request $request
     * @return RedirectResponse
     */


    private function checkVehicleLimit($store){
        if(!$store->item_section)
        {
            return ['message' => translate('Your vehicle upload limit is over')];
        }

        if ( $store->store_business_model == 'subscription' ) {
            $store_sub = $store?->effective_subscription;
            if (isset($store_sub)) {
                if ($store_sub->max_product != "unlimited" && $store_sub->max_product > 0 ) {
                    $total_item= $this->vehicle->where('provider_id', $store->id)->count()+1;
                    if ( $total_item >= $store_sub->max_product){
                        $store->item_section = 0;
                        $store->save();
                    }
                }
            } else{
                return ['message' => translate('You are not subscribed to any package')];

            }
        }elseif( $store->store_business_model == 'unsubscribed'){
            return ['message' => translate('You are not subscribed to any package')];
        }

        return null;
    }



    public function store(Request $request): RedirectResponse
    {

        $checkVehicleLimit= data_get($this->checkVehicleLimit(StoreContext::store()) , 'message',null);
            if ($checkVehicleLimit) {
                Toastr::error($checkVehicleLimit);
                return back();
            };

        $request->validate(VehicleFormInput::rules($request, null, false), VehicleFormInput::messages(), VehicleFormInput::attributes());

        // Rates, flow switches and discounts are read and checked the same way for every vehicle form,
        // limited to the trip types the platform and this store allow.
        if ($pricingErrors = VehiclePricingInput::errors($request, $this->store->find(StoreContext::id()))) {
            return back()->withErrors($pricingErrors)->withInput();
        }

        if ($request->has('thumbnail')) {
            $thumbnailName = FileStorage::upload('vehicle/', $request->file('thumbnail'));
        } else {
            $thumbnailName = 'def.png';
        }

        $imagesNames = [];
        if (!empty($request->file('images'))) {
            foreach ($request->images as $img) {
                $image = FileStorage::upload('vehicle/', $img);
                $imagesNames[] = ['img' => $image, 'storage' => FileStorage::getDisk()];
            }
            $image = json_encode($imagesNames);
        } else {
            $image = json_encode([]);
        }

        $vehicleDocuments = [];
        if (!empty($request->file('documents'))) {
            foreach ($request->documents as $img) {
                $extension = $img->getClientOriginalExtension();
                $documents = FileStorage::upload('vehicle/', $img);
                $vehicleDocuments[] = ['img' => $documents, 'storage' => FileStorage::getDisk()];
            }
            $documents = json_encode($vehicleDocuments);
        } else {
            $documents = json_encode([]);
        }

        $providerId = StoreContext::id();
        $providerZoneId = $this->store->where('id', $providerId)->value('zone_id') ?? 0;
        $vehicles = $request->input('vehicle');
        $vinNumbers = $vehicles['vin_number'];
        $licensePlateNumbers = $vehicles['license_plate_number'];

        $vehicle = $this->vehicle;
        $vehicle->name = $request->name[array_search('default', $request->lang)];
        $vehicle->description = $request->description[array_search('default', $request->lang)];
        $vehicle->zone_id = $providerZoneId;
        $vehicle->provider_id = $providerId;
        $vehicle->brand_id = $request->brand_id;
        $vehicle->category_id = $request->category_id;
        $vehicle->model = $request->model;
        $vehicle->type = $request->type;
        $vehicle->engine_capacity = $request->engine_capacity;
        $vehicle->engine_power = $request->engine_power;
        $vehicle->seating_capacity = $request->seating_capacity;
        $vehicle->air_condition = $request->air_condition ? 1 : 0;
        $vehicle->multiple_vehicles = $request->multiple_vehicles ? 1 : 0;
        $vehicle->fuel_type = $request->fuel_type;
        $vehicle->transmission_type = $request->transmission_type;
        $vehicle->tag = json_encode($request->tag);
        $vehicle->thumbnail = $thumbnailName;
        $vehicle->images = $image;
        $vehicle->documents = $documents;
        $vehicle->save();
        app(VehiclePriceService::class)->sync($vehicle, VehiclePricingInput::fromRequest($request));

        if (!empty($vinNumbers[0]) && !empty($licensePlateNumbers[0])){
            foreach ($vinNumbers as $index => $vin) {
                $licensePlate = $licensePlateNumbers[$index];

                if (!empty($vin) && !empty($licensePlate)) {
                    $this->vehicleIdentity->create([
                        'vehicle_id' => $vehicle->id,
                        'provider_id' => $vehicle->provider_id,
                        'vin_number' => $vin,
                        'license_plate_number' => $licensePlate,
                    ]);
                }
            }
        }

        app(VehicleService::class)->syncPanelTranslations($request, $vehicle);

        $this->addOrUpdateMetaData($request, $vehicle->id);
        Toastr::success(translate('Added successfully'));
        // A provider with no pickup zone is skipped by searches filtered by pickup zone.
        if (StoreContext::store()?->pickupZoneIds() === []) {
            session()->flash('pickup_zone_prompt', route('vendor.business-settings.store-setup'));
        }

        // To the list, as update() already does: back() redrew the empty form, which read as if
        // nothing had been saved (Vendor-35).
        return to_route('vendor.vehicle.list');
    }

    /**
     * The wizard's check on Next/Save: the same VIN and plate rules as save, so a duplicate is
     * caught before the page reloads and loses the chosen images. Laravel answers 422 on failure.
     */
    public function checkIdentities(Request $request, $id = null): JsonResponse
    {
        $vehicle = $id ? $this->vehicle->ofProvider(StoreContext::id())->findOrFail($id) : null;

        $request->validate(VehicleFormInput::identityRules($vehicle?->id), VehicleFormInput::messages(), VehicleFormInput::attributes());

        return response()->json(['ok' => true]);
    }

    /**
     * Show the form for editing the specified resource.
     * @param int $id
     * @return Renderable
     */
    public function edit($id): Renderable
    {

        $vehicle = $this->vehicle->ofProvider(StoreContext::id())->withoutGlobalScope('translate')->with(['translations', 'prices', 'vehicleIdentities', 'seoData'])->findOrFail($id);
        // The vehicle's current brand and category stay listed even if switched off since.
        $categories = $this->vehicleCategory->where(fn ($query) => $query->where('status', 1)->orWhere('id', $vehicle->category_id))->latest()->get();
        $brands = $this->vehicleBrand->where(fn ($query) => $query->where('status', 1)->orWhere('id', $vehicle->brand_id))->latest()->get();
        $allowedTripTypes = VehiclePricingInput::allowedTypes($this->store->find($vehicle->provider_id));

        return view('rental::provider.vehicle.edit', compact('vehicle', 'categories', 'brands', 'allowedTripTypes'));
    }

    /**
     * Update the specified resource in storage.
     * @param Request $request
     * @param int $id
     * @return RedirectResponse
     */
    public function update(Request $request, $id): RedirectResponse
    {
        $vehicle = $this->vehicle->ofProvider(StoreContext::id())->with('prices')->findOrFail($id);

        $request->validate(
            VehicleFormInput::rules($request, $vehicle->id, false, $vehicle->only(['brand_id', 'category_id'])),
            VehicleFormInput::messages(),
            VehicleFormInput::attributes()
        );

        // Rates, flow switches and discounts are read and checked the same way for every vehicle form;
        // fares saved before a type was switched off may come back unchanged.
        if ($pricingErrors = VehiclePricingInput::errors($request, $this->store->find($vehicle->provider_id), $vehicle)) {
            return back()->withErrors($pricingErrors)->withInput();
        }

        if ($request->hasFile('thumbnail')) {
            $thumbnailName = FileStorage::upload('vehicle/', $request->file('thumbnail'));
            // The replaced file stays while a past trip still shows it.
            app(VehicleService::class)->deleteUnusedImages($vehicle->id, [$vehicle->thumbnail]);
        } else {
            $thumbnailName = $vehicle->thumbnail;
        }

        $imagesNames = !empty($vehicle->images) ? json_decode($vehicle->images, true) : [];

        if ($request->filled('removed_images')) {
            $removedImages = json_decode($request->input('removed_images'), true);

            // The names come from the request, so only one of this vehicle's own files may be
            // deleted -- anything else under vehicle/ would include other stores' images.
            $ownImages = array_column($imagesNames, 'img');
            foreach ((array) $removedImages as $removedImage) {
                if (! in_array($removedImage, $ownImages, true)) {
                    continue;
                }

                $imagesNames = array_filter($imagesNames, function ($image) use ($removedImage) {
                    return $image['img'] !== $removedImage;
                });

                app(VehicleService::class)->deleteUnusedImages($vehicle->id, [$removedImage]);
            }
        }

        if (!empty($request->file('images'))) {
            foreach ($request->images as $img) {
                $image = FileStorage::upload('vehicle/', $img);
                $imagesNames[] = ['img' => $image, 'storage' => FileStorage::getDisk()];
            }
        }

        $image = json_encode(array_values($imagesNames));


        $docNames = !empty($vehicle->documents) ? json_decode($vehicle->documents, true) : [];

        if ($request->filled('removed_documents')) {
            $removedDocs = json_decode($request->input('removed_documents'), true);

            $ownDocs = array_column($docNames, 'img');
            foreach ((array) $removedDocs as $removedDoc) {
                if (! in_array($removedDoc, $ownDocs, true)) {
                    continue;
                }

                $docNames = array_filter($docNames, function ($image) use ($removedDoc) {
                    return $image['img'] !== $removedDoc;
                });

                FileStorage::delete('vehicle/', $removedDoc);
            }
        }

        if (!empty($request->file('documents'))) {
            foreach ($request->documents as $doc) {
                $extension = $doc->getClientOriginalExtension();
                $file= FileStorage::update('vehicle/', $vehicle->images, $doc);
                $docNames[] = ['img' => $file, 'storage' => FileStorage::getDisk()];
            }
        }

        $documents = json_encode(array_values($docNames));

        $providerId = StoreContext::id();
        $providerZoneId = $this->store->where('id', $providerId)->value('zone_id') ?? 0;
        $vehicles = $request->input('vehicle');
        $vinNumbers = $vehicles['vin_number'];
        $licensePlateNumbers = $vehicles['license_plate_number'];

        $vehicle->name = $request->name[array_search('default', $request->lang)];
        $vehicle->description = $request->description[array_search('default', $request->lang)];
        $vehicle->zone_id = $providerZoneId;
        $vehicle->provider_id = $providerId;
        $vehicle->brand_id = $request->brand_id;
        $vehicle->category_id = $request->category_id;
        $vehicle->model = $request->model;
        $vehicle->type = $request->type;
        $vehicle->engine_capacity = $request->engine_capacity;
        $vehicle->engine_power = $request->engine_power;
        $vehicle->seating_capacity = $request->seating_capacity;
        $vehicle->air_condition = $request->air_condition ? 1 : 0;
        $vehicle->multiple_vehicles = $request->multiple_vehicles ? 1 : 0;
        $vehicle->fuel_type = $request->fuel_type;
        $vehicle->transmission_type = $request->transmission_type;
        $vehicle->tag = json_encode($request->tag);
        $vehicle->thumbnail = $thumbnailName;
        $vehicle->images = $image;
        $vehicle->documents = $documents;
        $vehicle->update();
        app(VehiclePriceService::class)->sync($vehicle, VehiclePricingInput::fromRequest($request, $this->store->find($vehicle->provider_id), $vehicle));

        $existingRecords = $this->vehicleIdentity->where('vehicle_id', $vehicle->id)->get();

        $validVinNumbers = [];

        foreach ($vinNumbers as $index => $vin) {
            $licensePlate = $licensePlateNumbers[$index];

            if (!empty($vin) && !empty($licensePlate)) {
                $validVinNumbers[] = $vin;

                $existingRecord = $this->vehicleIdentity->where('vehicle_id', $vehicle->id)
                    ->where('vin_number', $vin)
                    ->first();

                if ($existingRecord) {
                    $existingRecord->update([
                        'license_plate_number' => $licensePlate,
                    ]);
                } else {
                    $this->vehicleIdentity->create([
                        'vehicle_id' => $vehicle->id,
                        'provider_id' => $vehicle->provider_id,
                        'vin_number' => $vin,
                        'license_plate_number' => $licensePlate,
                    ]);
                }
            }
        }

        foreach ($existingRecords as $record) {
            if (!in_array($record->vin_number, $validVinNumbers)) {
                $record->delete();
            }
        }


        app(VehicleService::class)->syncPanelTranslations($request, $vehicle);
        $this->addOrUpdateMetaData($request, $vehicle->id);
        Toastr::success(translate('Updated successfully'));
        return to_route('vendor.vehicle.list');
    }

    /**
     * Show the specified resource.
     * @param int $id
     * @return Renderable
     */
    public function details(int $id): Renderable
    {

        $data['vehicle'] = $this->vehicle->ofProvider(StoreContext::id())->withAllTranslations()->withStorage()->with(['provider.storage', 'reviews', 'brand.storage', 'category.storage', 'vehicleIdentities', 'prices'])->findOrFail($id);
        // details.blade.php reads $vehicle->provider, which lazy-loads the Store the
        // authenticated vendor already has hydrated. Share the instance when it matches.
        $provider = StoreContext::store();
        if ($provider && (int) $data['vehicle']->provider_id === (int) $provider->id) {
            $data['vehicle']->setRelation('provider', $provider);
        }
        $data['vehicleReview'] = app(VehicleReviewService::class)
            ->panelQuery(['vehicle_id' => $id, 'provider_id' => StoreContext::id()] + request()->only(['sort', 'direction']))
            ->with(['vehicle.storage', 'customer.storage'])
            ->paginate(config('default_pagination'))->withQueryString();

        $data['totalRating'] = $data['vehicle']->reviews->sum('rating');
        $data['avgRating'] = number_format((float) $data['vehicle']->reviews->avg('rating'), 1);
        // Every review, as the table below lists them.
        $data['totalReviews'] = $data['vehicle']->reviews->count();
        $data['excellentCount'] = $data['vehicle']->reviews->where('rating', 5)->count();
        $data['goodCount'] = $data['vehicle']->reviews->where('rating', 4)->count();
        $data['averageCount'] = $data['vehicle']->reviews->where('rating', 3)->count();
        $data['belowAverageCount'] = $data['vehicle']->reviews->where('rating', 2)->count();
        $data['poorCount'] = $data['vehicle']->reviews->where('rating', 1)->count();

        $data['language'] = getWebConfig('language') ?? [];
        $data['defaultLang'] = str_replace('_', '-', app()->getLocale());
        $data['showReviews'] = app(VehicleReviewService::class)->panelAllowed();
        return view('rental::provider.vehicle.details', $data);
    }

    /**
     * @param Request $request
     * @param $id
     * @return RedirectResponse
     */
    public function status(Request $request, $id): RedirectResponse
    {
        $vehicle = $this->vehicle->ofProvider(StoreContext::id())->find($id);

        if (!$vehicle) {
            Toastr::error(translate('No data found'));
            return back();
        }

        $status= !$vehicle->status;
        if ($status && $vehicle->admin_suspended) {
            Toastr::error(translate('messages.Suspended by admin. Contact admin to turn this vehicle on'));
            return back();
        }
        if(StoreContext::store()->product_uploaad_check !== null && !in_array(StoreContext::store()->product_uploaad_check,['unlimited' ,'commission']) && StoreContext::store()->product_uploaad_check >= 0 && $status == 1 ){
            Toastr::error(translate('messages.Your current package does not allow to activate more than allocated vehicles in your package'));
            return back();
        }
        $vehicle->update(['status' => !$vehicle->status]);

        Toastr::success(translate('Updated successfully'));
        return back();
    }

    /**
     * @param Request $request
     * @param $id
     * @return RedirectResponse
     */
    public function reviewStatus(Request $request, $id): RedirectResponse
    {
        $vehicleReview = $this->vehicleReview->where('provider_id', StoreContext::id())->find($id);

        if (!$vehicleReview) {
            Toastr::error(translate('No data found'));
            return back();
        }

        $vehicleReview->update(['status' => !$vehicleReview->status]);
        app(VehicleService::class)->recomputeRating($vehicleReview->vehicle_id);

        Toastr::success(translate('Updated successfully'));
        return back();
    }

    /**
     * @param Request $request
     * @param $id
     * @return RedirectResponse
     */
    public function newTag(Request $request, $id): RedirectResponse
    {
        $vehicle = $this->vehicle->ofProvider(StoreContext::id())->find($id);

        if (!$vehicle) {
            Toastr::error(translate('No data found'));
            return back();
        }

        $vehicle->update(['new_tag' => !$vehicle->new_tag]);

        Toastr::success(translate('Updated successfully'));
        return back();
    }

    /**
     * @param Request $request
     * @param $id
     * @return RedirectResponse
     */
    public function destroy(Request $request, $id): RedirectResponse
    {
        $vehicle = $this->vehicle->ofProvider(StoreContext::id())->find($id);

        if (!$vehicle) {
            Toastr::error(translate('messages.Failed to delete vehicle'));
            return back();
        }

        if (app(VehicleService::class)->hasOpenTrips($vehicle->id)) {
            Toastr::error(translate('messages.This vehicle has pending or running trips and can not be deleted'));
            return back();
        }

        // Identities, translations and files go with it; images a past trip still shows are kept.
        app(VehicleService::class)->delete($vehicle);

        Toastr::success(translate('Deleted successfully'));
        if ($request->vehicle_list){
            return to_route('vendor.vehicle.list');
        }
        return back();
    }

    /**
     * @param Request $request
     * @return \Symfony\Component\HttpFoundation\BinaryFileResponse
     */
    public function export(Request $request): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $providerId = StoreContext::id();
        $vehicles = app(VehicleService::class)->panelListQuery($request->only(['search', 'category_id', 'brand_id', 'vehicle_type']), $providerId)
            ->with(['category', 'brand', 'prices'])
            ->get();
        if ($store = StoreContext::store()) {
            $store->loadMissing('storeConfig');
            $vehicles->each->setRelation('provider', $store);
        }

        $data = [
            'data' => $vehicles,
            'search' => $request['search'] ?? null,
        ];

        if ($request['type'] == 'csv') {
            return Excel::download(new VehicleExport($data), 'Vehicles.csv');
        }
        return Excel::download(new VehicleExport($data), 'Vehicles.xlsx');
    }



    /**
     * @param Request $request
     * @return BinaryFileResponse
     */
    public function reviewExport(Request $request): BinaryFileResponse
    {
        // The rows and order of the table the export was asked from: one vehicle's reviews (Vehicle
        // Details; none means an empty file) or the review list with its search.
        $forVehicle = $request->has('vehicle_id');
        $filters = ['provider_id' => StoreContext::id()] + $request->only(['search', 'sort', 'direction']);
        if ($forVehicle) {
            $filters['vehicle_id'] = $request->input('vehicle_id');
        }
        $reviews = app(VehicleReviewService::class)->panelQuery($filters)
            ->with(['customer', 'vehicle'])
            ->get();

        $data = [
            'data' => $reviews,
            'search' => is_string($request['search']) ? $request['search'] : null,
            'columns' => $forVehicle ? VehicleReviewExport::VENDOR_VEHICLE : VehicleReviewExport::VENDOR_LIST,
            'vehicleName' => $forVehicle ? $this->vehicle->ofProvider(StoreContext::id())->where('id', $request->input('vehicle_id'))->value('name') : null,
        ];

        if ($request['type'] == 'csv') {
            return Excel::download(new VehicleReviewExport($data), 'Vehicle-reviews.csv');
        }
        return Excel::download(new VehicleReviewExport($data), 'Vehicle-reviews.xlsx');
    }

    /**
     * @return View|Application|Factory
     */
    public function bulkImportIndex(): View|Application|Factory
    {
        return view('rental::provider.vehicle.bulk-import', [
            'summary' => app(VehicleService::class)->bulkSummary(StoreContext::id()),
        ]);
    }

    /**
     * @param Request $request
     * @return RedirectResponse
     */
    public function bulkImportData(Request $request): RedirectResponse
    {
        $request->validate([
            'products_file' => 'required|max:'.(MAX_FILE_SIZE * 1024)
        ]);

        try {
            $collections = (new FastExcel)->import($request->file('products_file'));
        } catch (\Exception $exception) {
            Toastr::error(translate('messages.You have uploaded a wrong format file'));
            return back();
        }

        $isImport = $request->button == 'import';
        $vehicles = app(VehicleService::class);

        $result = $isImport
            ? $vehicles->panelBulkInsert($collections, StoreContext::id())
            : $vehicles->panelBulkUpdate($collections, StoreContext::id());

        if ($result['error']) {
            Toastr::error($result['error']);
            return back();
        }

        // The two modes report different nouns; that is how both screens have always read.
        Toastr::success(translate($isImport ? 'messages.Product imported successfully' : 'messages.Vehicle imported successfully')
            . '. ' . translate('messages.Total') . ': ' . $result['total']);

        return back();
    }

    /**
     * @return View|Application|Factory|\Illuminate\Contracts\Foundation\Application
     */
    public function bulkExportIndex(): View|Application|Factory|\Illuminate\Contracts\Foundation\Application
    {
        return view('rental::provider.vehicle.bulk-export', [
            'summary' => app(VehicleService::class)->bulkSummary(StoreContext::id()),
        ]);
    }

    /**
     * @param Request $request
     * @return StreamedResponse|string
     * @throws IOException
     * @throws InvalidArgumentException
     * @throws UnsupportedTypeException
     * @throws WriterNotOpenedException
     */
    public function bulkExportData(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse|string
    {
        $request->validate([
            'type' => 'required',
            'start_id' => 'required_if:type,id_wise',
            'end_id' => 'required_if:type,id_wise',
            'from_date' => 'required_if:type,date_wise',
            'to_date' => 'required_if:type,date_wise'
        ]);

        $rows = app(VehicleService::class)->bulkExportRows(
            $request->only(['type', 'start_id', 'end_id', 'from_date', 'to_date']),
            StoreContext::id()
        );

        return (new FastExcel(self::formatExportVehicles($rows, Config::get('module.current_module_type'))))->download('Vehicles.xlsx');
    }

    /** Kept as this screen's own name; the row itself is written by VehicleService. */
    private function addOrUpdateMetaData(Request $request, $item_id)
    {
        app(VehicleService::class)->saveSeoData($request, $item_id);

        return true;
    }

}
