<?php

namespace App\Http\Controllers\Vendor\Promotion;

use App\Services\System\DateTimeFormatService;
use App\Services\System\CurrencyService;
use App\Support\Vendor\StoreContext;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Panel\Vendor\Promotion\CampaignItemSearchRequest;
use App\Services\Marketing\CampaignService;
use App\Services\Marketing\ItemCampaignService;
use App\Services\Store\StoreService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * The store's view of platform campaigns it can join, and of its own item campaigns.
 *
 * Joining and leaving both go through `CampaignService::updateStoreMembership()`, which the
 * vendor API already uses — one write path for both surfaces. The controller keeps this screen's
 * own Toastr copy rather than surfacing the service's API-worded message, so the page reads
 * exactly as it did.
 *
 * `index()` keeps `?Request` because `App\Contracts\ControllerInterface` fixes that signature;
 * see the refactor doc §5 D1.
 */
class CampaignController extends BaseController
{
    public function __construct(
        protected CampaignService $campaignService,
        protected ItemCampaignService $itemCampaignService,
        protected StoreService $storeService,
        protected CurrencyService $currencyService,
        protected DateTimeFormatService $dateTimeFormatService,
    ) {
    }

    public function index(?Request $request): View|Collection|LengthAwarePaginator|RedirectResponse|null
    {
        $store = StoreContext::store();

        $campaigns = $this->campaignService->getVendorPanelList(
            filters: [
                'module_id' => $store->module_id,
                'store_id' => $store->id,
                'search' => $request?->input('search'),
            ],
            paginate: ['per_page' => config('default_pagination'), 'page' => $request?->input('page', 1)],
        )->withQueryString();

        return view('vendor-views.campaign.list', [
            'campaigns' => $campaigns,
            'display' => $this->campaignDisplay($campaigns),
            'join_status_labels' => [
                'pending' => translate('messages.Not approved'),
                'confirmed' => translate('messages.confirmed'),
                'rejected' => translate('messages.rejected'),
            ],
            'join_status_badges' => [
                'pending' => 'badge-soft-info',
                'confirmed' => 'badge-soft-success',
                'rejected' => 'badge-soft-danger',
            ],
        ]);
    }

    public function itemList(?Request $request): View
    {
        $campaigns = $this->itemCampaignService->getVendorList(
            filters: ['store_id' => StoreContext::id()],
            paginate: ['per_page' => config('default_pagination'), 'page' => $request?->input('page', 1)],
        );

        return view('vendor-views.campaign.item_list', [
            'campaigns' => $campaigns,
            'display' => $this->itemCampaignDisplay($campaigns),
            'lifecycle_labels' => [
                'running' => translate('messages.Running'),
                'scheduled' => translate('messages.Scheduled'),
                'ended' => translate('messages.Ended'),
            ],
        ]);
    }

    public function addStore(mixed $campaign, mixed $store): RedirectResponse
    {
        // A store joins or leaves for itself only; {store} came from the URL, so any store could
        // be enrolled in, or pulled out of, any campaign.
        abort_unless((string) $store === (string) StoreContext::id(), 404);

        // The service fires CampaignJoinRequested with the store itself, so it needs the model.
        $result = $this->campaignService->updateStoreMembership(
            $campaign,
            $this->storeService->findWithRelations($store, ['vendor']),
            join: true,
        );

        $status = (int) $result['status_code'];

        if ($status === 403) {
            Toastr::info(translate('messages.You are already joined to the campaign'));
        } elseif ($status === 200) {
            Toastr::success(translate('messages.Store added to campaign'));
        } else {
            Toastr::error(translate('messages.No data found'));
        }

        return back();
    }

    public function removeStore(mixed $campaign, mixed $store): RedirectResponse
    {
        abort_unless((string) $store === (string) StoreContext::id(), 404);

        $result = $this->campaignService->updateStoreMembership($campaign, $store, join: false);

        (int) $result['status_code'] === 200
            ? Toastr::success(translate('messages.Store remove from campaign'))
            : Toastr::error(translate('messages.No data found'));

        return back();
    }

