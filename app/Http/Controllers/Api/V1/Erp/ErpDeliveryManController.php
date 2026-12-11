<?php

namespace App\Http\Controllers\Api\V1\Erp;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Services\DeliveryMan\DeliveryManService;

class ErpDeliveryManController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $perPage = $request->integer('per_page', 15);

        $deliveryMen = app(DeliveryManService::class)->erpFreelancerPage($perPage);

        return response()->json($deliveryMen);
    }

    public function show(int $id): JsonResponse
    {
        $deliveryMan = app(DeliveryManService::class)->erpFindDeliveryMan($id);

        return response()->json(['data' => $deliveryMan]);
    }

    public function count(): JsonResponse
    {
        $count = app(DeliveryManService::class)->erpFreelancerCount();

        return response()->json([
            'total' => $count,
            'employees' => $count,
        ]);
    }
}
