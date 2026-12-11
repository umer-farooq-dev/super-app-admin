<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SmartBannerFormRequest;
use App\Models\SmartBanner;
use App\Services\Marketing\SmartBannerService;
use Brian2694\Toastr\Facades\Toastr;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Smart banners, per zone (Phase 4 slice 14, doc section 55).
 *
 * The `SmartBanner` import is a **type hint only** — the ratchet is about `Model::` static calls.
 *
 * `store` and `update` answer JSON, wrap their writes in a transaction and translate any throw into
 * a JSON body — including the validator's own 422 and the overlap check's 409, which `errorResponse`
 * passes through untouched. That shape is the screen's contract, so it is reproduced exactly.
 *
 * The API side only reads these (`Api/V1/Customer/Promotion/SmartBannerController::index`), so
 * there is no write twin (checked per §35).
 */
class SmartBannerController extends Controller
{
    public function __construct(
        protected SmartBannerService $smartBannerService,
    ) {
    }

    public function index(Request $request, mixed $zone_id): View
    {
        return view('admin-views.zone.smart-banner.index', [
            'zone' => $this->smartBannerService->findZoneOrFail($zone_id),
            'banners' => $this->smartBannerService->getAdminList($zone_id, $request->search, [
                'per_page' => config('default_pagination'),
                'page' => $request->input('page', 1),
            ]),
            'language' => \getWebConfig('language') ?? [],
            'modules' => $this->smartBannerService->modulesForZone($zone_id),
            'positions' => [
                'top' => translate('messages.Top'),
                'bottom' => translate('messages.Bottom'),
            ],
        ]);
    }

    public function store(SmartBannerFormRequest $request, mixed $zone_id): JsonResponse
    {
        $this->smartBannerService->findZoneOrFail($zone_id);

        try {
            $banner = $this->smartBannerService->createWithTranslations(
                $zone_id,
                $this->payload($request),
                $this->smartBannerService->uploadImage($request->file('image')),
                $request->all()
            );
        } catch (\Throwable $e) {
            return $this->errorResponse($e);
        }

        return response()->json([
            'status' => true,
            'message' => translate('Added successfully'),
            'data' => $this->formatForJson($banner->fresh()),
        ]);
    }

    public function edit(mixed $id): JsonResponse
    {
        return response()->json([
            'status' => true,
            'data' => $this->formatForJson($this->smartBannerService->findForEdit($id), true),
        ]);
    }

    public function update(SmartBannerFormRequest $request, mixed $id): JsonResponse
    {
        $banner = $this->smartBannerService->findOrFail($id);

        try {
            $this->smartBannerService->updateWithTranslations(
                $banner,
                $this->payload($request),
                $request->hasFile('image')
                    ? $this->smartBannerService->replaceImage($banner, $request->file('image'))
                    : null,
                $request->all()
            );
        } catch (\Throwable $e) {
            return $this->errorResponse($e);
        }

        return response()->json([
            'status' => true,
            'message' => translate('Updated successfully'),
            'data' => $this->formatForJson($banner->fresh()),
        ]);
    }

    public function view(mixed $id): JsonResponse
    {
        return response()->json([
            'status' => true,
            'data' => $this->formatForJson($this->smartBannerService->findForView($id)),
        ]);
    }

    public function status(mixed $id, mixed $status): RedirectResponse
    {
        $this->smartBannerService->updateStatus($this->smartBannerService->findOrFail($id), $status);

        Toastr::success(translate('messages.Smart banner status updated'));

        return back();
    }

    public function destroy(mixed $id): RedirectResponse
    {
        $this->smartBannerService->delete($this->smartBannerService->findOrFail($id));

        Toastr::success(translate('Deleted successfully'));

        return back();
    }

    public function categoriesByModule(mixed $module_id): JsonResponse
    {
        return response()->json([
            'status' => true,
            'data' => $this->smartBannerService->categoriesForModule($module_id),
        ]);
    }

    public function storesByModuleZone(mixed $module_id, mixed $zone_id): JsonResponse
    {
        return response()->json([
            'status' => true,
            'data' => $this->smartBannerService->storesForModuleZone($module_id, $zone_id),
        ]);
    }

    /**
     * The columns a banner is saved with, read off the validated form.
     *
     * `redirect_target_id` is forced to null for the two redirect types that have no target, so a
     * stale id left in the form cannot be stored against them.
     */
    private function payload(SmartBannerFormRequest $request): array
    {
        return [
            'module_id' => $request->module_id ?: null,
            'active_days' => $request->active_days,
            'start_date' => $this->rangePart($request->active_days === 'custom_date' ? $request->date_range : null, 0, 'date'),
            'end_date' => $this->rangePart($request->active_days === 'custom_date' ? $request->date_range : null, 1, 'date'),
            'start_time' => $this->rangePart($request->time_range, 0, 'time'),
            'end_time' => $this->rangePart($request->time_range, 1, 'time'),
            'position' => $request->position,
            'redirect_type' => $request->redirect_type,
            'redirect_target_id' => in_array($request->redirect_type, ['module_home', 'offer_page'], true)
                ? null
                : ($request->redirect_target_id ?: null),
        ];
    }

