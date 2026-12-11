<?php

namespace App\Http\Controllers\Vendor\Promotion;

use App\Services\System\DateTimeFormatService;
use App\Support\Vendor\StoreContext;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Panel\Vendor\Promotion\BannerStoreRequest;
use App\Http\Requests\Panel\Vendor\Promotion\BannerUpdateRequest;
use App\Services\Marketing\BannerService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * The store's own promotional banners.
 *
 * Every operation already existed on `BannerService` — `getPaginatedList`, `find`, `create`,
 * `update`, `updateStatus`, `delete` — and the vendor API's own BannerController calls the same
 * methods. The service scopes each lookup to `created_by = 'store'` and `data = <store id>`,
 * which the old controller did not (see the note in §10).
 *
 * `index()` keeps `?Request` because `App\Contracts\ControllerInterface` fixes that signature;
 * see the refactor doc §5 D1.
 */
class BannerController extends BaseController
{
    public function __construct(
        protected BannerService $bannerService,
        protected DateTimeFormatService $dateTimeFormatService,
    ) {
    }

    public function index(?Request $request): View|Collection|LengthAwarePaginator|RedirectResponse|null
    {
        $banners = $this->bannerService->getPaginatedList(
            filters: $this->storeFilters($request?->input('search')),
            paginate: ['per_page' => config('default_pagination'), 'page' => $request?->input('page', 1)],
        );

        return view('vendor-views.banner.index', [
            'banners' => $banners,
            'display' => $this->bannerDisplay($banners),
        ]);
    }

    public function store(BannerStoreRequest $request): RedirectResponse
    {
        $this->bannerService->create($request->payload(StoreContext::store()));

        Toastr::success(translate('Added successfully'));

        return back();
    }

    public function edit(mixed $banner): View|RedirectResponse
    {
        $found = $this->bannerService->find($banner, filters: $this->storeFilters());

        if (! $found) {
            Toastr::error(translate('messages.No data found'));

            return back();
        }

        return view('vendor-views.banner.edit', ['banner' => $found]);
    }

    public function update(BannerUpdateRequest $request, mixed $banner): RedirectResponse
    {
        $updated = $this->bannerService->update($banner, $request->payload(StoreContext::id()));

        $updated
            ? Toastr::success(translate('Updated successfully'))
            : Toastr::error(translate('messages.No data found'));

        return back();
    }

    public function updateStatus(mixed $id, mixed $status): RedirectResponse
    {
        $banner = $this->bannerService->updateStatus($id, (string) $status, $this->storeFilters());

        $banner
            ? Toastr::success(translate('messages.Banner status updated'))
            : Toastr::error(translate('messages.No data found'));

        return back();
    }

    public function destroy(mixed $banner): RedirectResponse
    {
        $this->bannerService->delete($banner, $this->storeFilters())
            ? Toastr::success(translate('Deleted successfully'))
            : Toastr::error(translate('messages.No data found'));

        return back();
    }

    /** Finished values for the listing — D11 keeps computation out of Blade entirely. */
    private function bannerDisplay(iterable $banners): array
    {
        $rows = [];

        foreach ($banners as $banner) {
            $rows[$banner->id] = [
                'title' => Str::limit($banner['title'], 25, '...'),
                'link' => Str::limit($banner['default_link'], 45, '...'),
                'created_date' => $this->dateTimeFormatService->date($banner->created_at),
                'created_at_full' => $this->dateTimeFormatService->dateTime($banner->created_at),
            ];
        }

        return $rows;
    }

    /** Every lookup on this screen is scoped to the signed-in store. */
    private function storeFilters(?string $search = null): array
    {
        return [
            'store_id' => StoreContext::id(),
            'search' => $search,
        ];
    }
}
