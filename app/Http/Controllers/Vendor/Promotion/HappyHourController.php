<?php

namespace App\Http\Controllers\Vendor\Promotion;

use App\Http\Controllers\BaseController;
use App\Models\HappyHour;
use App\Models\HappyHourStore;
use App\Models\Store;
use App\Services\Promotion\HappyHourVendorService;
use App\Support\Vendor\StoreContext;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The store's side of Happy Hour: join one, answer one the admin assigned, or leave.
 *
 * Every rule lives in HappyHourVendorService, which the store app's API controller calls too --
 * the panel and the app are one surface, so a rule that lived here would be a second opinion. The
 * controller's own job is the three things an API has no use for: the view, the toast and the
 * redirect.
 *
 * The store comes from the session via StoreContext, never from the request.
 */
class HappyHourController extends BaseController
{
    public function __construct(private readonly HappyHourVendorService $service) {}

    /**
     * Happy hours this store may see: switched on, in its module, and either still to come or one
     * it already joined.
     *
     * One it joined stays after it ends, marked expired and read-only, because removing it would
     * take away the only record of what ran.
     */
    public function index(?Request $request): View
    {
        $store = $this->store();

        // Records that the store has now seen these rows. It no longer silences the dashboard
        // prompt -- see the note on VendorPromotionInvitations.
        $this->service->markInvitationsSeen($store->id);

        $happyHours = $this->service->getList(
            filters: $this->filters($request, $store),
            paginate: ['per_page' => (int) config('default_pagination'), 'page' => (int) ($request?->input('page') ?: 1)],
        )->withQueryString();

        $this->service->primeRows($happyHours->getCollection(), $store);

        // Decides one line of the join confirmation: the promise that a Pro Member keeps their own
        // discount is only worth making where Pro Member is switched on.
        $proMemberEnabled = $this->service->proMemberEnabled();

        return view('vendor-views.promotions.happy-hour.list', compact('happyHours', 'store', 'proMemberEnabled'));
    }

    /** Drawer body for one happy hour, with this store's own enrolment if it has one. */
    public function getDetailView(string $id): View
    {
        $store = $this->store();
        $happyHour = $this->find($id, $store);

        $enrollment = $this->service->findEnrollment($happyHour->id, $store->id);

        // primeRows attaches what the drawer renders, including the visibility answer:
        // "approved" says the admin agreed, not that the discount is reaching customers.
        $this->service->primeRows([$happyHour], $store);

        $hiddenReasons = $happyHour->visibility['reasons'];

        return view('vendor-views.promotions.happy-hour.partials._detail_drawer', compact(
            'happyHour', 'enrollment', 'hiddenReasons'
        ));
    }

    /** Store-initiated join. Lands pending for the admin to approve. */
    public function join(string $id): RedirectResponse
    {
        $store = $this->store();

        return $this->toast($this->service->joinHappyHour($this->find($id, $store), $store));
    }

    /**
     * The store's answer to a happy hour the admin assigned it.
     *
     * Only an admin-initiated pending row can be answered -- a store cannot approve a request it
     * raised itself, and the service is the one that says so.
     */
    public function respond(Request $request, string $id, string $status): RedirectResponse
    {
        if (! in_array($status, [HappyHourStore::STATUS_APPROVED, HappyHourStore::STATUS_REJECTED], true)) {
            abort(404);
        }

        // Only a refusal carries a reason, so only a refusal is validated -- same as before.
        if ($status === HappyHourStore::STATUS_REJECTED) {
            $request->validate(['rejection_reason' => 'nullable|string|max:255']);
        }

        $store = $this->store();
        $happyHour = $this->find($id, $store);

        $enrollment = $this->service->findEnrollment($happyHour->id, $store->id) ?? abort(404);

        return $this->toast($this->service->respondToEnrollment(
            $enrollment,
            $happyHour,
            $store,
            $status,
            $request->input('rejection_reason'),
        ));
    }

    /**
     * Backs both Cancel Request and Leave -- the same delete, differing only in what the store is
     * told. An unanswered admin request is neither: it is responded to.
     */
    public function leave(string $id): RedirectResponse
    {
        $store = $this->store();

        $enrollment = $this->service->findEnrollment($id, $store->id) ?? abort(404);

        return $this->toast($this->service->deleteEnrollment($enrollment));
    }

    /**
     * The service answers in one shape for both surfaces; the panel turns it into a toast.
     *
     * An overlap is a warning because the store can fix it; anything else refused is an error.
     */
    private function toast(array $result): RedirectResponse
    {
        if (($result['status_code'] ?? 200) < 400) {
            Toastr::success($result['message']);
        } elseif (($result['code'] ?? null) === 'overlap') {
            Toastr::warning($result['message']);
        } else {
            Toastr::error($result['message']);
        }

        return back();
    }

    /** Out of module is not found: the happy hour does not reach this store at all. */
    private function find(string $id, Store $store): HappyHour
    {
        return $this->service->find($id, $store) ?? abort(404);
    }

    private function filters(?Request $request, Store $store): array
    {
        return [
            'search' => $request?->input('search'),
            'store_id' => $store->id,
            'module_id' => $store->module_id,
        ];
    }

    private function store(): Store
    {
        return StoreContext::store() ?? abort(404);
    }
}
