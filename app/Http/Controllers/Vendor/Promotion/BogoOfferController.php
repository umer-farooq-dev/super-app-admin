<?php

namespace App\Http\Controllers\Vendor\Promotion;

use App\Http\Controllers\BaseController;
use App\Models\BogoOffer;
use App\Models\BogoOfferItem;
use App\Models\BogoOfferStore;
use App\Models\Store;
use App\Services\Promotion\BogoOfferVendorService;
use App\Support\Vendor\StoreContext;
use App\Traits\Promotion\HandlesBogoEnrollment;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The store's side of BOGO. A store never creates or edits an offer -- it joins one the admin
 * published, answers one the admin assigned it, reworks its own selection, cancels, or leaves.
 *
 * Every rule about what a valid selection is, and about who may act next, lives in
 * HandlesBogoEnrollment and HandlesPromotionEnrollment -- shared with the admin panel, so the two
 * sides cannot drift on the same question.
 *
 * Every write goes through BogoOfferVendorService, which the store app's API controller calls too,
 * so the panel and the app cannot answer the same question differently. What stays here is the
 * panel's own work: shaping the rows the blade reads, and turning a result into a toast, a redirect
 * or the legacy error envelope the picker's ajax expects.
 *
 * The store is always taken from the session via StoreContext, never from the request:
 * a store_id in the payload would let one vendor enrol another's menu.
 */
class BogoOfferController extends BaseController
{
    use HandlesBogoEnrollment;

    public function __construct(private readonly BogoOfferVendorService $service) {}

    /**
     * Offers this store may see: switched on, and either still running or one it already joined.
     *
     * An expired offer nobody here joined drops off the list; one this store did join stays,
     * marked ended and read-only, because removing it would take away the only record of what ran.
     */
    public function index(?Request $request): View
    {
        $store = $this->store();

        // Records that the store has now seen these rows. It no longer silences the dashboard
        // prompt: an invitation is a decision the admin is waiting on, so it is raised until the
        // store approves or denies rather than until it glances at the list.
        $this->service->markInvitationsSeen($store->id);

        $offers = $this->service->getList(
            filters: [
                'search' => $request?->input('search'),
                'store_id' => $store->id,
                'module_id' => $store->module_id,
            ],
            paginate: ['per_page' => (int) config('default_pagination'), 'page' => (int) ($request?->input('page') ?: 1)],
        )->withQueryString();

        $enrollments = $offers->getCollection()->flatMap(
            fn (BogoOffer $offer) => $offer->enrollments->each(
                fn (BogoOfferStore $e) => $e->setRelation('bogoOffer', $offer)->setRelation('store', $store)
            )
        );

        $this->primeEnrollmentItems($enrollments, $store->module);

        $enrollments->each(
            fn (BogoOfferStore $e) => $e
                ->setRelation('buyItems', $e->items->where('type', 'buy')->values())
                ->setRelation('getItems', $e->items->where('type', 'get')->values())
        );

        $hiddenReasons = $enrollments
            ->where('status', BogoOfferStore::STATUS_APPROVED)
            ->mapWithKeys(fn (BogoOfferStore $e) => [$e->id => $this->customerVisibilityProblems($e)])
            ->all();

        $offers->getCollection()->transform(function (BogoOffer $offer) use ($store, $hiddenReasons) {
            $enrollment = $offer->enrollments->first();

            $offer->is_eligible = $this->bogoStoreServesOfferTypes($store, $offer);
            $offer->has_ended = $this->bogoOfferHasEnded($offer);
            $offer->hidden_reasons = $hiddenReasons[$enrollment?->id] ?? [];
            // What a CUSTOMER would see right now, which is a different question from where the
            // request stands with the admin. "Approved" is not "running".
            $offer->visibility = $this->bogoCustomerVisibility($enrollment, $offer);
            $offer->locked_reason = $this->bogoEnrollmentLockedReason($enrollment, $offer);
            $offer->actions = $this->bogoEnrollmentActions($enrollment, $offer, $offer->is_eligible);
            // Composed from the same helpers the vendor app reads, so one enrolment is never
            // worded two ways.
            $offer->state_label = $this->enrollmentStateLabel($enrollment, $offer->has_ended);
            $offer->rejection_note = $this->enrollmentRejectionNote($enrollment);

            return $offer;
        });

        return view('vendor-views.promotions.bogo-offer.list', compact('offers', 'store'));
    }

    /** Drawer body for one offer, with this store's own enrolment if it has one. */
    public function getDetailView(string $id): View
    {
        $store = $this->store();
        $offer = $this->findInStoreModule($id, $store);

        $enrollment = $this->service->findEnrollment($offer->id, $store->id);

        $enrollment?->items->each(fn (BogoOfferItem $line) => $line->item?->setRelation('module', $store->module));

        $enrollment?->setRelation('buyItems', $enrollment->items->where('type', 'buy')->values())
            ->setRelation('getItems', $enrollment->items->where('type', 'get')->values());

        $offer->is_eligible = $this->bogoStoreServesOfferTypes($store, $offer);
        $offer->has_ended = $this->bogoOfferHasEnded($offer);
        $offer->has_started = ! $offer->start_date || ! $offer->start_date->isFuture();
        $offer->locked_reason = $this->bogoEnrollmentLockedReason($enrollment, $offer);
        $offer->actions = $this->bogoEnrollmentActions($enrollment, $offer, $offer->is_eligible);

        // "Approved" says the admin agreed; it does not say a customer can see the bundle today.
        $hiddenReasons = [];

        if ($enrollment && $enrollment->status === BogoOfferStore::STATUS_APPROVED) {
            $enrollment->setRelation('store', $store);
            $hiddenReasons = $this->customerVisibilityProblems($enrollment, $offer);
        }

        $offer->visibility = $this->bogoCustomerVisibility($enrollment, $offer);

        [$addOnNames, $addOnPrices] = $this->service->addOnLabelsFor($enrollment);

        return view('vendor-views.promotions.bogo-offer.partials._detail_drawer', compact(
            'offer', 'enrollment', 'addOnNames', 'addOnPrices', 'hiddenReasons'
        ));
    }

