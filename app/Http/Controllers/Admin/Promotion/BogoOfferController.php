<?php

namespace App\Http\Controllers\Admin\Promotion;

use App\Services\System\ValidationErrorService;
use App\Contracts\Repositories\TranslationRepositoryInterface;
use App\Exports\BogoOfferExport;
use App\Exports\BogoOfferStoreExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Admin\Promotion\BogoOfferRequest;
use App\Http\Requests\Panel\Admin\Promotion\BogoStoreItemsRequest;
use App\Models\BogoOffer;
use App\Models\BogoOfferStore;
use App\Services\Promotion\BogoOfferAdminService;
use App\Services\Promotion\BogoOfferValidation;
use App\Events\Promotion\PromotionInvitationSent;
use App\Events\Promotion\PromotionJoinRequestReviewed;
use App\Events\Promotion\PromotionStoreRemoved;
use App\Traits\Promotion\HandlesBogoEnrollment;
use App\Traits\Promotion\HandlesPromotionEnrollment;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Maatwebsite\Excel\Facades\Excel;

/**
 * The admin's side of BOGO: publishing offers, and deciding which stores run them.
 *
 * The offer itself is a shell -- quantities, a window, caps -- and holds no items. WHICH items
 * make up the bundle is chosen per store, because two stores on one offer will price and staff it
 * differently. So half of what this controller does is not editing offers at all; it is the
 * enrolment conversation between the admin and a store, and the rules for who may do what next
 * live in HandlesPromotionEnrollment rather than being re-derived per endpoint.
 *
 * The drawer endpoints answer JSON because the screen never navigates: adding a store, reworking
 * a selection and loading an enrolment all happen beside the table. Everything else redirects
 * with a Toastr message, like the rest of the panel.
 */
class BogoOfferController extends Controller
{
    use HandlesBogoEnrollment;
    use HandlesPromotionEnrollment;

    public function __construct(
        private readonly BogoOfferAdminService $service,
        private readonly TranslationRepositoryInterface $translationRepo,
    ) {}

    /** The create form, which is its own page rather than a card stacked above the list. */
    public function index(): View
    {
        return view('admin-views.promotions.bogo-offer.index', [
            'language' => getWebConfig('language'),
        ]);
    }

    public function getListView(Request $request): View
    {
        return view('admin-views.promotions.bogo-offer.list', [
            'offers' => $this->service->list(
                search: $request->input('search'),
                moduleId: $this->currentModuleId(),
                perPage: config('default_pagination')
            ),
        ]);
    }

    public function add(BogoOfferRequest $request): JsonResponse
    {
        $offer = $this->service->store($request);

        $this->saveTranslations($request, $offer, updating: false);

        return response()->json([], 200);
    }

    public function getUpdateView(string $id): View
    {
        $offer = $this->findInCurrentModule($id, translations: true);

        return view('admin-views.promotions.bogo-offer.edit', [
            'offer' => $offer,
            'language' => getWebConfig('language'),
            // Buy and get quantities freeze once a store has built a bundle to total them: the
            // frozen item sets could no longer be reconciled against a new shape.
            'quantity_locked' => $offer->isQuantityLocked(),
        ]);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $offer = $this->findInCurrentModule($id);

        $validator = app(BogoOfferValidation::class)->form($request, $offer);

        if ($validator->fails()) {
            return response()->json(['errors' => app(ValidationErrorService::class)->format($validator)], 403);
        }

        $this->service->update($offer, $request);

        $this->saveTranslations($request, $offer, updating: true);

        return response()->json([], 200);
    }

