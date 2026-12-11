<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\FlashSaleAddRequest;
use App\Http\Requests\Admin\FlashSaleProductAddRequest;
use App\Http\Requests\Admin\FlashSaleUpdateRequest;
use App\Services\Item\ItemService;
use App\Services\Marketing\FlashSaleItemService;
use App\Services\Marketing\FlashSaleService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Flash sales and their member items (Phase 4 slice 9, doc section 48).
 *
 * `store_product` refuses in four different ways and every one of them is a Toastr plus a redirect
 * back, so the order below is the original's and the order is what distinguishes them: already a
 * member, then stock exceeded, then the discount computed, then discount at or above price. The
 * last can only be judged after the calculation, which is why it is not a validation rule.
 */
class FlashSaleController extends Controller
{
    public function __construct(
        protected FlashSaleService $flashSaleService,
        protected FlashSaleItemService $flashSaleItemService,
    ) {
    }

    public function index(Request $request): View
    {
        return view('admin-views.flash-sale.index', [
            'flash_sales' => $this->flashSaleService->getAdminList(
                ['search' => $request['search'] ?? null],
                ['per_page' => config('default_pagination'), 'page' => $request->input('page', 1)]
            ),
        ]);
    }

    public function store(FlashSaleAddRequest $request): RedirectResponse
    {
        $input = $request->all();

        if (! $this->flashSaleService->splitIsWhole($input)) {
            Toastr::error(translate('messages.Invalid distribution of discount'));

            return back();
        }

        $this->flashSaleService->create($input);

        Toastr::success(translate('Added successfully'));

        return back();
    }

    public function edit(mixed $id): View
    {
        return view('admin-views.flash-sale.edit', [
            'flash_sale' => $this->flashSaleService->findWithTranslations($id),
        ]);
    }

    public function update(FlashSaleUpdateRequest $request, mixed $id): RedirectResponse
    {
        $input = $request->all();

        if (! $this->flashSaleService->splitIsWhole($input)) {
            Toastr::error(translate('messages.Invalid distribution of discount'));

            return back();
        }

        $this->flashSaleService->update($this->flashSaleService->findOrFail($id), $input);

        Toastr::success(translate('Updated successfully'));

        return back();
    }

    public function delete(Request $request): RedirectResponse
    {
        $this->flashSaleService->delete($this->flashSaleService->findOrFail($request->id));

        Toastr::success(translate('Deleted successfully'));

        return back();
    }

    /** A sale that does not exist is not an error here — the success toast shows either way. */
    public function publish(Request $request): RedirectResponse
    {
        if ($sale = $this->flashSaleService->find($request->id)) {
            $this->flashSaleService->publish($sale, $request->publish);
        }

        Toastr::success(translate('messages.Flash sale publish updated'));

        return back();
    }

    public function add_product(Request $request, mixed $id): View
    {
        $flash_sale = $this->flashSaleService->findOrFail($id);

        return view('admin-views.flash-sale.product-index', [
            'flash_sale' => $flash_sale,
            'items' => $this->flashSaleItemService->getAdminMemberList(
                $flash_sale->id,
                $request['search'] ?? null,
                ['per_page' => config('default_pagination'), 'page' => $request->input('page', 1)]
            ),
        ]);
    }

    public function store_product(FlashSaleProductAddRequest $request): RedirectResponse
    {
        $input = $request->all();

        if ($this->flashSaleItemService->findInSale($request->flash_sale_id, $request->item_id)) {
            Toastr::error(translate('messages.Item already exists'));

            return back();
        }

        $item = app(ItemService::class)->findAnyStore($request->item_id);

        // Guarded as of section 49: this used to read `->stock` on null and answer 500. Refused the
        // same way as the three neighbouring checks, so the screen behaves consistently.
        if (! $item) {
            Toastr::error(translate('messages.No data found'));

            return back();
        }

        if ($request->stock > $item->stock) {
            Toastr::error(translate('messages.Item stock exceeded'));

            return back();
        }

        [$discountAmount, $price] = $this->flashSaleItemService->priceWithDiscount($item, $input);

        if ($discountAmount >= $item->price) {
            Toastr::error(translate('messages.Item discount amount exceeded'));

            return back();
        }

        $this->flashSaleItemService->createForSale($input, $discountAmount, $price);

        Toastr::success(translate('Added successfully'));

        return back();
    }

    public function delete_product(Request $request): RedirectResponse
    {
        $this->flashSaleItemService->delete($this->flashSaleItemService->findOrFail($request->id));

        Toastr::success(translate('Deleted successfully'));

        return back();
    }

    public function status_product(Request $request): RedirectResponse
    {
        $member = $this->flashSaleItemService->find($request->id);

        // Guarded as of section 49: an unknown member id used to answer 500.
        if (! $member) {
            Toastr::error(translate('messages.No data found'));

            return back();
        }

        $this->flashSaleItemService->updateStatus($member, $request->status);

        Toastr::success(translate('messages.Flash sale publish updated'));

        return back();
    }
}
