<?php

namespace App\Http\Controllers\Admin\Vendor;

use App\Services\System\DateTimeFormatService;
use App\Services\System\ValidationErrorService;



use App\Contracts\Repositories\VendorRepositoryInterface;
use App\Contracts\Repositories\ZoneRepositoryInterface;
use App\Enums\ViewPaths\Admin\Vendor as VendorViewPath;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Admin\Vendor\AdminStoreAddRequest;
use App\Http\Requests\Admin\Vendor\VendorAddRequest;
use App\Http\Requests\Admin\Vendor\VendorUpdateRequest;
use App\Models\Store;
use App\Models\Vendor;
use App\Services\Store\StoreApprovalService;
use App\Services\System\BusinessSettingService;
use App\Services\Store\StoreService;
use App\Services\Vendor\VendorApprovalService;
use App\Services\Vendor\VendorManagementService;
use App\Services\System\ModuleService;
use App\Services\Vendor\VendorSettingsService;
use App\Services\Zone\ZoneService;
use App\Services\Payment\WithdrawRequestService;
use App\Support\Vendor\VendorSettingsMap;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Http\Requests\Panel\Admin\Vendor\AddSlotRequest;
use App\Http\Requests\Panel\Admin\Vendor\AddStoreRequest;
use App\Http\Requests\Vendor\Business\BusinessStoreRequest;
use Illuminate\View\View;

/**
 * Users › Vendor Management (Documentation/multi-store/multi-store-implementation.md, Phase 2).
 * A vendor is the account that owns stores across modules, so this section sits outside the
 * module switcher.
 */
class VendorManagementController extends BaseController
{
    public function __construct(
        protected VendorRepositoryInterface $vendorRepo,
        protected ZoneRepositoryInterface $zoneRepo,
        protected VendorManagementService $vendorService,
        protected VendorApprovalService $vendorApproval,
        protected StoreApprovalService $storeApproval,
        protected VendorSettingsService $vendorSettings,
        protected ModuleService $moduleService,
    ) {
    }

    public function index(?Request $request): View
    {
        $vendors = $this->vendorRepo->getListWhere(
            searchValue: $request['search'],
            filters: ['approval_status' => Vendor::APPROVAL_APPROVED],
            relations: ['zone:id,name', 'storage'],
            dataLimit: $this->perPage($request),
        );

        return view(VendorViewPath::INDEX[VIEW], compact('vendors'));
    }

    public function getRequestListView(Request $request): View
    {
        $tab = in_array($request['tab'], ['pending', 'denied'], true) ? $request['tab'] : 'all';
        // "All" is the open requests -- pending and denied -- so the screen opens on what needs an
        // answer. There is no Approved tab: it filtered `approval_status = approved`, which is the
        // same filter All Vendors uses (index() above), so it listed exactly the same set, and
        // nothing on a vendor row records whether the account was ever a request at all.
        $statuses = match ($tab) {
            'pending' => [Vendor::APPROVAL_PENDING],
            'denied' => [Vendor::APPROVAL_DENIED],
            default => [Vendor::APPROVAL_PENDING, Vendor::APPROVAL_DENIED],
        };

        $vendors = $this->vendorRepo->getListWhere(
            searchValue: $request['search'],
            filters: ['approval_status' => $statuses],
            relations: ['zone:id,name', 'storage'],
            dataLimit: $this->perPage($request),
        );

        $tabs = [
            'all' => translate('All'),
            'pending' => translate('messages.Pending'),
            'denied' => translate('Reject'),
        ];

        return view(VendorViewPath::REQUEST[VIEW], compact('vendors', 'tab', 'tabs'));
    }

    public function getAddView(): View
    {
        $zones = $this->zoneRepo->getList(dataLimit: 'all');

        return view(VendorViewPath::ADD[VIEW], compact('zones'));
    }

    public function add(VendorAddRequest $request): RedirectResponse
    {
        $vendor = $this->vendorRepo->add(data: $this->vendorService->getAddData($request->validated()));

        Toastr::success(translate('messages.Vendor added successfully'));

        return redirect()->route('admin.users.vendor.view', $vendor->id);
    }

    /** ?approve=1 is the request drawer's "Edit & Approve": save and approve in one step. */
    public function getUpdateView(string|int $id): View|RedirectResponse
    {
        $vendor = $this->vendorRepo->getFirstWhere(params: ['id' => $id]);

        if (! $vendor) {
            Toastr::warning(translate('No data found'));

            return back();
        }

        $zones = $this->zoneRepo->getList(dataLimit: 'all');

        return view(VendorViewPath::UPDATE[VIEW], compact('vendor', 'zones'));
    }

