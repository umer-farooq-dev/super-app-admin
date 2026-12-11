<?php

namespace App\Http\Controllers\Api\V1\Vendor\Wallet;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Requests\Vendor\Wallet\CollectCashPaymentRequest;
use App\Http\Resources\Common\Payment\WalletPaymentResource;
use App\Services\Order\OrderTransactionService;
use App\Services\Payment\AccountTransactionService;
use App\Services\Vendor\VendorService;
use App\Traits\Api\ApiRequestContextTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WalletController extends BaseApiController
{
    use ApiRequestContextTrait;

    public function __construct(
        private readonly VendorService $vendorService,
        private readonly AccountTransactionService $accountTransactionService,
        private readonly OrderTransactionService $orderTransactionService
    ) {}

    public function collectCashPayment(CollectCashPaymentRequest $request): JsonResponse
    {
        return $this->responseFormatter(config('response.default_200'), [
            'redirect_link' => $this->vendorService->collectCashPaymentLink(
                $request->input('vendor'),
                $this->vendorStore($request),
                $request->payload()
            ),
        ]);
    }

    public function adjust(Request $request): JsonResponse
    {
        return $this->serviceResponse($this->vendorService->adjustWallet($this->vendorId($request)));
    }

    /**
     * The `storeId` store's share of the vendor wallet: its earnings and the admin's commission
     * (multi-store plan, decision #18). The wallet itself — balance, cash in hand, withdrawals —
     * stays on the profile, one for all the vendor's stores.
     */
    public function storeWallet(Request $request): JsonResponse
    {
        $store = $this->vendorStore($request);

        return $this->responseFormatter(config('response.default_200'), [
            'store_id' => $store->id,
        ] + $this->orderTransactionService->storeWalletSummary($store->id));
    }

    public function payments(Request $request): JsonResponse
    {
        return $this->pagedResponse(
            $this->accountTransactionService->getVendorCollectedList([
                'vendor_id' => $this->vendorId($request),
                'search' => $request->input('search'),
            ], $this->pageParams($request)),
            WalletPaymentResource::class
        );
    }
}
