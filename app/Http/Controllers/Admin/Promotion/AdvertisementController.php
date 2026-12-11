<?php

namespace App\Http\Controllers\Admin\Promotion;

use App\Events\Store\AdvertisementStatusChanged;
use App\Events\Store\AdvertisementCreatedByAdmin;
use Carbon\Carbon;
use Illuminate\Http\Request;
use App\Models\Advertisement;
use App\Rules\WordValidation;
use App\Http\Controllers\Controller;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Support\Facades\Storage;
use App\Http\Requests\Admin\AdvertisementStoreRequest;
use App\Http\Requests\Admin\AdvertisementUpdateRequest;
use App\Services\Marketing\AdvertisementService;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class AdvertisementController extends Controller
{
    /** The message each notification status shows. The chain this replaces said the same. */
    private const STATUS_MESSAGES = [
        'paused' => 'Advertisement Paused Successfully',
        'resumed' => 'Advertisement Resumed Successfully',
        'denied' => 'Advertisement Denied Successfully',
        'approved' => 'Advertisement approved Successfully',
    ];

    public function __construct(
        protected AdvertisementService $advertisementService,
    ) {
    }

    public function index(Request $request): View
    {
        return view('admin-views.advertisement.list', [
            'adds' => $this->advertisementService->adminList($request->ads_type, $request['search'], [
                'per_page' => config('default_pagination'),
                'page' => $request->input('page', 1),
            ]),
            'total_adds' => $this->advertisementService->adminNextPriority(),
            'ads_count' => $this->advertisementService->adminCount(),
        ]);
    }

    public function requestList(Request $request): View
    {
        return view('admin-views.advertisement.request-list', [
            'adds' => $this->advertisementService->adminRequestList($request->type, $request['search'], [
                'per_page' => config('default_pagination'),
                'page' => $request->input('page', 1),
            ]),
            'count' => $this->advertisementService->adminRequestCount(),
            'type' => $request->type,
        ]);
    }

    public function create(): View
    {
        return view('admin-views.advertisement.create', [
            'total_adds' => $this->advertisementService->adminNextPriority(),
            'defaultLang' => str_replace('_', '-', app()->getLocale()),
            'language' => getWebConfig('language'),
        ]);
    }

    public function store(AdvertisementStoreRequest $request): JsonResponse
    {
        $advertisement = $this->advertisementService->adminCreate(
            $request->all(),
            $this->attachments($request),
        );

        $this->advertisementService->adminSaveTranslations($request, $advertisement);

        try {
            AdvertisementCreatedByAdmin::dispatch($advertisement);
        } catch (\Throwable $th) {
            Log::warning('promotion.advertisement_controller.store_failed', [
                'error' => $th->getMessage(),
                'file' => $th->getFile().':'.$th->getLine(),
            ]);
        }

        return response()->json(['type' => 'admin', 'message' => translate('Added successfully')], 200);
    }

    public function show($advertisement, Request $request): View
    {
        $request_page_type = $request->request_page_type;
        $neighbours = $this->advertisementService->adminNeighbourIds($advertisement, $request_page_type);

        return view('admin-views.advertisement.details', [
            'advertisement' => $this->advertisementService->adminFindOrFail($advertisement),
            'nextId' => $neighbours['next'],
            'previousId' => $neighbours['previous'],
            'request_page_type' => $request_page_type,
            'language' => getWebConfig('language'),
            'defaultLang' => str_replace('_', '-', app()->getLocale()),
        ]);
    }

    public function edit(Request $request, Advertisement $advertisement): View
    {
        $advertisement->loadMissing(['storage', 'store.storage', 'translations']);

        return view('admin-views.advertisement.edit', [
            'advertisement' => $advertisement,
            'total_adds' => $this->advertisementService->adminNextPriority(),
            'request_page_type' => $request->request_page_type,
            'language' => getWebConfig('language'),
            'defaultLang' => str_replace('_', '-', app()->getLocale()),
        ]);
    }

    public function status(Request $request): RedirectResponse
    {
        $request->validate([
            'pause_note' => ['required_if:status,paused', new WordValidation],
            'cancellation_note' => ['required_if:status,denied', new WordValidation],
        ]);

        $advertisement = $this->advertisementService->adminFind($request->id, ['store']);

        if (! $advertisement) {
            Toastr::error(translate('No data found'));

            return back();
        }

        $notificationStatus = $this->advertisementService->adminSetStatus(
            $advertisement,
            $request->status,
            $request->pause_note,
            $request->cancellation_note,
            $request->approved,
        );

        Toastr::success(translate('messages.'.self::STATUS_MESSAGES[$notificationStatus]));

        try {
            AdvertisementStatusChanged::dispatch($advertisement, $notificationStatus);
        } catch (\Throwable $th) {
            Log::warning('promotion.advertisement_controller.status_failed', [
                'error' => $th->getMessage(),
                'file' => $th->getFile().':'.$th->getLine(),
            ]);
        }

        return back();
    }
    public function paidStatus(Request $request): RedirectResponse
    {
        $advertisement = $this->advertisementService->adminFind($request->add_id);

        if (! $advertisement) {
            Toastr::error(translate('No data found'));

            return back();
        }

        $this->advertisementService->adminTogglePaid($advertisement);

        Toastr::success(translate('Updated successfully'));

        return back();
    }
    public function priority(Request $request): RedirectResponse
    {
        $advertisement = $this->advertisementService->adminFind($request->priority_id);

        if (! $advertisement) {
            Toastr::error(translate('No data found'));

            return back();
        }

        $this->advertisementService->adminSetPriority($advertisement, $request->priority_value);

        Toastr::success(translate('Updated successfully'));

        return back();
    }

    public function update(AdvertisementUpdateRequest $request, Advertisement $advertisement): JsonResponse
    {
        $result = $this->advertisementService->adminUpdate(
            $advertisement,
            $request->all(),
            $this->attachments($request),
        );

        // The screen's own contract: a type change without the file the new type needs answers 200
        // with `file_required`, not a validation error.
        if (isset($result['file_required'])) {
            return response()->json($result, 200);
        }

        $this->advertisementService->adminSaveTranslations($request, $advertisement);

        try {
            if ($request->request_page_type) {
                AdvertisementStatusChanged::dispatch($advertisement, 'approved');
            }
        } catch (\Throwable $th) {
            Log::warning('promotion.advertisement_controller.update_failed', [
                'error' => $th->getMessage(),
                'file' => $th->getFile().':'.$th->getLine(),
            ]);
        }

        return response()->json($result, 200);
    }

    public function copyAdd(Advertisement $advertisement): View
    {
        $advertisement->loadMissing(['storage', 'store.storage']);

        return view('admin-views.advertisement.edit', [
            'advertisement' => $advertisement,
            'total_adds' => $this->advertisementService->adminNextPriority(),
            'language' => getWebConfig('language'),
            'defaultLang' => str_replace('_', '-', app()->getLocale()),
        ]);
    }
    public function updateDate(Advertisement $advertisement, Request $request): RedirectResponse
    {
        if (! $this->advertisementService->adminSetDates($advertisement, $request->start_date, $request->end_date)) {
            Toastr::error(translate('messages.End date must be greater than start date'));

            return back();
        }

        Toastr::success(translate('Validity updated'));

        return back();
    }

    public function copyAddPost(Advertisement $advertisement, AdvertisementUpdateRequest $request): JsonResponse
    {
        $copy = $this->advertisementService->adminCopy(
            $advertisement,
            $request->all(),
            $this->attachments($request),
        );

        $this->advertisementService->adminSaveTranslations($request, $copy);

        try {
            AdvertisementCreatedByAdmin::dispatch($copy);
        } catch (\Throwable $th) {
            Log::warning('promotion.advertisement_controller.copy_add_post_failed', [
                'error' => $th->getMessage(),
                'file' => $th->getFile().':'.$th->getLine(),
            ]);
        }

        return response()->json(['message' => translate('Added successfully')], 200);
    }

    /** The three attachment fields, as whichever of them the form actually sent. */
    private function attachments(Request $request): array
    {
        $files = [];

        foreach (['cover_image', 'profile_image', 'video_attachment'] as $field) {
            if ($request->hasFile($field)) {
                $files[$field] = $request->file($field);
            }
        }

        return $files;
    }


    public function destroy(string $id): RedirectResponse
    {
        $this->advertisementService->adminDelete($this->advertisementService->adminFind($id));

        // Reports success even for an id that was not there -- the screen has always done that.
        Toastr::success(translate('Deleted successfully'));

        return back();
    }






}
