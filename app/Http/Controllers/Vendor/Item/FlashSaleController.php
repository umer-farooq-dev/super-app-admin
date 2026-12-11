<?php

namespace App\Http\Controllers\Vendor\Item;

use App\Http\Controllers\BaseController;
use App\Services\Marketing\FlashSaleItemService;
use App\Support\Vendor\StoreContext;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The store's items that are enrolled in a flash sale.
 *
 * Split out of Vendor/ItemController (Phase 3, doc section 26.2). It was already its own permission
 * unit in the routes -- a separate group behind `module:flash_sale` -- so the split follows a line
 * the routing had already drawn.
 */
class FlashSaleController extends BaseController
{
    public function __construct(protected FlashSaleItemService $flashSaleItemService)
    {
    }

    public function index(?Request $request): View
    {
        return view('vendor-views.product.flash_sale.list', [
            'items' => $this->flashSaleItemService->getStoreList(
                StoreContext::id(),
                $request?->input('search'),
                ['per_page' => (int) config('default_pagination'), 'page' => (int) ($request?->query('page') ?: 1)],
            ),
        ]);
    }
}