    public function update(VendorUpdateRequest $request, string|int $id): RedirectResponse
    {
        $vendor = $this->vendorRepo->update(id: $id, data: $this->vendorService->getUpdateData($request->validated()));

        if ($request->boolean('approve') && ! $vendor->isApproved()) {
            $this->vendorApproval->approve($vendor);
            Toastr::success(translate('messages.Vendor updated and approved'));

            return redirect()->route('admin.users.vendor.view', $vendor->id);
        }

        Toastr::success(translate('messages.Vendor updated successfully'));

        return redirect()->route('admin.users.vendor.view', $vendor->id);
    }

    public function view(Request $request, string|int $id): View|RedirectResponse
    {
        $vendor = $this->vendorRepo->getFirstWhere(params: ['id' => $id], relations: ['zone:id,name', 'storage']);

        if (! $vendor) {
            Toastr::warning(translate('No data found'));

            return back();
        }

        $tab = in_array($request['tab'], ['requests', 'settings', 'transactions'], true) ? $request['tab'] : 'stores';
        $overview = $this->vendorService->overview($vendor);

        // The vendor's money across all their stores — one wallet (decision #17), as the store
        // pages' Transaction tab shows it for one store.
        if ($tab === 'transactions') {
            // Withdraw is the vendor wallet's own history (WithdrawRequestService::
            // getVendorWalletHistory): the withdraw requests and every subscription paid from the
            // wallet, so this tab and the vendor's Wallet page list the same rows.
            $withdraws = fn (int $page, int $perPage) => app(WithdrawRequestService::class)
                ->getVendorWalletHistory((int) $vendor->id, ['per_page' => $perPage, 'page' => $page]);
            $queries = [
                'cash' => $this->vendorService->cashTransactionsQuery($vendor),
                'digital' => $this->vendorService->digitalTransactionsQuery($vendor),
                'withdraw' => null,
            ];
            $sub_tab = array_key_exists($request['sub_tab'], $queries) ? $request['sub_tab'] : 'cash';
            $transactions = ($sub_tab === 'withdraw'
                ? $withdraws((int) $request->input('page', 1), (int) config('default_pagination'))
                : $queries[$sub_tab]->paginate(config('default_pagination')))->withQueryString();
            $transactionCounts = collect($queries)->map(fn ($query, $name) => match (true) {
                $name === $sub_tab => $transactions->total(),
                $name === 'withdraw' => $withdraws(1, 1)->total(),
                default => $query->count(),
            })->all();

            return view(VendorViewPath::VIEW[VIEW], compact('vendor', 'overview', 'tab', 'sub_tab', 'transactions', 'transactionCounts'));
        }

        if ($tab === 'settings') {
            $config = $this->vendorSettings->configFor($vendor);
            $slots = $this->vendorService->scheduleSlots($vendor);

            // Per-vendor website builder is only a question worth asking while the feature is on
            // for the platform: the addon published, and the switch on Business settings > Vendor
            // turned on. Same test the vendor panel and the vendor API already make.
            $builderAvailable = addon_published_status('Builder')
                && app(BusinessSettingService::class)->value('admin_website_builder_status') == 1;

            // A vendor with only online shops (always open) has no store for the common hours to apply to.
            $showHours = $this->vendorSettings->usesCommonHours($vendor);

            return view(VendorViewPath::VIEW[VIEW], compact('vendor', 'overview', 'tab', 'config', 'slots', 'builderAvailable', 'showHours'));
        }

        // Stores of every module: read past the module/zone global scopes.
        $stores = $this->vendorService->storesOfVendorPage($vendor, $tab, $request);

        return view(VendorViewPath::VIEW[VIEW], compact('vendor', 'overview', 'stores', 'tab') + ['rows' => $this->vendorService->storeRows($stores)]);
    }

    public function getRequestDrawer(string|int $id): View
    {
        $vendor = $this->vendorRepo->getFirstWhere(params: ['id' => $id], relations: ['zone', 'storage']);
        abort_unless($vendor, 404);
        $requestDate = app(DateTimeFormatService::class)->dateTime($vendor->created_at);

        return view(VendorViewPath::REQUEST_DRAWER[VIEW], compact('vendor', 'requestDate'));
    }

    public function getStoreDrawer(string|int $storeId): View
    {
        $store = $this->vendorService->findStoreWithRelationsOrFail($storeId);

        return view(VendorViewPath::STORE_DRAWER[VIEW], [
            'store' => $store,
            'vendorApproved' => (bool) $store->vendor?->isApproved(),
            'requestDate' => app(DateTimeFormatService::class)->date($store->created_at),
            'businessPlan' => match (true) {
                $store->store_business_model === 'subscription' || (bool) $store->package => translate('Subscription').' ('.$store->package?->package_name.')',
                $store->store_business_model === 'commission' => translate('Commission').' ('.($store->comission ?? app(BusinessSettingService::class)->value('admin_commission')).'%)',
                default => translate('Not chosen yet'),
            },
            'tinExpireDate' => $store->tin_expire_date ? app(DateTimeFormatService::class)->date($store->tin_expire_date) : translate('messages.N/A'),
            // The stored name is a random hash; show what the file is, keeping its real extension.
            'tinFileName' => $store->tin_certificate_image ? translate('TIN Certificate').'.'.pathinfo($store->tin_certificate_image, PATHINFO_EXTENSION) : null,
            'tinIsPdf' => strtolower(pathinfo((string) $store->tin_certificate_image, PATHINFO_EXTENSION)) === 'pdf',
        ]);
    }