    /**
     * The offer detail screen and its store list.
     *
     * Three things are resolved for the whole page rather than per row, because each of them is
     * otherwise a query per enrolment: the visibility diagnostic, the add-on names and prices the
     * frozen lines refer to by id alone, and the stores still eligible to be invited.
     */
    public function view(Request $request, string $id): View
    {
        // Counted for the delete warning, so the admin is told how many stores go with the offer
        // before it is taken away from them. A denied request is not a store on the offer.
        // storage backs image_full_url, which the page header renders.
        $offer = $this->service->findForViewOrFail($this->currentModuleId(), $id);

        $enrollments = $this->enrollmentQuery($offer, $request->input('search'))
            ->paginate(config('default_pagination'))
            ->withQueryString();

        // Approving is not publishing, and the row said only "Approved" -- so an admin asked "why
        // is our bundle not showing?" had to open every drawer in turn to find out. The same
        // check the drawer runs, asked for the whole page at once, lets each row carry a warning
        // that names the reason on hover. Only approved rows have a customer-facing state to
        // report; every other status is still waiting on somebody, which the badge already says.
        $hiddenReasons = $this->customerVisibilityProblemsFor(
            $enrollments->getCollection()
                ->where('status', BogoOfferStore::STATUS_APPROVED)
                // The offer is the page's own and the store is loaded with the row, so neither is
                // fetched again per enrolment.
                ->each(fn (BogoOfferStore $enrollment) => $enrollment->setRelation('bogoOffer', $offer)),
            // Every enrolment on this page belongs to this one offer, so its module is already
            // known -- passing it lets primeEnrollmentItems() skip re-fetching the module once
            // per item instead of once for the page. Loaded without translations: this module is
            // only compared by id inside the visibility check below, never rendered.
            $offer->load(['module' => fn ($q) => $q->withoutTranslation()])->module
        );

        [$addOnNames, $addOnPrices] = $this->addOnLabels($enrollments->getCollection());

        return view('admin-views.promotions.bogo-offer.view', [
            'offer' => $offer,
            'enrollments' => $enrollments,
            'addOnNames' => $addOnNames,
            'addOnPrices' => $addOnPrices,
            'hiddenReasons' => $hiddenReasons,
            // A store enrols in a given offer once only, so anyone already on it is kept out of
            // the Add Store picker. Scoped to the offer's module, which is the panel's own: the
            // bundle is built from one store's items and an out-of-module store has none of them.
            'availableStores' => $this->service->availableStoresFor($offer),
        ]);
    }

    /** Drawer body for one enrolment, opened by the eye action and by the "N Items" link. */
    public function getEnrollmentView(string $id, string $enrollmentId): View
    {
        $offer = $this->findInCurrentModule($id);

        // item.storage for the same reason the list query loads it: the drawer renders every
        // frozen line, so without it each one resolves its image disk with a query of its own.
        $enrollment = $this->service->findEnrollmentForDrawerOrFail($offer, $enrollmentId);

        [$addOnNames, $addOnPrices] = $this->addOnLabels(collect([$enrollment]));

        return view('admin-views.promotions.bogo-offer.partials._enrollment_detail', [
            'offer' => $offer,
            'enrollment' => $enrollment,
            'addOnNames' => $addOnNames,
            'addOnPrices' => $addOnPrices,
            // The vendor panel already worked this out and the admin panel did not, which left
            // the admin with nothing to answer "why is our bundle not showing?" with.
            'hiddenReasons' => $enrollment->status === BogoOfferStore::STATUS_APPROVED
                ? $this->customerVisibilityProblems($enrollment, $offer)
                : [],
        ]);
    }

    public function updateStatus(string $id, int $status): RedirectResponse
    {
        $offer = $this->findInCurrentModule($id);

        $this->service->setStatus($offer, $status);

        // Switching an expired offer back on changes nothing a customer can see -- the read
        // endpoints filter on the date window -- so say so, rather than leaving the admin with a
        // success message and an offer that never appears.
        if ($status && $this->bogoOfferHasEnded($offer)) {
            Toastr::warning(translate('messages.this offer has already ended set a new duration to make it available again'));

            return back();
        }

        Toastr::success(translate('messages.BOGO offer status updated'));

        return back();
    }

    public function delete(string $id): RedirectResponse
    {
        $this->service->delete($this->findInCurrentModule($id));

        Toastr::success(translate('Deleted successfully'));

        // Not back(): deleting from the detail page would send the admin straight back to the
        // record that no longer exists, and findOrFail would 404 there.
        return redirect()->route('admin.bogo-offer.list');
    }

