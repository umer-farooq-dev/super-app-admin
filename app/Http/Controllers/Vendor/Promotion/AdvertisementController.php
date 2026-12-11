<?php

namespace App\Http\Controllers\Vendor\Promotion;

use App\Support\Vendor\StoreContext;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Admin\AdvertisementStoreRequest;
use App\Http\Requests\Admin\AdvertisementUpdateRequest;
use App\Http\Requests\Panel\Vendor\Promotion\AdvertisementStatusRequest;
use App\Models\Advertisement;
use App\Services\Item\ReviewService;
use App\Services\Marketing\AdvertisementService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

/**
 * The store's advertisement requests.
 *
 * `AdvertisementService` already held the whole lifecycle for the vendor API — create, update,
 * copy, delete, the attachment handling and the `AdvertisementRequested` dispatch — so this
 * controller is now the form-shaping half only. Two places where the service could **not** simply
 * be reused as-is are called out below; both would have quietly undone something the panel does on
 * purpose.
 *
 * `AdvertisementStoreRequest` / `AdvertisementUpdateRequest` stay in `App\Http\Requests\Admin\`
 * rather than moving under `Panel/` (§6c D14): both are shared with
 * `Admin\Promotion\AdvertisementController`, so they are not panel-only.
 */
class AdvertisementController extends BaseController
{
    public function __construct(
        protected AdvertisementService $advertisementService,
        protected ReviewService $reviewService,
    ) {
    }

    public function index(?Request $request): View|Collection|LengthAwarePaginator|RedirectResponse|null
    {
        $storeId = StoreContext::id();

        return view('vendor-views.advertisement.list', [
            'adds' => $this->advertisementService->getStorePanelList([
                'store_id' => $storeId,
                'type' => $request?->input('type'),
                'ads_type' => $request?->input('ads_type'),
                'search' => $request?->input('search'),
            ], ['per_page' => config('default_pagination'), 'page' => $request?->input('page', 1)]),
            'total_adds' => $this->advertisementService->countForStore($storeId),
        ]);
    }

    public function create(): View
    {
        return view('vendor-views.advertisement.create', $this->formChrome());
    }

    public function store(AdvertisementStoreRequest $request): JsonResponse
    {
        $this->advertisementService->create($this->payload($request));

        return response()->json(['type' => 'vendor', 'message' => translate('Added successfully')], 200);
    }

    public function show(Request $request, mixed $advertisement): View
    {
        $storeId = StoreContext::id();
        $pageType = $request->input('request_page_type');
        $neighbours = $this->advertisementService->neighbourIds($storeId, $advertisement, $pageType);

        return view('vendor-views.advertisement.details', [
            'advertisement' => $this->advertisementService->findForPanelOrFail($advertisement, $storeId),
            'nextId' => $neighbours['next'],
            'previousId' => $neighbours['previous'],
            'request_page_type' => $pageType,
            'language' => getWebConfig('language'),
            'defaultLang' => $this->defaultLang(),
        ]);
    }

    public function edit(Request $request, mixed $advertisement): View
    {
        return view('vendor-views.advertisement.edit', [
            'advertisement' => $this->advertisementService->findForPanelOrFail($advertisement, StoreContext::id()),
            'request_page_type' => $request->request_page_type,
            // edit.blade.php asked Request::is('.../copy-advertisement/*') on four lines
            'is_copy' => $request->is('vendor-panel/advertisement/copy-advertisement/*'),
        ] + $this->formChrome());
    }

    /**
     * A store pauses its own advertisement, or resumes one it paused.
     *
     * Goes through `updateStoreStatus()` rather than the service's `updateStatus()`, which accepts
     * `approved` from any state — for a store that would wave an advertisement past review. The
     * restriction lives in the service now so the API cannot drift from it by accident.
     */
    public function status(AdvertisementStatusRequest $request): RedirectResponse
    {
        $changed = $this->advertisementService->updateStoreStatus($request->input('id'), [
            'store_id' => StoreContext::id(),
            'status' => $request->input('status'),
            'pause_note' => $request->input('pause_note'),
            'cancellation_note' => $request->input('cancellation_note'),
        ]);

        abort_if($changed === null, 404);

        if (in_array($request->input('status'), ['paused', 'approved'], true)) {
            Toastr::success(translate('Updated successfully'));
        }

        return back();
    }

    public function update(AdvertisementUpdateRequest $request, Advertisement $advertisement): JsonResponse
    {
        $this->authorizeAdvertisement($advertisement);
        $payload = $this->payload($request);

        // Changing the promotion type needs the other type's files; the screen reads `file_required`
        // from a 200 rather than from a validation error bag.
        $errors = $this->advertisementService->attachmentErrors($advertisement->id, $payload);

        if ($errors !== []) {
            return response()->json(['file_required' => 1, 'message' => $errors['file_required'][0]], 200);
        }

        $this->advertisementService->update($advertisement->id, $payload);

        return response()->json(['message' => translate('Updated successfully')], 200);
    }

    public function destroy(mixed $id): RedirectResponse
    {
        abort_unless($this->advertisementService->delete($id, ['store_id' => StoreContext::id()]), 404);

        Toastr::success(translate('Deleted successfully'));

        return back();
    }