    public function approve(string|int $id): RedirectResponse
    {
        $vendor = $this->vendorRepo->getFirstWhere(params: ['id' => $id]);
        abort_unless($vendor, 404);

        // Approving again would re-announce the decision, so the vendor would be told twice.
        if ($vendor->isApproved()) {
            Toastr::warning(translate('messages.This vendor is already approved'));

            return back();
        }

        $this->vendorApproval->approve($vendor);
        Toastr::success(translate('messages.Vendor approved'));

        return back();
    }

    public function deny(Request $request, string|int $id): RedirectResponse
    {
        $request->validate(['rejection_note' => 'required|max:500'], [
            'rejection_note.required' => translate('messages.Write why the request is denied'),
        ]);

        $vendor = $this->vendorRepo->getFirstWhere(params: ['id' => $id]);
        abort_unless($vendor, 404);

        // Denying writes the vendor's own columns and nothing else, while customers are filtered
        // on stores.status alone (Store::scopeActive) -- so denying an approved account would lock
        // the owner out and leave every one of their stores serving orders. Taking an approved
        // vendor back off is VendorApprovalService::setActive, which pauses the stores with them.
        if ($vendor->isApproved()) {
            Toastr::warning(translate('messages.Switch an approved vendor off instead of denying them'));

            return back();
        }

        $this->vendorApproval->deny($vendor, $request['rejection_note']);
        Toastr::success(translate('messages.Vendor request denied'));

        return back();
    }

    public function updateStatus(string|int $id, int $status): RedirectResponse
    {
        $vendor = $this->vendorRepo->getFirstWhere(params: ['id' => $id]);
        abort_unless($vendor, 404);

        if (! $this->vendorApproval->setActive($vendor, (bool) $status)) {
            Toastr::warning(translate('messages.Approve the vendor before switching them on'));

            return back();
        }

        Toastr::success(translate('messages.Vendor status updated'));

        return back();
    }

    public function delete(string|int $id): RedirectResponse
    {
        $vendor = $this->vendorRepo->getFirstWhere(params: ['id' => $id]);
        abort_unless($vendor, 404);

        if ($refusal = $this->vendorService->deleteRefusal($vendor)) {
            Toastr::warning($refusal);

            return back();
        }

        $this->vendorService->delete($vendor);
        Toastr::success(translate('messages.Vendor removed'));

        return redirect()->route('admin.users.vendor.list');
    }

    public function approveStore(string|int $storeId): RedirectResponse
    {
        $store = $this->vendorService->findStoreOrFail($storeId);

        if (! $store->vendor?->isApproved()) {
            Toastr::warning(translate('messages.Approve the vendor before their stores'));

            return back();
        }

        $this->storeApproval->approve($store);
        Toastr::success(translate('messages.Store approved'));

        return back();
    }

    public function denyStore(Request $request, string|int $storeId): RedirectResponse
    {
        $request->validate(['rejection_note' => 'required|max:500'], [
            'rejection_note.required' => translate('messages.Write why the request is denied'),
        ]);

        $store = $this->vendorService->findStoreOrFail($storeId);
        $this->storeApproval->deny($store, $request['rejection_note']);
        Toastr::success(translate('messages.Store request denied'));

        return back();
    }

    public function getAddStoreView(string|int $id): View
    {
        $fixedVendor = $this->vendorRepo->getFirstWhere(params: ['id' => $id]);
        abort_unless($fixedVendor?->isApproved(), 404);

        // For a rental store's pickup zones, the one field the business type adds.
        $pickupZones = app(ZoneService::class)->getDropdown(true);

        return view(VendorViewPath::ADD_STORE[VIEW], compact('fixedVendor', 'pickupZones'));
    }

    /**
     * The business types the chosen zone is connected to, for the add-store form's picker.
     *
     * The form offered every module and left `AdminStoreAddRequest::placementErrors()` to refuse
     * the pair on submit -- a store in a module its zone does not serve could never be reached by
     * a customer. The vendor's own form already asked for the zone first and offered only what it
     * connects to; this gives the admin's form the same answer, from the same rule, so the picker
     * cannot offer a combination the request will reject.
     */
    public function getStoreModules(Request $request): JsonResponse
    {
        $modules = $this->moduleService->connectedActiveForZone(
            $request['zone_id'],
            AdminStoreAddRequest::VENDOR_PAGE_MODULE_TYPES
        );

        return response()->json($modules->map(fn ($module) => [
            'id' => (int) $module->id,
            'name' => $module->module_name,
            'type' => $module->module_type,
        ])->values());
    }