    /**
     * The admin putting a store on the offer, having chosen the items itself.
     *
     * It lands PENDING rather than approved. The store still gets a say -- its panel shows the
     * row as "Admin Requested", where it accepts, declines, or reworks the picks and sends them
     * back -- which is what requested_by = 'admin' distinguishes.
     */
    public function addStore(Request $request, string $id): JsonResponse
    {
        $offer = $this->findInCurrentModule($id);

        // The Add Store button is already disabled for an ended offer; this is the rule itself,
        // for anything that reaches the endpoint another way.
        if ($this->bogoOfferHasEnded($offer)) {
            return $this->enrollmentError('offer', translate('This offer has already ended'));
        }

        $validator = app(BogoOfferValidation::class)->newEnrollment($request);

        if ($validator->fails()) {
            return response()->json(['errors' => app(ValidationErrorService::class)->format($validator)], 403);
        }

        $storeId = (int) $request->input('store_id');

        if ($this->service->isEnrolled($offer, $storeId)) {
            return $this->enrollmentError('store', translate('messages.store already enrolled in this offer'));
        }

        if ($rejection = $this->rejectSelection($offer, $request, $storeId)) {
            return $rejection;
        }

        $signature = $this->buildCombinationSignature($request->input('buy_items'), $request->input('get_items'));

        $this->service->enrollStore($offer, $storeId, $signature, $request->input('buy_items'), $request->input('get_items'));

        // After the transaction, never inside it: the invitation is a fact once it is committed,
        // and a mail server that is down must not roll one back.
        PromotionInvitationSent::dispatch(BogoOffer::PROMOTION, $offer, $storeId);

        return response()->json([], 200);
    }

    /**
     * Backs both edit buttons. They are the same save with different outcomes, decided by the
     * enrolment's state rather than by the caller:
     *
     *   pending  -> "Edit & Approve"  : the store asked, the admin reworks the picks and approves.
     *   rejected -> "Edit & Resubmit" : the admin reworks a denied enrolment and sends it back as
     *                                   its own request, so the store still gets the last word on
     *                                   items it did not choose.
     *
     * Both re-run the full validation and re-freeze the snapshot, so an edited enrolment is held
     * to exactly the rules a new one is.
     */
    public function updateEnrollment(Request $request, string $id, string $enrollmentId): JsonResponse
    {
        $offer = $this->findInCurrentModule($id);
        $enrollment = $this->service->findEnrollmentOrFail($offer, $enrollmentId);

        $state = $this->enrollmentState($enrollment);

        // An admin request the store has not answered is not the admin's to re-decide, and an
        // approved enrolment is the store's own selection to change.
        if (! in_array($state, ['pending', 'rejected'], true)) {
            return $this->enrollmentError('status', translate('messages.only a pending or rejected enrolment can be edited here'));
        }

        $validator = app(BogoOfferValidation::class)->enrollmentItems($request);

        if ($validator->fails()) {
            return response()->json(['errors' => app(ValidationErrorService::class)->format($validator)], 403);
        }

        if ($rejection = $this->rejectSelection($offer, $request, (int) $enrollment->store_id, $enrollment->id)) {
            return $rejection;
        }

        $signature = $this->buildCombinationSignature($request->input('buy_items'), $request->input('get_items'));

        // A reworked denial goes back out as an admin request; a reworked pending request is the
        // admin approving what it has just edited.
        $resubmitting = $state === 'rejected';

        $this->service->reworkEnrollment($enrollment, $signature, $resubmitting, $request->input('buy_items'), $request->input('get_items'));

        return response()->json([], 200);
    }

