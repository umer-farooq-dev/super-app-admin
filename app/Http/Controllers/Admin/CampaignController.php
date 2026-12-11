<?php

namespace App\Http\Controllers\Admin;

use App\Exports\BasicCampaignExport;
use App\Exports\BasicCampaignStoresExport;
use App\Exports\ItemCampaignExport;
use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\ItemCampaign;
use App\Services\Marketing\CampaignService;
use App\Services\Marketing\ItemCampaignService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Maatwebsite\Excel\Facades\Excel;
use Modules\TaxModule\Services\SystemTaxSetupService;

/**
 * The admin campaign screens (doc section 71).
 *
 * Two different things share these routes, told apart by the `{type}` segment: `basic` is a
 * store-wide campaign that stores opt into, and `item` is a single discounted item. They live in
 * `campaigns` and `item_campaigns`, and their logic is in `CampaignService` and
 * `ItemCampaignService` respectively -- under `admin*` names, kept apart from those services'
 * storefront methods (§15 D15). Each one's docblock says what it is *not*.
 *
 * The write endpoints answer the legacy panel shape: `['errors' => [{code, message}]]` at HTTP
 * **200** on a refusal, `[]` on success. §5 D2: not the API envelope, and not changed here -- the
 * form's JS reads it.
 */
class CampaignController extends Controller
{
    public function __construct(
        protected CampaignService $campaignService,
        protected ItemCampaignService $itemCampaignService,
        protected SystemTaxSetupService $systemTaxSetupService,
    ) {
    }

    public function index($type)
    {
        return view('admin-views.campaign.'.$type.'.index', $this->taxSystem());
    }

    /**
     * Whether tax is set per product, and the rates to offer -- read by the add and edit forms.
     *
     * `SystemTaxSetupService` directly: `Helpers::getTaxSystemType()` is a one-line wrapper for
     * exactly this call.
     */
    private function taxSystem(): array
    {
        $taxData = $this->systemTaxSetupService->getTaxSystemType();

        return [
            'productWiseTax' => $taxData['productWiseTax'],
            'taxVats' => $taxData['taxVats'],
        ];
    }

    public function list(Request $request, $type)
    {
        $key = explode(' ', $request['search'] ?? '');
        $moduleId = Config::get('module.current_module_id');

        $campaigns = $type == 'basic'
            ? $this->campaignService->adminList($key, $moduleId)
            : $this->itemCampaignService->adminList($key, $moduleId, $request->store_id);

        return view('admin-views.campaign.'.$type.'.list', $this->taxSystem() + [
            'campaigns' => $campaigns,
            // The item list can be filtered to one store, and the heading names it.
            'store' => $this->itemCampaignService->adminFilterStore($request['store_id']),
        ]);
    }

    public function storeBasic(Request $request)
    {
        return response()->json($this->campaignService->adminCreate($request), 200);
    }

    public function update(Request $request, Campaign $campaign)
    {
        return response()->json($this->campaignService->adminUpdate($campaign, $request), 200);
    }

    public function storeItem(Request $request)
    {
        return response()->json($this->itemCampaignService->adminCreate($request), 200);
    }

    public function updateItem(ItemCampaign $campaign, Request $request)
    {
        return response()->json($this->itemCampaignService->adminUpdate($campaign, $request), 200);
    }

    public function edit($type, $campaign)
    {
        if ($type == 'basic') {
            return view('admin-views.campaign.'.$type.'.edit', [
                'campaign' => $this->campaignService->adminFindForEdit($campaign),
            ]);
        }

        $campaign = $this->itemCampaignService->adminFindForEdit($campaign);

        // The form shows the category and sub-category separately. A row whose `category` has a
        // position is a sub-category, so the parent is the top-level one; otherwise there is no
        // sub-category.
        $temp = $campaign->category;
        if ($temp?->position) {
            $sub_category = $temp;
            $category = $temp->parent;
        } else {
            $category = $temp;
            $sub_category = null;
        }

        $tax = $this->taxSystem();

        return view('admin-views.campaign.'.$type.'.edit', $tax + [
            'campaign' => $campaign,
            'sub_category' => $sub_category,
            'category' => $category,
            'taxVatIds' => $tax['productWiseTax'] ? $this->itemCampaignService->adminTaxIds($campaign) : [],
        ]);
    }

