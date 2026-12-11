<?php

namespace App\Http\Controllers\Api\V1\Erp;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Services\Order\RefundService;

class ErpRefundController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $perPage = $request->integer('per_page', 15);

        $refunds = app(RefundService::class)->erpRefundPage($perPage);

        return response()->json($refunds);
    }

    public function show(int $id): JsonResponse
    {
        $refund = app(RefundService::class)->erpFindRefund($id);

        return response()->json(['data' => $refund]);
    }

    public function count(): JsonResponse
    {
        return response()->json([
            'total' => app(RefundService::class)->erpRefundCount(),
        ]);
    }
}