    /**
     * The admin's answer to a store's request.
     *
     * Its own request waits on the store, and a decided enrolment is reworked or removed rather
     * than re-decided -- so neither can be confirmed here.
     */
    public function updateEnrollmentStatus(Request $request, string $id, string $enrollmentId, string $status): RedirectResponse
    {
        $offer = $this->findInCurrentModule($id);
        $enrollment = $this->service->findEnrollmentForDecisionOrFail($offer, $enrollmentId);

        if ($blocked = $this->adminDecisionBlockedReason($enrollment)) {
            Toastr::error($blocked);

            return back();
        }

        if ($status === BogoOfferStore::STATUS_REJECTED) {
            $validator = app(BogoOfferValidation::class)->rejectionReason($request);

            if ($validator->fails() || trim((string) $request->input('rejection_reason')) === '') {
                Toastr::error($validator->fails()
                    ? $validator->errors()->first()
                    : translate('messages.Rejection reason is required'));

                return back();
            }

            $this->markRejected($enrollment, 'admin', $request->input('rejection_reason'));

            // A denied store is no longer selling the bundle, so no cart should still hold one of
            // its copies.
            $enrollment->strandCarts();

            PromotionJoinRequestReviewed::dispatch(BogoOffer::PROMOTION, $offer, $enrollment->store_id, approved: false);

            Toastr::success(translate('messages.BOGO join request rejected'));

            return back();
        }

        if ($status !== BogoOfferStore::STATUS_APPROVED) {
            Toastr::error(translate('messages.Invalid status'));

            return back();
        }

        // The selection was validated when it was submitted, not now. Between then and this click
        // the item can have been deleted or its variation or add-on dropped, and approving that
        // publishes a bundle nobody can assemble.
        $problems = $this->enrollmentIntegrityProblems($enrollment);

        if ($problems['blocking']) {
            Toastr::error(translate('messages.this selection can no longer be built').' '.implode(' | ', $problems['blocking']));

            return back();
        }

        $enrollment->status = BogoOfferStore::STATUS_APPROVED;
        $enrollment->rejection_reason = null;
        $enrollment->rejected_by = null;
        $enrollment->joined_at ??= now();
        $enrollment->save();

        PromotionJoinRequestReviewed::dispatch(BogoOffer::PROMOTION, $offer, $enrollment->store_id, approved: true);

        // Approved, but the customer will not see it until the store puts the item back -- so say
        // which item, rather than leaving the admin to wonder why a live offer is nowhere in the
        // app.
        if ($problems['warnings']) {
            Toastr::warning(translate('messages.this offer stays hidden until the item is available again')
                .' '.implode(' | ', $problems['warnings']));
        }

        Toastr::success(translate('messages.store added to bogo offer'));

        return back();
    }

    /**
     * Cancels an admin request or a denied enrolment, and removes an approved store.
     *
     * A store's pending request is rejected instead -- it is owed the refusal and a reason.
     */
    public function removeStore(string $id, string $enrollmentId): RedirectResponse
    {
        $enrollment = $this->service->findEnrollmentOfOfferIdOrFail($id, $enrollmentId);

        if ($blocked = $this->adminRemoveBlockedReason($enrollment)) {
            Toastr::error($blocked);

            return back();
        }

        // Read before the delete, and only an approved store is told: cancelling an invitation
        // nobody accepted, or clearing a request already refused, is not news to the store.
        $wasApproved = $enrollment->status === BogoOfferStore::STATUS_APPROVED;
        $removedStoreId = $enrollment->store_id;

        $this->service->removeEnrollment($enrollment);

        if ($wasApproved) {
            PromotionStoreRemoved::dispatch(BogoOffer::PROMOTION, $this->service->findOffer($id), $removedStoreId);
        }

        Toastr::success(translate('messages.store removed from bogo offer'));

        return back();
    }

    /**
     * Feeds the "Select Item" picker in the Add Store drawer.
     *
     * Scoped to the chosen store, and flags unavailable items rather than hiding them so the
     * picker can grey them out.
     */
    public function getStoreItems(BogoStoreItemsRequest $request): JsonResponse
    {
        // Scoped to the current module as well as to the store: the two agree for any store the
        // Add Store picker offered, and a store_id typed in by hand must not reach another
        // module's menu.
        return response()->json(
            $this->storeItemPickerOptions((int) $request->input('store_id'), $request->input('search'), $this->currentModuleId()),
            200
        );
    }

    public function exportList(Request $request)
    {
        // Same counting rule as the list, or the export would contradict the screen it came from.
        $offers = $this->service->listForExport($this->currentModuleId(), $request);

        return Excel::download(
            new BogoOfferExport(['data' => $offers, 'search' => $request->input('search')]),
            'BogoOffer.'.($request->input('type') === 'csv' ? 'csv' : 'xlsx')
        );
    }

    public function exportEnrollmentList(Request $request, string $id)
    {
        $offer = $this->findInCurrentModule($id);

        $enrollments = $this->enrollmentQuery($offer, $request->input('search'))->get();

        return Excel::download(
            new BogoOfferStoreExport([
                'offer' => $offer,
                'enrollments' => $enrollments,
                'search' => $request->input('search'),
            ]),
            'BogoOfferStore.'.($request->input('type') === 'csv' ? 'csv' : 'xlsx')
        );
    }

