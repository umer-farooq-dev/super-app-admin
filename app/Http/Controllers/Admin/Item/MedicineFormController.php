<?php

namespace App\Http\Controllers\Admin\Item;

use App\Exports\ListExport;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Admin\MedicineFormAddRequest;
use App\Http\Requests\Admin\MedicineFormUpdateRequest;
use App\Services\Item\MedicineFormService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use App\Services\System\LanguageService;

class MedicineFormController extends BaseController
{
    public function __construct(
        protected MedicineFormService $medicineFormService,
    ) {
    }

    public function index(?Request $request): View|Collection|LengthAwarePaginator|null
    {
        $medicineForms = $this->medicineFormService->getList(
            filters: ['search' => $request?->input('search')],
            paginate: ['per_page' => config('default_pagination'), 'page' => $request?->input('page', 1)],
        );

        $ids = $medicineForms->pluck('id')->all();

        return view('admin-views.medicine-form.index', array_merge($this->formData(), [
            'medicineForms' => $medicineForms->withQueryString(),
            'usageStats' => $this->medicineFormService->getUsageStats($ids),
            'translatedLocales' => $this->medicineFormService->getTranslatedLocales($ids),
        ]));
    }

    public function add(MedicineFormAddRequest $request): RedirectResponse
    {
        $this->medicineFormService->create($request->payload());

        Toastr::success(translate('messages.Medicine form added successfully'));

        return back();
    }

    public function getUpdateView(string|int $id): JsonResponse
    {
        $medicineForm = $this->medicineFormService->find($id);

        if (! $medicineForm) {
            return response()->json(['view' => null], 404);
        }

        return response()->json([
            'view' => view('admin-views.medicine-form.partials._edit', array_merge($this->formData(), [
                'medicineForm' => $medicineForm,
                'translated' => $this->medicineFormService->getTranslationMap($medicineForm),
            ]))->render(),
        ]);
    }

    public function update(MedicineFormUpdateRequest $request, string|int $id): RedirectResponse
    {
        if (! $this->medicineFormService->update($id, $request->payload())) {
            Toastr::error(translate('messages.No data found'));

            return back();
        }

        Toastr::success(translate('messages.Medicine form updated successfully'));

        return back();
    }

    public function updateStatus(Request $request): RedirectResponse
    {
        if (! $this->medicineFormService->updateStatus($request['id'], $request['status'])) {
            Toastr::error(translate('messages.No data found'));

            return back();
        }

        Toastr::success(translate('messages.Medicine form status updated'));

        return back();
    }

    public function delete(Request $request): RedirectResponse
    {
        if (! $this->medicineFormService->delete($request['id'])) {
            Toastr::error(translate('messages.No data found'));

            return back();
        }

        Toastr::success(translate('messages.Medicine form deleted successfully'));

        return back();
    }

    public function exportList(Request $request, string $type): BinaryFileResponse
    {
        $data = [
            'title' => translate('Medicine Form List'),
            'data' => $this->medicineFormService->getExportRows(filters: ['search' => $request->input('search')]),
            'search' => $request->input('search'),
        ];

        return Excel::download(
            new ListExport($data),
            $type === 'csv' ? 'MedicineForms.csv' : 'MedicineForms.xlsx',
        );
    }

    private function formData(): array
    {
        $locales = getWebConfig('language') ?: [];

        return [
            'languages' => app(LanguageService::class)->tabOptions($locales),
            'suggestions' => MedicineFormService::SUGGESTIONS,
        ];
    }
}