    /** The vendor page's Add Store. Same rules as Store Management, plus the chosen module. */
    public function addStore(AddStoreRequest $request, string|int $id): JsonResponse
    {
        // A rental store needs the zones its vehicles can be picked up from -- same rule as the vendor's own Add store.
        if ($errors = BusinessStoreRequest::pickupZoneErrors($request->all(), $request['store_module_id'])) {
            return response()->json(['errors' => $errors]);
        }

        foreach (AdminStoreAddRequest::placementErrors($request, (int) $request['store_module_id']) as $field => $message) {
            return response()->json(['errors' => app(ValidationErrorService::class)->formatMessages([$field => [$message]])]);
        }

        try {
            app(StoreService::class)->createByAdmin($this->vendorService->findVendorOrFail($id), (int) $request['store_module_id'], $request);
        } catch (\Exception $ex) {
            Log::error('admin.vendor_management.add_store_failed', ['vendor_id' => $id, 'error' => $ex->getMessage()]);

            return response()->json(['errors' => app(ValidationErrorService::class)->formatMessages(['store_add' => [$ex->getMessage()]])]);
        }

        return response()->json([
            'message' => translate('Added successfully'),
            'redirect' => route('admin.users.vendor.view', $id),
        ]);
    }

    /** The website-builder switch, forced onto every store they own (decision #24). */
    public function updateSettings(Request $request, string|int $id): RedirectResponse
    {
        $vendor = $this->vendorRepo->getFirstWhere(params: ['id' => $id]);
        abort_unless($vendor, 404);

        $this->vendorSettings->updateSwitches($vendor, collect(VendorSettingsMap::SWITCHES)
            ->mapWithKeys(fn ($switch) => [$switch => $request->boolean($switch)])->all());

        Toastr::success(translate('messages.Applied to all the vendor\'s stores'));

        return redirect()->route('admin.users.vendor.view', [$vendor->id, 'tab' => 'settings']);
    }

    /** Whether stores may keep their own hours; switching it off brings them all back (decision #21). */
    public function updateHoursMode(Request $request, string|int $id): RedirectResponse
    {
        $vendor = $this->vendorRepo->getFirstWhere(params: ['id' => $id]);
        abort_unless($vendor, 404);

        $this->vendorSettings->setStoreSpecificHours($vendor, $request->boolean('store_specific_hours'));
        Toastr::success(translate('messages.Opening hours updated'));

        return redirect()->route('admin.users.vendor.view', [$vendor->id, 'tab' => 'settings']);
    }

    public function addSlot(AddSlotRequest $request, string|int $id): JsonResponse
    {
        $vendor = $this->vendorRepo->getFirstWhere(params: ['id' => $id]);
        abort_unless($vendor, 404);

        if ($error = $this->vendorSettings->addSlot($vendor, (int) $request['day'], $request['start_time'], $request['end_time'])) {
            return response()->json(['errors' => [['code' => 'time', 'message' => $error]]]);
        }

        return response()->json(['view' => $this->scheduleHtml($vendor)]);
    }

    public function removeSlot(string|int $slot): JsonResponse
    {
        $row = $this->vendorService->findSlotOrFail($slot);
        $vendor = $this->vendorService->findVendorOrFail($row->vendor_id);
        $this->vendorSettings->removeSlot($vendor, $row->id);

        return response()->json(['view' => $this->scheduleHtml($vendor)]);
    }

    private function scheduleHtml(Vendor $vendor): string
    {
        return view('admin-views.vendor-management.partials._schedule', [
            'slots' => $this->vendorService->scheduleSlots($vendor),
            'removeRoute' => 'admin.users.vendor.settings.remove-slot',
            'addable' => true,
        ])->render();
    }

    /** select2 source for the store forms' vendor picker. */
    public function getDropdownList(Request $request): JsonResponse
    {
        $vendors = $this->vendorRepo->getDropdownList(searchValue: $request['q']);

        return response()->json($vendors->map(fn ($vendor) => [
            'id' => $vendor->id,
            'text' => trim($vendor->f_name.' '.$vendor->l_name).' ('.$vendor->phone.')',
        ])->values());
    }

    /** The lists' "N Items" selector; anything else falls back to the default page size. */
    private function perPage(?Request $request): int
    {
        $size = (int) $request?->input('per_page');

        return in_array($size, [10, 20, 50, 100], true) ? $size : (int) config('default_pagination');
    }
}
