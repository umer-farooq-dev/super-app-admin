<?php

namespace Modules\Escrow\Http\Controllers\Api\V1;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Api\BaseApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Escrow\Entities\EscrowTransaction;
use Modules\Escrow\Entities\IntercityHub;

class EscrowApiController extends BaseApiController
{
    private const BF_GATEWAYS = ['cinetpay', 'ligdicash', 'orange_money', 'moov_money', 'wave'];

    public function gateways(): JsonResponse
    {
        $rows = DB::table('addon_settings')
            ->where('settings_type', 'payment_config')
            ->whereIn('key_name', self::BF_GATEWAYS)
            ->where('is_active', 1)
            ->get()
            ->map(function ($row) {
                $meta = json_decode($row->additional_data ?? '{}', true) ?: [];
                return [
                    'key' => $row->key_name,
                    'title' => $meta['gateway_title'] ?? ucfirst(str_replace('_', ' ', $row->key_name)),
                    'mode' => $row->mode,
                ];
            })
            ->values();

        return $this->responseFormatter(config('response.default_200'), [
            'gateways' => $rows,
        ]);
    }

    public function intercityHubs(): JsonResponse
    {
        if (! (int) (Helpers::get_business_settings('superapp_intercity_hub_enabled') ?? 1)) {
            return $this->responseFormatter(config('response.default_200'), ['hubs' => []]);
        }

        $hubs = IntercityHub::where('status', true)->orderBy('city_name')->get();

        return $this->responseFormatter(config('response.default_200'), [
            'hubs' => $hubs,
        ]);
    }

    public function hold(Request $request): JsonResponse
    {
        if (! (int) (Helpers::get_business_settings('superapp_escrow_enabled') ?? 1)) {
            return response()->json([
                'errors' => [['code' => 'feature_disabled', 'message' => 'Escrow is disabled by Admin']],
            ], 403);
        }

        $request->validate([
            'seller_id' => 'required|exists:users,id',
            'gateway' => 'required|string|max:40',
            'amount' => 'required|numeric|min:1',
            'order_id' => 'nullable|integer',
            'classified_listing_id' => 'nullable|integer',
            'gateway_ref' => 'nullable|string|max:120',
        ]);

        $commissionPct = (float) (Helpers::get_business_settings('superapp_escrow_commission_percent') ?? 5);
        $holdHours = (int) (Helpers::get_business_settings('superapp_escrow_hold_hours') ?? 48);

        $amount = (float) $request->amount;
        $commission = round($amount * ($commissionPct / 100), 2);
        $netSeller = round($amount - $commission, 2);
        $otp = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);

        $escrow = EscrowTransaction::create([
            'order_id' => $request->order_id,
            'classified_listing_id' => $request->classified_listing_id,
            'buyer_id' => $request->user()->id,
            'seller_id' => $request->seller_id,
            'gateway' => $request->gateway,
            'gateway_ref' => $request->gateway_ref,
            'amount' => $amount,
            'commission_amount' => $commission,
            'net_seller_amount' => $netSeller,
            'delivery_otp' => $otp,
            'status' => 'held',
            'hold_expires_at' => now()->addHours($holdHours),
        ]);

        return $this->responseFormatter(config('response.default_200'), [
            'escrow' => $escrow,
        ]);
    }

    public function verifyOtp(Request $request, $id): JsonResponse
    {
        $request->validate(['delivery_otp' => 'required|string|size:4']);

        $escrow = EscrowTransaction::findOrFail($id);
        if ($escrow->status !== 'held') {
            return response()->json([
                'errors' => [['code' => 'invalid_state', 'message' => 'Escrow is not in held state']],
            ], 422);
        }

        if ($escrow->delivery_otp !== $request->delivery_otp) {
            return response()->json([
                'errors' => [['code' => 'invalid_otp', 'message' => 'Invalid 4-digit delivery OTP']],
            ], 422);
        }

        DB::transaction(function () use ($escrow) {
            $escrow->update([
                'status' => 'released',
                'released_at' => now(),
            ]);
            $escrow->seller()->increment('wallet_balance', $escrow->net_seller_amount);
        });

        return $this->responseFormatter(config('response.default_200'), [
            'escrow' => $escrow->fresh(),
        ]);
    }

    public function dispute(Request $request, $id): JsonResponse
    {
        $request->validate(['dispute_reason' => 'required|string|max:500']);

        $escrow = EscrowTransaction::where('buyer_id', $request->user()->id)->findOrFail($id);
        if ($escrow->status !== 'held') {
            return response()->json([
                'errors' => [['code' => 'invalid_state', 'message' => 'Only held escrow transactions can be disputed']],
            ], 422);
        }

        $escrow->update([
            'status' => 'disputed',
            'dispute_reason' => $request->dispute_reason,
        ]);

        return $this->responseFormatter(config('response.default_200'), [
            'escrow' => $escrow,
        ]);
    }
}
