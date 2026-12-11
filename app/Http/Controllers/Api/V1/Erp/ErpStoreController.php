<?php

namespace App\Http\Controllers\Api\V1\Erp;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Services\Store\StoreService;

class ErpStoreController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $perPage = $request->integer('per_page', 15);

        $stores = app(StoreService::class)->erpStorePage($perPage);

        return response()->json($stores);
    }

    public function show(int $id): JsonResponse
    {
        $store = app(StoreService::class)->erpFindStore($id);

        return response()->json(['data' => $store]);
    }

    public function count(): JsonResponse
    {
        $row = app(StoreService::class)->erpStoreCounts();

        return response()->json([
            'total' => (int) ($row->total ?? 0),
            'approved' => (int) ($row->approved ?? 0),
            'pending' => (int) ($row->pending ?? 0),
        ]);
    }
}