    /** Own menu only -- the store comes from the session, so one vendor cannot list another's items. */
    public function getStoreItems(Request $request): JsonResponse
    {
        $store = $this->store();

        return response()->json(
            $this->service->getStoreItemList($store, $request->input('search')),
            200
        );
    }

    public function join(Request $request, string $id): JsonResponse
    {
        $store = $this->store();
        $offer = $this->findInStoreModule($id, $store);

        if ($blocked = $this->service->joinBlockedReason($offer, $store)) {
            return $this->errorResponse($blocked['code'], $blocked['message']);
        }

        if ($this->service->findEnrollment($offer->id, $store->id)) {
            return $this->errorResponse('store', translate('You have already joined this offer'));
        }

        return $this->writeEnrollment($request, $offer, $store, null);
    }

    /**
     * The store's answer to an offer the admin assigned it, with the items the admin chose.
     *
     * Only an admin-initiated pending row can be answered -- a store cannot approve a request it
     * raised itself.
     */
    public function respond(Request $request, string $id, string $status): RedirectResponse
    {
        if (! in_array($status, [BogoOfferStore::STATUS_APPROVED, BogoOfferStore::STATUS_REJECTED], true)) {
            abort(404);
        }

        if ($status === BogoOfferStore::STATUS_REJECTED) {
            $request->validate(['rejection_reason' => 'nullable|string|max:255']);
        }

        $store = $this->store();

        // The admin picked these items when it sent the request; the store may have changed its
        // menu since, and the service refuses an accept into a selection it can no longer serve.
        $result = $this->service->respondToEnrollment(
            $this->service->findEnrollment($id, $store->id) ?? abort(404),
            $this->service->find($id, $store),
            $status,
            $request->input('rejection_reason'),
        );

        if ($result['status_code'] >= 400) {
            Toastr::error($result['message']);

            return back();
        }

        // A warning is not a refusal: the offer is on, and hidden until the item is back.
        if ($result['warnings'] ?? []) {
            Toastr::warning(translate('messages.this offer stays hidden until the item is available again')
                .' '.implode(' | ', $result['warnings']));
        }

        Toastr::success($result['message']);

        return back();
    }

    /**
     * A reworked selection -- after a denial, or to change what is already running.
     *
     * Goes back to pending as a store request, so the admin remains the gate on whatever finally
     * goes live; an approved offer therefore stops applying until it is approved again. An admin
     * request cannot be edited here: the store answers it as it stands, and reworks it only after
     * saying no.
     */
    public function resubmit(Request $request, string $id): JsonResponse
    {
        $store = $this->store();
        $offer = $this->findInStoreModule($id, $store);

        $enrollment = $this->service->findEnrollment($offer->id, $store->id) ?? abort(404);

        if ($blocked = $this->service->resubmitBlockedReason($enrollment)) {
            return $this->errorResponse('status', $blocked);
        }

        if ($blocked = $this->service->joinBlockedReason($offer, $store)) {
            return $this->errorResponse($blocked['code'], $blocked['message']);
        }

        return $this->writeEnrollment($request, $offer, $store, $enrollment);
    }

    /**
     * Backs both Cancel Request and Leave.
     *
     * Withdrawing a request that never went live and walking away from a running one are the same
     * delete, differing only in what the store is told. An unanswered admin request is neither --
     * it is responded to.
     */
    public function leave(string $id): RedirectResponse
    {
        $store = $this->store();

        $result = $this->service->deleteEnrollment(
            $this->service->findEnrollment($id, $store->id) ?? abort(404),
            $this->service->find($id, $store),
        );

        if ($result['status_code'] >= 400) {
            Toastr::error($result['message']);

            return back();
        }

        Toastr::success($result['message']);

        return back();
    }

    /** Shared by join and resubmit: validate, freeze the snapshot, land on pending. */
    private function writeEnrollment(Request $request, BogoOffer $offer, Store $store, ?BogoOfferStore $existing): JsonResponse
    {
        // The concurrent-join race is caught in the service, which both panels and the store app
        // share -- see BogoOfferVendorService::writeEnrollment(). It comes back here as an ordinary
        // 403 with code `store`, the same refusal join()'s own pre-check gives.
        $result = $this->service->writeEnrollment(
            $request->only(['buy_items', 'get_items']),
            $offer,
            $store,
            $existing,
        );

        // A field-keyed map of item errors, which is the picker's own dialect; everything else is
        // the single-reason envelope.
        if (isset($result['errors'])) {
            return response()->json(['errors' => $result['errors']], 403);
        }

        if ($result['status_code'] >= 400) {
            return $this->errorResponse($result['code'], $result['message']);
        }

        return response()->json([], 200);
    }

    /**
     * The offer, scoped to the store's own module.
     *
     * A store belongs to one module and so do its items, so an offer outside it could never be
     * assembled from this menu -- and an id typed into the address bar must not reach one.
     */
    private function findInStoreModule(string $id, Store $store): BogoOffer
    {
        return $this->service->find($id, $store) ?? abort(404);
    }

    private function store(): Store
    {
        return StoreContext::store() ?? abort(404);
    }

    private function errorResponse(string $code, string $message): JsonResponse
    {
        return response()->json(['errors' => [['code' => $code, 'message' => $message]]], 403);
    }
}
