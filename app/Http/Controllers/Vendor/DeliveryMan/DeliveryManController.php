<?php

namespace App\Http\Controllers\Vendor\DeliveryMan;

use App\Support\Vendor\StoreContext;
use App\Http\Controllers\BaseController;
use App\Exports\DeliveryManListExport;
use App\Http\Requests\Panel\Vendor\DeliveryMan\DeliveryManExportRequest;
use App\Http\Requests\Panel\Vendor\DeliveryMan\DeliveryManStoreRequest;
use App\Http\Requests\Panel\Vendor\DeliveryMan\DeliveryManUpdateRequest;
use App\Models\DeliveryMan;
use App\Services\DeliveryMan\DeliveryManService;
use App\Services\DeliveryMan\DmReviewService;
use App\Services\Order\OrderTransactionService;
use App\Services\Zone\ZoneService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The vendor's own delivery men, managed from the Business sidebar (decision #33).
 *
 * Every action goes through `DeliveryManService` and is scoped to the vendor, not a store: a
 * courier carries the orders of every self-delivery store of their vendor in their zone, so
 * there is no store to scope by -- and at the Business level none is selected.
 */
class DeliveryManController extends BaseController
{
    public function __construct(
        protected DeliveryManService $deliveryManService,
        protected DmReviewService $dmReviewService,
        protected OrderTransactionService $orderTransactionService,
        protected ZoneService $zoneService,
    ) {
    }

    private function vendorId(): mixed
    {
        return StoreContext::vendor()?->id;
    }

    /** The add form. Kept as `index` because that is the route's handler name. */
    public function index(?Request $request): View|Collection|LengthAwarePaginator|RedirectResponse|null
    {
        return view('vendor-views.delivery-man.form', [
            'delivery_man' => null,
            'is_edit' => false,
            'identity_images' => [],
            'zones' => $this->zoneService->getActiveBasicList(),
            'selected_zone_id' => null,
        ]);
    }

    public function list(Request $request): View
    {
        $filters = ['vendor_id' => $this->vendorId(), 'search' => $request['search'] ?? null];
        $paginate = ['per_page' => config('default_pagination'), 'page' => $request->input('page', 1)];

        return view('vendor-views.delivery-man.list', [
            'delivery_men' => $this->deliveryManService->getPanelList($filters, $paginate),
        ]);
    }

    /**
     * The list as a sheet (Vendor-48). The admin's own export sheet is reused, which is why the
     * zone line reads "All": this list is the vendor's couriers across every zone, and the panel
     * offers no zone filter to name there.
     */
    public function listExport(DeliveryManExportRequest $request): BinaryFileResponse
    {
        $export = new DeliveryManListExport([
            'delivery_men' => $this->deliveryManService->getPanelExportRows([
                'vendor_id' => $this->vendorId(),
                'search' => $request->input('search'),
            ]),
            'search' => $request->input('search'),
            'zone' => null,
        ]);

        return Excel::download($export, 'DeliveryMan.'.($request->isCsv() ? 'csv' : 'xlsx'));
    }

    public function reviewsList(Request $request): View
    {
        return view('vendor-views.delivery-man.reviews-list', [
            'reviews' => $this->dmReviewService->getVendorList($this->vendorId(), [
                'per_page' => config('default_pagination'),
                'page' => $request->input('page', 1),
            ]),
        ]);
    }

    public function preview(Request $request, mixed $id, string $tab = 'info'): View|RedirectResponse|null
    {
        $dm = $this->deliveryManService->findOwnedForPreview($id, $this->vendorId());

        abort_if($dm === null, 404);

        $paginate = ['page' => $request->input('page', 1)];

        if ($tab === 'transaction') {
            return view('vendor-views.delivery-man.view.transaction', [
                'dm' => $dm,
                'digital_transaction' => $this->orderTransactionService
                    ->getDeliveryManPanelList($id, $paginate + ['per_page' => 25]),
            ]);
        }

        if ($tab !== 'info') {
            return null;
        }

        return view('vendor-views.delivery-man.view.info', [
            'dm' => $dm,
            'reviews' => $this->dmReviewService->getForDeliveryMan($id, $paginate + ['per_page' => config('default_pagination')]),
            // info.blade.php ran Helpers::dm_rating_count() five times — five COUNT queries for
            // data already present in the eager-loaded reviews relation.
            'review_total' => $dm->reviews->count(),
            'rating_breakdown' => $this->ratingBreakdown($dm),
            'show_reviews' => $this->deliveryManService->vendorShowsReviews($this->vendorId()),
        ]);
    }

    public function store(DeliveryManStoreRequest $request): JsonResponse
    {
        $this->deliveryManService->create($request->payload() + ['vendor_id' => $this->vendorId()]);

        return response()->json([
            'message' => translate('Added successfully'),
            'redirect' => route('vendor.delivery-man.list'),
        ], 200);
    }

