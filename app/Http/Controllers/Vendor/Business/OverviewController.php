<?php

namespace App\Http\Controllers\Vendor\Business;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Services\System\CurrencyService;
use App\Services\Vendor\BusinessOverviewService;
use App\Services\Vendor\VendorDashboardService;
use App\Support\Vendor\StoreContext;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The panel's top level: the vendor's business across all their stores, and the switcher that
 * moves between it and one store (multi-store plan, decision #28).
 */
class OverviewController extends Controller
{
    /** The dashboard chart palette's tone names (module-dashboard.js), cycled across the stores. */
    private const TONES = ['teal', 'amber', 'blue', 'violet', 'green', 'orange', 'red'];

    public function __construct(private readonly BusinessOverviewService $overview) {}

    public function switch(string $target): RedirectResponse
    {
        if ($target === StoreContext::BUSINESS) {
            if (! StoreContext::selectBusiness()) {
                abort(403);
            }

            return redirect()->route('vendor.business.dashboard');
        }

        if (! StoreContext::select($target)) {
            Toastr::error(translate('messages.Store not found'));

            return back();
        }

        return redirect()->route('vendor.dashboard');
    }

    /**
     * A Top performer / Most rated card: selects the store the item belongs to, then opens the
     * item's page there -- the Business level has no item pages of its own.
     */
    public function openItem(Request $request, string $type, int $id): RedirectResponse
    {
        $target = $this->overview->railTarget($type, $id, $request->integer('store') ?: null) ?? abort(404);
        abort_unless(StoreContext::canAccess($target['store_id']), 403);
        StoreContext::select($target['store_id']);

        return redirect()->route($target['route'], $target['parameters']);
    }

    /**
     * The overview's cards as the admin's vendor page draws them (BusinessOverviewService::
     * presentCards), the Stores card linking to the store list, numbers formatted for printing.
     */
    private function kpis(array $cards): array
    {
        return collect($this->overview->presentCards($cards))->map(fn (array $card) => array_merge($card, [
            'url' => $card['key'] === 'stores' ? route('vendor.business.stores.index') : null,
            'count' => number_format($card['value']),
            'foot' => array_map('number_format', $card['foot']),
        ]))->all();
    }

    public function dashboard(Request $request): View
    {
        $vendor = StoreContext::vendor();
        $period = in_array($request['period'], BusinessOverviewService::PERIODS, true) ? $request['period'] : 'overall';
        $chartPeriod = in_array($request['chart_period'], BusinessOverviewService::PERIODS, true) ? $request['chart_period'] : 'this_year';

        $counters = $this->overview->counters($vendor, $period);
        $chart = $this->overview->earningChart($vendor, $chartPeriod);
        $storeEarnings = $this->overview->storeWiseEarning($vendor, $chartPeriod);
        $storeTotal = $storeEarnings->sum('earning');
        $items = $this->overview->topItems($vendor, limit: 6);
        $stores = Store::withoutGlobalScopes()->with('module:id,module_type')->where('vendor_id', $vendor->id)->get(['id', 'module_id']);
        $moduleTypes = $stores->map(fn (Store $store) => $store->module?->module_type);
        $pharmacyIds = $stores->filter(fn (Store $store) => $store->module?->module_type === 'pharmacy')->pluck('id')->all();
        $currency = app(CurrencyService::class);

        return view('vendor-views.business.dashboard', [
            'vendor' => $vendor,
            'period' => $period,
            'chartPeriod' => $chartPeriod,
            'periodLabels' => ['today' => translate('Today'), 'this_week' => translate('This week'), 'this_month' => translate('This month'), 'this_year' => translate('This year'), 'overall' => translate('Overall')],
            'counters' => $counters,
            'currencySymbol' => $currency->symbol(),
            'kpis' => $this->kpis($this->overview->overviewCards($vendor, $counters)),
            // One block per kind of sale, one tile per status; each block's tiles add up to its total.
            'statusSections' => collect($this->overview->presentSections($counters['sections']))->map(fn (array $section) => [
                'label' => $section['label'],
                'total' => number_format($section['total']),
                'scheduled' => translate('Scheduled').': '.number_format($section['scheduled']).' ('.translate('included above').')',
                'tiles' => $section['statuses'],
            ])->all(),
            // Earnings and commission given, as the store dashboard's chart draws them.
            'chartTotals' => [$currency->format($chart['total']), $currency->format($chart['commission_total'])],
            'chartLabels' => $chart['labels'],
            'chartSeries' => [
                ['name' => translate('Gross earning'), 'data' => $chart['values'], 'tone' => 'teal'],
                ['name' => translate('Commission given'), 'data' => $chart['commission_values'], 'tone' => 'amber'],
            ],
            'storeTotal' => $currency->format($storeTotal),
            'storeSegments' => $storeEarnings->values()->map(fn ($row, $i) => [
                'name' => $row['name'],
                'value' => $row['earning'],
                'label' => $currency->format($row['earning']),
                'share' => $storeTotal > 0 ? round($row['earning'] / $storeTotal * 100) : 0,
                'tone' => self::TONES[$i % count(self::TONES)],
            ])->all(),
            'hasRatedStores' => $moduleTypes->contains(fn ($type) => $type !== 'pharmacy'),
            'hasPharmacy' => $moduleTypes->contains('pharmacy'),
            'recentOrders' => $moduleTypes->contains(fn ($type) => $type !== 'pharmacy') ? [] : app(VendorDashboardService::class)->recentOrders($pharmacyIds, fn ($orderId) => route('vendor.business.open-item', ['order', $orderId])),
            'topSelling' => $items['top_selling']->map(fn ($item) => [
                'url' => route('vendor.business.open-item', [$item->type, $item->id, 'store' => $item->store_id]),
                'image' => $item->image_full_url,
                'name' => $item->name,
                'sub' => $item->store?->name,
                'metric' => $item->order_count,
            ]),
            'topRated' => $items['top_rated']->map(fn ($item) => [
                'url' => route('vendor.business.open-item', [$item->type, $item->id, 'store' => $item->store_id]),
                'image' => $item->image_full_url,
                'name' => $item->name,
                'sub' => $item->store?->name,
                'metric' => $item->avg_rating,
                'metric_text' => number_format((float) $item->avg_rating, 1),
            ]),
        ]);
    }
}
