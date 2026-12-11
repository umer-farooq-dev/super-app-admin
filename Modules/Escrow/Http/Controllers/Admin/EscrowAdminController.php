<?php

namespace Modules\Escrow\Http\Controllers\Admin;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Services\System\BusinessSettingService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Escrow\Entities\EscrowTransaction;
use Modules\Escrow\Entities\IntercityHub;

class EscrowAdminController extends Controller
{
    private const BF_GATEWAYS = ['cinetpay', 'ligdicash', 'orange_money', 'moov_money', 'wave'];

    public function index(Request $request)
    {
        $status = $request->query('status');
        $transactions = EscrowTransaction::with(['buyer:id,f_name,l_name,phone', 'seller:id,f_name,l_name,phone'])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->latest()
            ->paginate(20);

        $gateways = DB::table('addon_settings')
            ->where('settings_type', 'payment_config')
            ->whereIn('key_name', self::BF_GATEWAYS)
            ->get()
            ->map(function ($row) {
                $row->config = json_decode($row->live_values ?? '{}', true) ?: [];
                $row->meta = json_decode($row->additional_data ?? '{}', true) ?: [];
                return $row;
            });

        $hubs = IntercityHub::orderBy('city_name')->get();
        $commissionPercent = (float) (Helpers::get_business_settings('superapp_escrow_commission_percent') ?? 5);

        return view('escrow::admin.index', compact('transactions', 'gateways', 'hubs', 'status', 'commissionPercent'));
    }

    public function updateCommission(Request $request)
    {
        $request->validate(['superapp_escrow_commission_percent' => 'required|numeric|min:0|max:50']);
        app(BusinessSettingService::class)->saveValue(
            'superapp_escrow_commission_percent',
            (float) $request->input('superapp_escrow_commission_percent')
        );
        Toastr::success(translate('messages.Escrow commission updated'));

        return back();
    }

    public function updateGateway(Request $request, string $key)
    {
        abort_unless(in_array($key, self::BF_GATEWAYS, true), 404);

        $request->validate([
            'mode' => 'required|in:test,live',
            'api_key' => 'nullable|string|max:255',
            'site_id' => 'nullable|string|max:255',
            'secret_key' => 'nullable|string|max:255',
        ]);

        $isActive = $request->has('is_active') ? 1 : 0;
        $payload = json_encode([
            'gateway' => $key,
            'mode' => $request->mode,
            'status' => $isActive,
            'api_key' => (string) $request->input('api_key', ''),
            'site_id' => (string) $request->input('site_id', ''),
            'secret_key' => (string) $request->input('secret_key', ''),
        ]);

        DB::table('addon_settings')
            ->where('key_name', $key)
            ->where('settings_type', 'payment_config')
            ->update([
                'mode' => $request->mode,
                'is_active' => $isActive,
                'live_values' => $request->mode === 'live' ? $payload : DB::raw('live_values'),
                'test_values' => $request->mode === 'test' ? $payload : DB::raw('test_values'),
                'updated_at' => now(),
            ]);

        Toastr::success(translate('messages.Payment gateway updated'));

        return back();
    }

    public function resolve(Request $request, $id, string $decision)
    {
        abort_unless(in_array($decision, ['released', 'refunded'], true), 404);

        $escrow = EscrowTransaction::findOrFail($id);
        if (! in_array($escrow->status, ['held', 'disputed'], true)) {
            Toastr::warning(translate('messages.Transaction already finalized'));
            return back();
        }

        DB::transaction(function () use ($escrow, $decision, $request) {
            $escrow->update([
                'status' => $decision,
                'released_at' => now(),
                'admin_resolution_note' => $request->input('admin_resolution_note', 'Resolved by SuperApp Admin'),
            ]);

            if ($decision === 'released') {
                $escrow->seller()->increment('wallet_balance', $escrow->net_seller_amount);
            } else {
                $escrow->buyer()->increment('wallet_balance', $escrow->amount);
            }
        });

        Toastr::success(translate('messages.Escrow transaction resolved'));

        return back();
    }

    public function storeHub(Request $request)
    {
        $request->validate([
            'city_name' => 'required|string|max:100',
            'hub_name' => 'required|string|max:150',
            'carrier_name' => 'required|string|max:100',
            'base_fee_xof' => 'required|numeric|min:0',
            'contact_phone' => 'nullable|string|max:30',
        ]);

        IntercityHub::create($request->only([
            'city_name',
            'hub_name',
            'carrier_name',
            'address_text',
            'contact_phone',
            'base_fee_xof',
        ]) + ['status' => true]);

        Toastr::success(translate('messages.Intercity hub added'));

        return back();
    }
}