    public function edit(mixed $id): View
    {
        $deliveryMan = $this->deliveryManService->findOwnedWithStorage($id, $this->vendorId());

        abort_if($deliveryMan === null, 404);

        return view('vendor-views.delivery-man.form', [
            'delivery_man' => $deliveryMan,
            'is_edit' => true,
            'identity_images' => $this->deliveryManService->identityImages($deliveryMan),
            'zones' => $this->zoneService->getActiveBasicList(),
            'selected_zone_id' => $deliveryMan->zone_id,
        ]);
    }

    public function status(Request $request): RedirectResponse
    {
        // 404 rather than a success toast for a delivery man this store does not own — the old
        // code reported "status updated" whether or not anything had been.
        abort_if($this->deliveryManService->updateStatus(
            $request->id,
            $request->status,
            ['vendor_id' => $this->vendorId()]
        ) === null, 404);

        Toastr::success(translate('messages.Deliveryman status updated'));

        return back();
    }

    public function earning(Request $request): RedirectResponse
    {
        abort_if($this->deliveryManService->updateEarning(
            $request->id,
            $request->status,
            ['vendor_id' => $this->vendorId()]
        ) === null, 404);

        Toastr::success(translate('messages.Deliveryman type updated'));

        return back();
    }

    public function update(DeliveryManUpdateRequest $request, mixed $id): JsonResponse
    {
        $existing = $this->deliveryManService->findOwnedWithStorage($id, $this->vendorId());

        abort_if($existing === null, 404);

        $deliveryMan = $this->deliveryManService->update(
            $id,
            // The panel's form has no vehicle field; carry the stored value so the service's
            // `$data['vehicle_id'] ?? null` cannot wipe an assignment made elsewhere.
            $request->payload() + ['vehicle_id' => $existing->vehicle_id],
            ['vendor_id' => $this->vendorId()]
        );

        $this->deliveryManService->syncUserInfo($deliveryMan);

        return response()->json([
            'message' => translate('Updated successfully'),
            'redirect' => route('vendor.delivery-man.list'),
        ], 200);
    }

    public function delete(Request $request): RedirectResponse
    {
        $deliveryMan = $this->deliveryManService->findOwnedWithStorage($request->id, $this->vendorId());

        abort_if($deliveryMan === null, 404);

        // `removeAccount()` rather than `delete()`: it also removes the linked user row and the
        // identity images, which is what the panel has always done.
        $this->deliveryManService->removeAccount($deliveryMan);

        Toastr::success(translate('Deleted successfully'));

        return back();
    }

    public function getDeliverymen(Request $request): JsonResponse
    {
        return response()->json($this->deliveryManService->getSelectOptionsForStore([
            'vendor_id' => $this->vendorId(),
            'search' => $request->q,
            'zone_ids' => is_array($request->zone_ids) ? $request->zone_ids : [],
            'earning' => $request->earning,
        ]));
    }

    public function transactionSearch(Request $request): JsonResponse
    {
        // This vendor's own delivery man only; dm_id came from the request and reached any one.
        abort_unless($this->deliveryManService->findOwnedWithStorage($request->dm_id, $this->vendorId()), 404);

        $digital_transaction = $this->orderTransactionService->searchDeliveryManPanelList(
            $request->dm_id,
            $request['search'] ?? null
        );

        return response()->json([
            'view' => view('vendor-views.delivery-man.partials._transation', compact('digital_transaction'))->render(),
            'count' => $digital_transaction->count(),
        ]);
    }

    /**
     * Cash in hand and withdrawable balance for one delivery man.
     *
     * **No route reaches this.** `routes/vendor.php` has no `get-account-data` entry — the only one
     * is `routes/admin.php:233`, pointing at the admin controller. Kept because deletions are
     * proposed and not performed; logged as §14 D-3 in the refactor doc.
     */
    public function getAccountData(DeliveryMan $deliveryman): JsonResponse
    {
        $wallet = $deliveryman->wallet;

        return response()->json([
            'cash_in_hand' => $wallet?->collected_cash ?? 0,
            'earning_balance' => $wallet
                ? $wallet->total_earning - $wallet->total_withdrawn - $wallet->pending_withdraw
                : 0,
        ], 200);
    }

    /** How many 1- to 5-star reviews this delivery man has, from the already-loaded relation. */
    private function ratingBreakdown(mixed $dm): array
    {
        $breakdown = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];

        foreach ($dm->reviews as $review) {
            if (isset($breakdown[$review->rating])) {
                $breakdown[$review->rating]++;
            }
        }

        return $breakdown;
    }
}
