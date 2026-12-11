<?php

namespace App\Http\Controllers\Vendor\Pos;

use App\Http\Controllers\Controller;
use App\Services\Order\OrderService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Placing the POS order.
 *
 * The last slice out of the 1,278-line Vendor/POSController (Phase 3, doc section 42), which this
 * empties completely. The 359-line body moved to `OrderService::placePosOrder()`; what is left here
 * is the mapping from its result to what the screen shows.
 *
 * No FormRequest: the original validates nothing and answers a missing payment method with a Toastr
 * refusal, not a validation error. Adding rules would turn a refusal into a 422 the POS JS does not
 * read -- the same mistake section 29.2 records making with the variation generators.
 */
class CheckoutController extends Controller
{
    /** Each key is the message the original printed for that refusal, kept verbatim. */
    private const REFUSALS = [
        'no_payment_method' => 'No payment method selected',
        'cart_empty' => 'messages.Cart empty warning',
        'no_customer' => 'messages.No customer selected',
        'no_delivery_address' => 'messages.Select delivery address first',
        'max_orders' => 'messages.You have reached the maximum number of orders',
        'unsubscribed' => 'messages.You are not subscribed or subscription has expired',
    ];

    public function placeOrder(Request $request): RedirectResponse|JsonResponse
    {
        $result = app(OrderService::class)->placePosOrder($request->all());

        // makePosOrderDetails' own refusal: the legacy list dialect, at 403, which is what the POS
        // checkout JS reads for an out-of-stock or unavailable line (section 5 D2).
        if (isset($result['status_code'])) {
            return response()->json([
                'errors' => [
                    ['code' => $result['code'], 'message' => $result['message']]
                ]
            ], $result['status_code']);
        }

        if ($refusal = $result['refusal'] ?? null) {
            Toastr::error(translate(self::REFUSALS[$refusal]));

            return back();
        }

        if ($result['failed'] ?? false) {
            Toastr::warning(translate('messages.Failed to place order'));

            return back();
        }

        Toastr::success(translate('messages.Order placed successfully'));

        return back();
    }
}
