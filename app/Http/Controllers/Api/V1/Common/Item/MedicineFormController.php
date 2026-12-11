<?php

namespace App\Http\Controllers\Api\V1\Common\Item;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Requests\Common\Item\MedicineFormListRequest;
use App\Http\Resources\Common\Item\MedicineFormResource;
use App\Services\Item\MedicineFormService;
use Illuminate\Http\JsonResponse;

class MedicineFormController extends BaseApiController
{
    public function __construct(
        private readonly MedicineFormService $medicineFormService
    ) {
    }

    public function index(MedicineFormListRequest $request): JsonResponse
    {
        $medicineForms = $this->medicineFormService->getActiveList(
            filters: $request->filters(),
            paginate: ['per_page' => $request->perPage(), 'page' => $request->page()],
        );

        return $this->responseFormatter(config('response.default_200'), [
            'data' => MedicineFormResource::collection($medicineForms),
            'pagination' => $this->paginateFormatter($medicineForms),
        ]);
    }
}