    public function view($type, $campaign)
    {
        if ($type == 'basic') {
            $campaign = $this->campaignService->adminFindForView($campaign);

            if (! $campaign) {
                Toastr::error(translate('messages.Campaign is expired'));

                return back();
            }

            return view('admin-views.campaign.basic.view', [
                'campaign' => $campaign,
                'stores' => $this->campaignService->adminViewStores($campaign, request()->search),
                'store_ids' => $this->campaignService->adminStoreIds($campaign),
            ]);
        }

        $campaign = $this->itemCampaignService->adminFindForView($campaign);

        return view('admin-views.campaign.item.view', [
            'campaign' => $campaign,
            'orders' => $this->itemCampaignService->adminOrders($campaign),
        ]);
    }

    public function status($type, $id, $status)
    {
        $type == 'item'
            ? $this->itemCampaignService->adminSetStatus($id, $status)
            : $this->campaignService->adminSetStatus($id, $status);

        Toastr::success(translate('messages.Campaign status updated'));

        return back();
    }

    public function delete(Campaign $campaign)
    {
        $this->campaignService->adminDelete($campaign);

        Toastr::success(translate('Deleted successfully'));

        return redirect()->route('admin.campaign.list', 'basic');
    }

    public function delete_item(ItemCampaign $campaign)
    {
        $this->itemCampaignService->adminDelete($campaign);

        Toastr::success(translate('Deleted successfully'));

        return back();
    }

    public function remove_store(Campaign $campaign, $store)
    {
        $this->campaignService->adminRemoveStore($campaign, $store);

        Toastr::success(translate('messages.Store remove from campaign'));

        return back();
    }

    public function addstore(Request $request, Campaign $campaign)
    {
        $this->campaignService->adminAddStore($campaign, $request->store_id);

        Toastr::success(translate('messages.Store added to campaign'));

        return back();
    }

    public function store_confirmation($campaign, $store_id, $status)
    {
        $this->campaignService->adminSetStoreConfirmation($campaign, $store_id, $status);

        // Says "added" whichever way the request was answered -- unchanged.
        Toastr::success(translate('messages.Store added to campaign'));

        return back();
    }

    public function basic_campaign_export(Request $request)
    {
        $campaigns = $this->campaignService->adminExportRows(
            explode(' ', $request['search'] ?? ''),
            Config::get('module.current_module_id'),
        );

        // xlsx is the fallback here, not "download nothing": only `csv` switches away from it.
        return Excel::download(
            new BasicCampaignExport($campaigns, $request['search']),
            'Campaign.'.($request->type == 'csv' ? 'csv' : 'xlsx'),
        );
    }

    public function basic_campaign_store_export(Request $request)
    {
        $campaign = $this->campaignService->adminFindForView($request->id);

        if (! $campaign) {
            Toastr::error(translate('messages.Campaign is expired'));

            return back();
        }

        $data = [
            'stores' => $this->campaignService->adminStoreExportRows($campaign, request()->search),
            'campaign' => $campaign,
            'search' => $request['search'],
        ];

        return Excel::download(
            new BasicCampaignStoresExport($data),
            'CampaignVendors.'.($request->type == 'csv' ? 'csv' : 'xlsx'),
        );
    }

    public function item_campaign_export(Request $request)
    {
        $campaigns = $this->itemCampaignService->adminExportRows(
            explode(' ', $request['search'] ?? ''),
            Config::get('module.current_module_id'),
        );

        $campaign = Config::get('module.current_module_type') == 'food' ? 'Food' : 'Item';

        return Excel::download(
            new ItemCampaignExport($campaigns, $request['search']),
            $campaign.'Campaign.'.($request->type == 'csv' ? 'csv' : 'xlsx'),
        );
    }
}
