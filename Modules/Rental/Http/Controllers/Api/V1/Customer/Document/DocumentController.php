<?php

namespace Modules\Rental\Http\Controllers\Api\V1\Customer\Document;

use App\Http\Controllers\Api\BaseApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Rental\Http\Requests\Customer\Document\DocumentStoreRequest;
use Modules\Rental\Http\Resources\Customer\Document\CustomerDocumentResource;
use Modules\Rental\Services\Trip\RentalCustomerDocumentService;

/**
 * The signed-in customer's documents for self-driven trips: what is on file, what the platform
 * requires, and what is still missing. Upload replaces the document of that type.
 */
class DocumentController extends BaseApiController
{
    public function __construct(
        private readonly RentalCustomerDocumentService $documentService
    ) {}

    public function index(Request $request): JsonResponse
    {
        return $this->responseFormatter(config('response.default_200'), $this->payload($request->user()->id));
    }

    public function store(DocumentStoreRequest $request): JsonResponse
    {
        $this->documentService->save($request->user()->id, $request->payload(), $request->keptFiles(), $request->uploads());

        return $this->responseFormatter(config('response.default_200'), $this->payload($request->user()->id));
    }

    private function payload(int $userId): array
    {
        $readiness = $this->documentService->readiness($userId);

        return [
            'documents' => CustomerDocumentResource::collection($this->documentService->forUser($userId)->values()),
            'requirements' => $readiness['requirements'],
            'missing' => $readiness['missing'],
            // Subset of `missing` that is on file but past its expiry date, rather than never uploaded.
            'expired' => $readiness['expired'],
            'ready' => $readiness['ready'],
        ];
    }
}
