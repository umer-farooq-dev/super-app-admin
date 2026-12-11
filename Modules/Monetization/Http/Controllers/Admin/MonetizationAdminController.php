<?php

namespace Modules\Monetization\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\Request;
use Modules\Escrow\Entities\EscrowTransaction;
use Modules\Monetization\Entities\BoostOrder;
use Modules\Monetization\Entities\BoostPackage;
use Modules\Monetization\Entities\SellerKyc;
use Modules\Monetization\Entities\SponsoredVideoAd;

class MonetizationAdminController extends Controller
{
    public function index()
    {
        $packages = BoostPackage::orderBy('price_xof')->get();
        $ads = SponsoredVideoAd::latest()->paginate(15, ['*'], 'ads_page');
        $kycs = SellerKyc::with('user:id,f_name,l_name,phone')->latest()->paginate(15, ['*'], 'kyc_page');

        $ledger = [
            'escrow_commissions' => (float) EscrowTransaction::where('status', 'released')->sum('commission_amount'),
            'boost_revenue' => (float) BoostOrder::sum('amount_paid_xof'),
            'ad_budgets' => (float) SponsoredVideoAd::where('approval_status', 'approved')->sum('budget_xof'),
        ];

        return view('monetization::admin.index', compact('packages', 'ads', 'kycs', 'ledger'));
    }

    public function storePackage(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:120',
            'duration_hours' => 'required|integer|min:1|max:720',
            'price_xof' => 'required|numeric|min:0',
            'priority_weight' => 'nullable|integer|min:1|max:100',
        ]);

        BoostPackage::create([
            'name' => $request->name,
            'duration_hours' => (int) $request->duration_hours,
            'price_xof' => (float) $request->price_xof,
            'priority_weight' => (int) ($request->priority_weight ?? 1),
            'status' => true,
        ]);

        Toastr::success(translate('messages.Boost package created'));

        return back();
    }

    public function updateAdApproval($id, string $decision)
    {
        abort_unless(in_array($decision, ['approved', 'rejected', 'pending'], true), 404);
        SponsoredVideoAd::findOrFail($id)->update(['approval_status' => $decision]);
        Toastr::success(translate('messages.Ad status updated'));

        return back();
    }

    public function updateKyc(Request $request, $id, string $decision)
    {
        abort_unless(in_array($decision, ['approved', 'rejected'], true), 404);

        $kyc = SellerKyc::findOrFail($id);
        $kyc->update([
            'status' => $decision,
            'admin_note' => $request->input('admin_note'),
            'reviewed_at' => now(),
        ]);

        Toastr::success(translate('messages.KYC status updated'));

        return back();
    }
}
