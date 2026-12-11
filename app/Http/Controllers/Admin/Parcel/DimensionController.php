<?php

namespace App\Http\Controllers\Admin\Parcel;

use App\Services\System\MeasurementUnitService;
use App\Contracts\Repositories\TranslationRepositoryInterface;
use App\Enums\ExportFileNames\Admin\Dimension as DimensionExportFile;
use App\Exports\DimensionExport;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Admin\DimensionAddRequest;
use App\Http\Requests\Admin\DimensionUpdateRequest;
use App\Models\Dimension as DimensionModel;
use App\Services\Parcel\DimensionService;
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

class DimensionController extends BaseController
{
    public function __construct(
        protected DimensionService $dimensionService,
        protected TranslationRepositoryInterface $translationRepo,
    ) {
    }

    public function index(?Request $request): View|Collection|LengthAwarePaginator|null
    {
        $dimensions = $this->dimensionService->getList(
            filters: ['search' => $request?->input('search')],
            withCount: ['deliveryRules'],
            paginate: ['per_page' => config('default_pagination'), 'page' => $request?->input('page', 1)],
        );

        return view('admin-views.dimension.list', [
            'dimensions' => $dimensions,
            'dimensionUnitLabel' => app(MeasurementUnitService::class)->dimensionUnitLabel(),
        ]);
    }

    public function create(): JsonResponse
    {
        return response()->json([
            'view' => view('admin-views.dimension.partials._create', $this->drawerData())->render(),
        ]);
    }

    public function getUpdateView(string|int $id): JsonResponse
    {
        $dimension = $this->dimensionService->find($id, with: ['translations']);

        if (! $dimension) {
            return response()->json(['view' => null], 404);
        }

        return response()->json([
            'view' => view('admin-views.dimension.partials._edit', $this->drawerData($dimension))->render(),
        ]);
    }

    public function add(DimensionAddRequest $request): RedirectResponse
    {
        $dimension = $this->dimensionService->create($request->payload());

        $this->translationRepo->addByModel(request: $request, model: $dimension, modelPath: DimensionModel::class, attribute: 'name');

        Toastr::success(translate('Added successfully'));

        return back();
    }

    public function update(DimensionUpdateRequest $request, $id): RedirectResponse
    {
        $dimension = $this->dimensionService->update($id, $request->payload());

        if (! $dimension) {
            Toastr::error(translate('No data found'));

            return back();
        }

        $this->translationRepo->updateByModel(request: $request, model: $dimension, modelPath: DimensionModel::class, attribute: 'name');

        Toastr::success(translate('Updated successfully'));

        return back();
    }

    public function updateStatus(Request $request): RedirectResponse
    {
        if (! $this->dimensionService->updateStatus($request['id'], $request['status'])) {
            Toastr::error(translate('No data found'));

            return back();
        }

        Toastr::success(translate('Updated successfully'));

        return back();
    }

    public function delete(Request $request): RedirectResponse
    {
        $rules = $this->dimensionService->rulesPricingDimension($request['id']);

        if ($rules !== []) {
            Toastr::error(translate('This dimension is used in these delivery rules: :rules. Remove it from them before deleting it.', ['rules' => implode(', ', $rules)]));

            return back();
        }

        if (! $this->dimensionService->delete($request['id'])) {
            Toastr::error(translate('No data found'));

            return back();
        }

        Toastr::success(translate('Deleted successfully'));

        return back();
    }

    public function exportList(Request $request, string $type): BinaryFileResponse
    {
        $rows = $this->dimensionService->getListData(filters: ['search' => $request->input('search')])
            ->values()
            ->map(fn ($row, $index) => [
                'SL' => $index + 1,
                'Dimension Name' => $row->name,
                'Max Length (in)' => $row->max_length,
                'Max Width (in)' => $row->max_width,
                'Max Height (in)' => $row->max_height,
                'Status' => $row->status ? 'Active' : 'Inactive',
            ]);

        $data = [
            'data' => $rows,
            'search' => $request->input('search'),
        ];

        return Excel::download(
            new DimensionExport($data),
            $type === 'csv' ? DimensionExportFile::EXPORT_CSV : DimensionExportFile::EXPORT_XLSX,
        );
    }

    private function drawerData(?DimensionModel $dimension = null): array
    {
        $locales = getWebConfig('language') ?: [];

        return [
            'dimension' => $dimension,
            'dimensionUnitLabel' => app(MeasurementUnitService::class)->dimensionUnitLabel(),
            'languages' => app(LanguageService::class)->tabOptions($locales),
            'translated' => collect($dimension?->translations ?? [])
                ->groupBy('locale')
                ->map(fn ($rows) => $rows->pluck('value', 'key')->all())
                ->all(),
        ];
    }
}
