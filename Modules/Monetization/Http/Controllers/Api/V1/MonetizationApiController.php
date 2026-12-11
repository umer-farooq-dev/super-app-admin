<?php

namespace Modules\Monetization\Http\Controllers\Api\V1;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Api\BaseApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Classifieds\Entities\ClassifiedListing;
use Modules\Monetization\Entities\BoostOrder;
use Modules\Monetization\Entities\BoostPackage;
use Modules\Monetization\Entities\SellerKyc;
use Modules\Monetization\Entities\SponsoredVideoAd;

class MonetizationApiController extends BaseApiController
{
    public function packages(): JsonResponse
    {
        $packages = BoostPackage::where('status', true)->orderBy('price_xof')->get();

        return $this->responseFormatter(config('response.default_200'), [
            'packages' => $packages,
        ]);
    }

    public function boost(Request $request): JsonResponse
    {
        $request->validate([
            'boost_package_id' => 'required|exists:boost_packages,id',
            'target_type' => 'required|in:classified,reel,store',
            'target_id' => 'required|integer',
        ]);

        $package = BoostPackage::where('status', true)->findOrFail($request->boost_package_id);
        $user = $request->user();

        if ((float) $user->wallet_balance < $package->price_xof) {
            return response()->json([
                'errors' => [['code' => 'insufficient_balance', 'message' => 'Insufficient wallet balance']],
            ], 422);
        }

        $order = DB::transaction(function () use ($user, $package, $request) {
            $user->decrement('wallet_balance', $package->price_xof);
            $expiresAt = now()->addHours($package->duration_hours);

            $boostOrder = BoostOrder::create([
                'user_id' => $user->id,
                'boost_package_id' => $package->id,
                'target_type' => $request->target_type,
                'target_id' => $request->target_id,
                'amount_paid_xof' => $package->price_xof,
                'starts_at' => now(),
                'expires_at' => $expiresAt,
                'status' => 'active',
            ]);

            if ($request->target_type === 'classified' && class_exists(ClassifiedListing::class)) {
                ClassifiedListing::where('id', $request->target_id)->update([
                    'is_boosted' => true,
                    'boost_expires_at' => $expiresAt,
                ]);
            }

            return $boostOrder;
        });

        return $this->responseFormatter(config('response.default_200'), [
            'boost_order' => $order,
        ]);
    }

    public function ads(Request $request): JsonResponse
    {
        $ads = SponsoredVideoAd::where('approval_status', 'approved')
            ->where('status', 'active')
            ->when($request->query('city'), fn ($q, $c) => $q->where('target_city', $c))
            ->when($request->query('language'), fn ($q, $l) => $q->where('target_language', $l))
            ->latest()
            ->get();

        return $this->responseFormatter(config('response.default_200'), ['ads' => $ads]);
    }

    public function storeAd(Request $request): JsonResponse
    {
        $request->validate([
            'title' => 'required|string|max:191',
            'video_url' => 'required|string|max:255',
            'target_city' => 'nullable|string|max:100',
            'target_language' => 'nullable|string|max:20',
            'budget_xof' => 'required|numeric|min:500',
        ]);

        $ad = SponsoredVideoAd::create([
            'advertiser_id' => $request->user()->id,
            'title' => $request->title,
            'video_url' => $request->video_url,
            'target_city' => $request->target_city,
            'target_language' => $request->target_language,
            'budget_xof' => (float) $request->budget_xof,
            'approval_status' => 'pending',
            'status' => 'active',
        ]);

        return $this->responseFormatter(config('response.default_200'), ['ad' => $ad]);
    }

    public function trackAd(Request $request, $id): JsonResponse
    {
        $request->validate(['event' => 'required|in:impression,click']);
        $ad = SponsoredVideoAd::findOrFail($id);
        $ad->increment($request->event === 'click' ? 'clicks_count' : 'impressions_count');

        return $this->responseFormatter(config('response.default_200'), ['tracked' => true]);
    }

    public function submitKyc(Request $request): JsonResponse
    {
        $request->validate([
            'business_name' => 'nullable|string|max:191',
            'document_type' => 'required|in:cnib,passport,rccm',
            'document_number' => 'required|string|max:100',
            'document_file' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
        ]);

        $filename = null;
        if ($request->hasFile('document_file')) {
            $ext = $request->file('document_file')->getClientOriginalExtension() ?: 'jpg';
            $filename = Helpers::upload('kyc/', $ext, $request->file('document_file'));
        }

        $kyc = SellerKyc::updateOrCreate(
            ['user_id' => $request->user()->id],
            [
                'business_name' => $request->business_name,
                'document_type' => $request->document_type,
                'document_number' => $request->document_number,
                'document_file' => $filename,
                'status' => 'pending',
                'reviewed_at' => null,
            ]
        );

        return $this->responseFormatter(config('response.default_200'), ['kyc' => $kyc]);
    }

    public function kycStatus(Request $request): JsonResponse
    {
        $kyc = SellerKyc::where('user_id', $request->user()->id)->first();

        return $this->responseFormatter(config('response.default_200'), [
            'kyc' => $kyc,
            'is_verified' => $kyc?->status === 'approved',
        ]);
    }
}
