<?php

namespace App\Http\Controllers\Vendor\Item;

use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Vendor\Item\BulkExportRequest;
use App\Http\Requests\Panel\Vendor\Item\BulkImportRequest;
use App\Services\Item\AttributeService;
use App\Services\Item\ItemBulkService;
use App\Services\Item\PharmacyStoreItemService;
use App\Support\ExportCellLimit;
use App\Support\Vendor\StoreContext;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Rap2hpoutre\FastExcel\FastExcel;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BulkController extends Controller
{
    public function __construct(
        protected ItemBulkService $itemBulkService,
        protected AttributeService $attributeService,
    ) {
    }

    public function importIndex(): View|RedirectResponse
    {
        $store = StoreContext::requireStore();

        abort_if($store->module_type === 'pharmacy', 404);

        return view('vendor-views.product.bulk-import', [
            'module_type' => $store->module->module_type,
            'attributes' => $this->attributeService->getOrderedByName(),
            'summary' => $this->itemBulkService->summaryFor($store->id),
        ]);
    }

    public function importData(BulkImportRequest $request): RedirectResponse
    {
        $store = StoreContext::requireStore();

        abort_if($store->module_type === 'pharmacy', 404);

        if (! $store->item_section) {
            Toastr::warning(translate('messages.Permission denied'));

            return back();
        }

        $rows = $this->itemBulkService->parse($request->file('products_file'));

        if ($rows === null) {
            Toastr::error(translate('messages.You have uploaded a wrong format file'));

            return back();
        }

        $result = $request->input('button') === 'import'
            ? $this->itemBulkService->importNew($rows, $store)
            : $this->itemBulkService->updateExisting($rows, $store);

        if (isset($result['error'])) {
            Toastr::error($result['error']);

            return back();
        }

        Toastr::success($result['count'].' '.$result['message']);

        return back();
    }

    public function exportIndex(): View|RedirectResponse
    {
        $store = StoreContext::requireStore();

        return view('vendor-views.product.bulk-export', [
            'summary' => $store->module_type === 'pharmacy'
                ? app(PharmacyStoreItemService::class)->bulkSummary($store->id)
                : $this->itemBulkService->summaryFor($store->id),
        ]);
    }

    public function exportData(BulkExportRequest $request): StreamedResponse|RedirectResponse
    {
        $store = StoreContext::requireStore();

        if (! $store->item_section) {
            Toastr::warning(translate('messages.Permission denied'));

            return back();
        }

        if ($store->module_type === 'pharmacy') {
            return (new FastExcel(app(PharmacyStoreItemService::class)->bulkExportRows($store->id, $request->validated())))->download('Medicines.xlsx');
        }

        $rows = $this->itemBulkService->exportRows($request->validated(), $store);

        if ($overflow = ExportCellLimit::firstOverflow($rows)) {
            Toastr::error(ExportCellLimit::message($overflow));

            return back();
        }

        return (new FastExcel($rows))->download('Items.xlsx');
    }

}
