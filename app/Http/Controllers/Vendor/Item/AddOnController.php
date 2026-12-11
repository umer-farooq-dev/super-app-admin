<?php

namespace App\Http\Controllers\Vendor\Item;

use Modules\TaxModule\Services\SystemTaxSetupService;
use App\Services\System\CurrencyService;
use App\Support\Vendor\StoreContext;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Panel\Vendor\Item\AddonStoreRequest;
use App\Http\Requests\Panel\Vendor\Item\AddonUpdateRequest;
use App\Services\Item\AddonCategoryService;
use App\Services\Item\AddonService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * The store's add-ons.
 *
 * `AddonService` already carried all of this for the vendor API — `getList`, `find`, `create`,
 * `update`, `delete` — including the product-wise tax rows (`HasProductTaxablesTrait`) and the
 * name translations. The old controller did both inline: a hand-rolled `Taxable::create()` loop
 * and `Helpers::add_or_update_translations()`.
 *
 * Note the service's `ownedQuery()` drops `AddOn`'s `StoreScope` and filters on a passed
 * `store_id`, so every call here passes one — the old controller leaned on that global scope
 * being applied implicitly for a signed-in vendor.
 *
 * `index()` keeps `?Request` because `App\Contracts\ControllerInterface` fixes that signature;
 * see the refactor doc §5 D1.
 */
class AddOnController extends BaseController
{
    public function __construct(
        protected AddonService $addonService,
        protected AddonCategoryService $addonCategoryService,
        protected CurrencyService $currencyService,
    ) {
    }

    public function index(?Request $request): View|Collection|LengthAwarePaginator|RedirectResponse|null
    {
        $addons = $this->addonService->getStoreList(
            filters: ['store_id' => StoreContext::id(), 'search' => $request?->input('search')],
            paginate: ['per_page' => config('default_pagination'), 'page' => $request?->input('page', 1)],
        );

        $form = $this->formData();

        return view('vendor-views.addon.index', [
            'addons' => $addons,
            'display' => $this->addonDisplay($addons),
            // D11: the template used to pluck this itself.
            'addonCategoryNames' => $form['addonCategories']->pluck('name', 'id'),
        ] + $form);
    }

    public function store(AddonStoreRequest $request): RedirectResponse
    {
        if ($denied = $this->itemSectionGuard()) {
            return $denied;
        }

        $this->addonService->create($request->payload());

        Toastr::success(translate('Added successfully'));

        return back();
    }

    public function edit(mixed $id): JsonResponse|RedirectResponse
    {
        if ($denied = $this->itemSectionGuard()) {
            return $denied;
        }

        $addon = $this->addonService->findWithTranslations($id, ['store_id' => StoreContext::id()]);

        if (! $addon) {
            Toastr::error(translate('messages.No data found'));

            return back();
        }

        $form = $this->formData();

        return response()->json([
            'view' => view('vendor-views.addon.edit', [
                'addon' => $addon,
                'taxVatIds' => $form['productWiseTax'] ? $addon->taxVats()->pluck('tax_id')->toArray() : [],
            ] + $form)->render(),
        ]);
    }

    public function update(AddonUpdateRequest $request, mixed $id): RedirectResponse
    {
        if ($denied = $this->itemSectionGuard()) {
            return $denied;
        }

        $addon = $this->addonService->find($id, ['store_id' => StoreContext::id()]);

        if (! $addon) {
            Toastr::error(translate('messages.No data found'));

            return back();
        }

        $this->addonService->update($addon, $request->payload());

        Toastr::success(translate('Updated successfully'));

        return to_route('vendor.addon.add-new');
    }

    public function destroy(mixed $id): RedirectResponse
    {
        if ($denied = $this->itemSectionGuard()) {
            return $denied;
        }

        $addon = $this->addonService->find($id, ['store_id' => StoreContext::id()]);

        $addon && $this->addonService->delete($addon)
            ? Toastr::success(translate('Deleted successfully'))
            : Toastr::error(translate('messages.No data found'));

        return back();
    }

    /**
     * Every write on this screen is gated on the store having the item section enabled — the
     * old controller repeated this block in all four.
     */
    private function itemSectionGuard(): ?RedirectResponse
    {
        if (StoreContext::store()->item_section) {
            return null;
        }

        Toastr::warning(translate('messages.Permission denied'));

        return back();
    }

    /** Finished per-add-on values for the listing — D11 keeps computation out of Blade. */
    private function addonDisplay(iterable $addons): array
    {
        $rows = [];

        foreach ($addons as $addon) {
            $rows[$addon['id']] = [
                'name' => Str::limit($addon['name'], 30, '...'),
                'price_label' => $this->currencyService->format($addon['price']),
            ];
        }

        return $rows;
    }

    /** Shared form data for the list and the edit drawer, finished here (D11). */
    private function formData(): array
    {
        $taxData = app(SystemTaxSetupService::class)->getTaxSystemType();

        return [
            'addonCategories' => $this->addonCategoryService->getActiveForModule(
                StoreContext::store()->module_id
            ),
            'productWiseTax' => $taxData['productWiseTax'],
            'taxVats' => $taxData['taxVats'],
            'language' => getWebConfig('language'),
        ];
    }
}