    /** The edit form again, pre-filled from an existing advertisement, saving as a new one. */
    public function copyAdd(Request $request, Advertisement $advertisement): View
    {
        $this->authorizeAdvertisement($advertisement);
        $advertisement->loadMissing(['storage', 'store.storage']);

        return view('vendor-views.advertisement.edit', [
            'advertisement' => $advertisement,
            'request_page_type' => $request->request_page_type,
            'is_copy' => $request->is('vendor-panel/advertisement/copy-advertisement/*'),
        ] + $this->formChrome());
    }

    public function copyAddPost(Advertisement $advertisement, AdvertisementUpdateRequest $request): JsonResponse
    {
        $this->authorizeAdvertisement($advertisement);

        $this->advertisementService->copy($advertisement->id, $this->payload($request));

        return response()->json(['message' => translate('messages.Advertisement Copied Successfully')], 200);
    }

    /**
     * Advertisements arrive by route model binding, which knows nothing of stores; only this
     * store's own may be edited or copied.
     */
    private function authorizeAdvertisement(Advertisement $advertisement): void
    {
        abort_unless((string) $advertisement->store_id === (string) StoreContext::id(), 404);
    }

    /**
     * The service's input shape, built from the panel's form.
     *
     * The panel posts `lang[]` with parallel `title[]` / `description[]`, and one `dates` string of
     * `m/d/Y - m/d/Y`; the API posts a `translations` JSON instead, which is why
     * `AdvertisementPayloadTrait` cannot be reused here.
     */
    private function payload(Request $request): array
    {
        $isStorePromotion = $request->input('advertisement_type') === 'store_promotion';
        [$createdByType, $createdById] = $this->creator();
        $defaultIndex = array_search('default', (array) $request->input('lang', []));

        return [
            'store_id' => StoreContext::id(),
            'vendor_id' => $createdById,
            'created_by_type' => $createdByType,
            'created_by_id' => $createdById,
            'advertisement_type' => $request->input('advertisement_type'),
            'title' => $request->input('title.'.$defaultIndex),
            'description' => $request->input('description.'.$defaultIndex),
            'start_date' => $this->dateRange($request)[0],
            'end_date' => $this->dateRange($request)[1],
            'is_rating_active' => $isStorePromotion ? ($request->input('rating') ?? 0) : 0,
            'is_review_active' => $isStorePromotion ? ($request->input('review') ?? 0) : 0,
            'translations' => $this->translationRows($request),
            'cover_image' => $isStorePromotion ? $request->file('cover_image') : null,
            'profile_image' => $isStorePromotion ? $request->file('profile_image') : null,
            'video_attachment' => $isStorePromotion ? null : $request->file('video_attachment'),
        ];
    }

    /**
     * Who asked for it. An employee acting for the store is recorded as the employee, which is why
     * the service takes the creator rather than assuming the owner.
     */
    private function creator(): array
    {
        if (auth('vendor_employee')->check()) {
            return ['App\Models\VendorEmployee', auth('vendor_employee')->id()];
        }

        return ['App\Models\Vendor', request('vendor')?->id ?? auth('vendor')->id()];
    }

    /** `m/d/Y - m/d/Y` to a start-of-day / end-of-day pair; nulls when it is not that shape. */
    private function dateRange(Request $request): array
    {
        $value = (string) $request->input('dates');

        if (! str_contains($value, ' - ')) {
            return [null, null];
        }

        [$start, $end] = explode(' - ', $value, 2);

        try {
            return [
                \Carbon\Carbon::createFromFormat('m/d/Y', trim($start))->startOfDay(),
                \Carbon\Carbon::createFromFormat('m/d/Y', trim($end))->endOfDay(),
            ];
        } catch (\Throwable) {
            return [null, null];
        }
    }

    /** `default` is skipped; a filled value is written, and the app's locale falls back to default. */
    private function translationRows(Request $request): array
    {
        $appLocale = str_replace('_', '-', app()->getLocale());
        $defaultIndex = array_search('default', (array) $request->input('lang', []));
        $rows = [];

        foreach ((array) $request->input('lang', []) as $index => $locale) {
            if ($locale === 'default') {
                continue;
            }

            foreach (['title', 'description'] as $key) {
                $value = $request->input($key.'.'.$index);
                $default = $request->input($key.'.'.$defaultIndex);

                if ($appLocale === $locale && ! $value) {
                    $rows[] = ['locale' => $locale, 'key' => $key, 'value' => $default];
                } elseif ($value) {
                    $rows[] = ['locale' => $locale, 'key' => $key, 'value' => $value];
                }
            }
        }

        return $rows;
    }

    /** Language tabs plus the store's review headline, which both forms show. */
    private function formChrome(): array
    {
        return [
            'language' => getWebConfig('language'),
            'defaultLang' => $this->defaultLang(),
        ] + $this->reviewService->storeHeadline(StoreContext::store());
    }

    private function defaultLang(): string
    {
        return str_replace('_', '-', app()->getLocale());
    }
}