    /**
     * One side of a `A - B` range box.
     *
     * The date pair is only read when **both** sides are present — the original required that, so a
     * half-filled date range stores neither end. The time pair is read side by side, so a start with
     * no end is kept and means "until you turn it off".
     */
    private function rangePart(?string $range, int $index, string $kind): ?string
    {
        if (! filled($range)) {
            return null;
        }

        [$start, $end] = array_pad(explode(' - ', $range), 2, null);

        if ($kind === 'date') {
            return ($start && $end) ? Carbon::parse(trim([$start, $end][$index]))->toDateString() : null;
        }

        $part = [$start, $end][$index];

        return $part ? Carbon::parse(trim($part))->format('H:i:s') : null;
    }

    /** Everything the screen's JS reads off one banner, including both locale maps. */
    private function formatForJson(SmartBanner $banner, bool $forEdit = false): array
    {
        $banner->loadMissing(['translations', 'module']);

        [$titles, $subtitles] = $this->localeMaps($banner);

        $timeRangeFormatted = translate('messages.All day');

        if ($banner->start_time) {
            $timeRangeFormatted = Carbon::parse($banner->start_time)->format('g:i A').' - '.($banner->end_time
                ? Carbon::parse($banner->end_time)->format('g:i A')
                : translate('messages.Until you turn off'));
        }

        $redirectTypeLabels = [
            'category' => translate('messages.Category'),
            'module_home' => translate('messages.Module home'),
            'store_page' => $this->smartBannerService->isProviderModule($banner->module)
                ? translate('messages.Provider page')
                : translate('messages.Store page'),
            'offer_page' => translate('messages.Offer page'),
        ];

        return [
            'id' => $banner->id,
            'zone_id' => $banner->zone_id,
            'module_id' => $banner->module_id,
            'module_name' => $banner->module?->module_name,
            'active_days' => $banner->active_days,
            'start_date' => $banner->start_date,
            'end_date' => $banner->end_date,
            'start_date_formatted' => $banner->start_date ? Carbon::parse($banner->start_date)->format('m/d/Y') : null,
            'end_date_formatted' => $banner->end_date ? Carbon::parse($banner->end_date)->format('m/d/Y') : null,
            'start_time' => $banner->start_time,
            'end_time' => $banner->end_time,
            'time_range_formatted' => $timeRangeFormatted,
            'position' => $banner->position,
            'redirect_type' => $banner->redirect_type,
            'redirect_type_label' => $redirectTypeLabels[$banner->redirect_type] ?? $banner->redirect_type,
            'redirect_target_id' => $banner->redirect_target_id,
            'redirect_target_label' => $this->smartBannerService->targetLabel($banner),
            'status' => (bool) $banner->status,
            'image' => $banner->image,
            'image_full_url' => $banner->image_full_url,
            'title' => $titles[app()->getLocale()] ?? $titles['default'] ?? '',
            'subtitle' => $subtitles[app()->getLocale()] ?? $subtitles['default'] ?? '',
            'titles' => $titles,
            'subtitles' => $subtitles,
        ];
    }

    /** The banner's title and subtitle per locale, with a `default` entry that falls back to the first one. */
    private function localeMaps(SmartBanner $banner): array
    {
        $titles = [];
        $subtitles = [];

        foreach ($banner->translations as $translation) {
            if ($translation->key === 'title') {
                $titles[$translation->locale] = $translation->value;
            } elseif ($translation->key === 'subtitle') {
                $subtitles[$translation->locale] = $translation->value;
            }
        }

        if (! isset($titles['default']) || $titles['default'] === null) {
            $titles['default'] = $banner->getAttributes()['title'] ?? ($titles[array_key_first($titles) ?? null] ?? null);
        }

        if (! isset($subtitles['default']) || $subtitles['default'] === null) {
            $subtitles['default'] = $banner->getAttributes()['subtitle'] ?? ($subtitles[array_key_first($subtitles) ?? null] ?? null);
        }

        return [$titles, $subtitles];
    }

    private function errorResponse(\Throwable $e): JsonResponse
    {
        if ($e instanceof \Illuminate\Http\Exceptions\HttpResponseException && $e->getResponse() instanceof JsonResponse) {
            return $e->getResponse();
        }

        if ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpException && $e->getResponse() instanceof JsonResponse) {
            return $e->getResponse();
        }

        return response()->json([
            'status' => false,
            'message' => $e->getMessage() ?: 'Server error',
        ], 500);
    }
}