    public function searchItem(CampaignItemSearchRequest $request): JsonResponse
    {
        $campaigns = $this->itemCampaignService->getVendorSearchList([
            'store_id' => StoreContext::id(),
            'search' => $request->input('search'),
        ]);

        return response()->json([
            'view' => view('vendor-views.campaign.partials._item_table', [
                'campaigns' => $campaigns,
                'display' => $this->searchResultDisplay($campaigns),
            ])->render(),
            'count' => $campaigns->count(),
        ]);
    }

    /**
     * Finished values for the campaign list, keyed by campaign id.
     *
     * D11: a panel template makes no class call at all, so the Carbon arithmetic, the date
     * formatting and `Str::limit` all run here and the Blade only prints the result (rule 7).
     */
    private function campaignDisplay(iterable $campaigns): array
    {
        $rows = [];

        $storeId = StoreContext::id();

        foreach ($campaigns as $campaign) {
            // The relation is already narrowed to this store by the service; named explicitly so
            // it can never read as "the vendor's first store" (multi-store plan).
            $joined = $campaign->stores->firstWhere('id', $storeId);
            $ends = $campaign->end_date;

            $rows[$campaign->id] = [
                'joined' => (bool) $joined,
                'join_status' => $joined?->pivot?->campaign_status,
                'title' => Str::limit($campaign['title'], 30, '...'),
                'days_left' => $this->daysLeft($ends),
                'ends_date' => $ends ? $this->dateTimeFormatService->date($ends) : null,
                'ends_human' => $this->endsHuman($ends),
                'period' => $campaign->start_date
                    ? $this->dateTimeFormatService->date($campaign->start_date).' - '.$this->dateTimeFormatService->date($campaign->end_date)
                    : translate('messages.N/A'),
                'time_period' => $campaign->start_time
                    ? $this->dateTimeFormatService->time($campaign->start_time).' - '.$this->dateTimeFormatService->time($campaign->end_time)
                    : translate('messages.N/A'),
            ];
        }

        return $rows;
    }

    /** As above for the store's own item campaigns, which also show a discounted price. */
    private function itemCampaignDisplay(iterable $campaigns): array
    {
        $rows = [];

        foreach ($campaigns as $campaign) {
            $ends = $campaign->end_date;
            $daysLeft = $this->daysLeft($ends);
            $notStarted = $campaign->start_date
                && $campaign->start_date->copy()->startOfDay()->gt(Carbon::now()->startOfDay());
            $discount = $campaign->discount > 0
                ? ($campaign->discount_type == 'percent' ? ($campaign->price * $campaign->discount / 100) : $campaign->discount)
                : 0;
            $finalPrice = max($campaign->price - $discount, 0);

            $rows[$campaign->id] = [
                'title' => Str::limit($campaign['title'], 30, '...'),
                'days_left' => $daysLeft,
                'ends_date' => $ends ? $this->dateTimeFormatService->date($ends) : null,
                'ends_human' => $this->endsHuman($ends),
                'lifecycle' => is_null($daysLeft)
                    ? null
                    : ($daysLeft < 0 ? 'ended' : ($notStarted ? 'scheduled' : 'running')),
                'discount_amount' => $discount,
                'final_price' => $finalPrice,
                'final_price_label' => $this->currencyService->format($finalPrice),
                'price_label' => $this->currencyService->format($campaign->price),
                'discount_label' => $campaign->discount_type == 'percent'
                    ? rtrim(rtrim(number_format($campaign->discount, 2, '.', ''), '0'), '.').'%'
                    : $this->currencyService->format($discount),
            ];
        }

        return $rows;
    }

    /** The ajax item table shows only a truncated title beyond plain attributes. */
    private function searchResultDisplay(iterable $campaigns): array
    {
        $rows = [];

        foreach ($campaigns as $campaign) {
            $rows[$campaign->id] = ['title' => Str::limit($campaign['title'], 25, '...')];
        }

        return $rows;
    }

    /** Whole days from today until the campaign ends; negative once it has ended. */
    private function daysLeft(mixed $ends): ?int
    {
        return $ends
            ? (int) Carbon::now()->startOfDay()->diffInDays($ends->copy()->startOfDay(), false)
            : null;
    }

    private function endsHuman(mixed $ends): ?string
    {
        return $ends
            ? $ends->copy()->startOfDay()->diffForHumans(Carbon::now()->startOfDay(), \Carbon\CarbonInterface::DIFF_RELATIVE_TO_NOW)
            : null;
    }

}