    /**
     * The enrolment list the detail screen and its export both read.
     *
     * Shared rather than duplicated so an export can never disagree with the table it was
     * downloaded from, including the search.
     */
    private function enrollmentQuery(BogoOffer $offer, ?string $search)
    {
        // store.storage backs logo_full_url, which every row renders. Without it the table is
        // one lazy load per store, and lazy loading throws outside production.
        //
        // item.storage backs each frozen line's item_image_full_url the same way: without it
        // DescribesFrozenItemLine::sourceImageDisk() falls through to a raw `storages` lookup
        // per line, which is a query per item rendered on the page rather than one for the lot.
        // Same relation list BundleService already loads for its own frozen lines.
        //
        // `items` itself is bare -- primeEnrollmentItems() (called on this same collection, for
        // the visibility check below) re-fetches and overwrites every line's `item` relation from
        // scratch, so eager-loading `items.item.*` here would only be discarded unread.
        return $this->service->enrollmentQueryFor($offer, $search);
    }

    /**
     * Add-on names and prices for a page of enrolments, resolved once.
     *
     * The frozen lines keep add-on ids only, and an add-on shown by name alone says nothing about
     * what it adds -- so both come back together.
     *
     * @return array{0: \Illuminate\Support\Collection, 1: \Illuminate\Support\Collection}
     */
    private function addOnLabels($enrollments): array
    {
        $ids = collect($enrollments)
            ->flatMap(fn (BogoOfferStore $enrollment) => $enrollment->items)
            ->flatMap(fn ($line) => $line->add_on_ids ?? [])
            ->unique()
            ->all();

        if (! $ids) {
            return [collect(), collect()];
        }

        $addOns = $this->service->addOnsByIds($ids);

        return [$addOns->pluck('name', 'id'), $addOns->pluck('price', 'id')];
    }

    /**
     * The two selection rules that reject an enrolment, in the order the drawer reports them.
     *
     * Returns a JSON response to hand straight back, or null when the selection is acceptable.
     */
    private function rejectSelection(BogoOffer $offer, Request $request, int $storeId, ?int $ignoreEnrollmentId = null): ?JsonResponse
    {
        $errors = $this->validateEnrollmentItems(
            $offer,
            $request->input('buy_items'),
            $request->input('get_items'),
            $storeId
        );

        if ($errors) {
            return response()->json(['errors' => $errors], 403);
        }

        $signature = $this->buildCombinationSignature($request->input('buy_items'), $request->input('get_items'));

        if ($this->combinationTaken($storeId, $signature, $ignoreEnrollmentId)) {
            return $this->enrollmentError('combination', translate('messages.this buy get combination is already used by the store'));
        }

        return null;
    }

    private function enrollmentError(string $code, string $message): JsonResponse
    {
        return response()->json(['errors' => [['code' => $code, 'message' => $message]]], 403);
    }

    /**
     * The alternate-language title and description rows.
     *
     * TranslationRepository indexes into $request[$attribute] directly, so an optional field the
     * form did not post would fatal there rather than simply having nothing to write.
     */
    private function saveTranslations(Request $request, BogoOffer $offer, bool $updating): void
    {
        foreach (['title', 'description'] as $attribute) {
            if (! is_array($request->input($attribute))) {
                continue;
            }

            $updating
                ? $this->translationRepo->updateByModel(request: $request, model: $offer, modelPath: BogoOffer::class, attribute: $attribute)
                : $this->translationRepo->addByModel(request: $request, model: $offer, modelPath: BogoOffer::class, attribute: $attribute);
        }
    }

    /**
     * The module the panel is currently in.
     *
     * Every admin screen is scoped by the header's module switcher -- CurrentModule middleware
     * puts the choice in the session and in config -- so an offer belongs to whichever module the
     * admin was looking at, exactly as a campaign or a coupon does. There is no module field on
     * the form: posting one would switch the panel rather than set an attribute, since the
     * middleware treats a module_id in the request as the switcher being used.
     */
    private function currentModuleId(): ?int
    {
        return Config::get('module.current_module_id');
    }

    /**
     * An offer of the current module, or a 404.
     *
     * Scoping the read rather than only the list is what stops an id typed into the address bar
     * reaching an offer belonging to a module the admin has not switched to -- the same rule
     * CouponService applies when it 404s a coupon from another module.
     */
    private function findInCurrentModule(string $id, bool $translations = false): BogoOffer
    {
        return $this->service->findInModuleOrFail($translations, $this->currentModuleId(), $id);
    }
}
