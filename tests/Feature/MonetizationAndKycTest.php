<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Modules\Classifieds\Entities\ClassifiedCategory;
use Modules\Classifieds\Entities\ClassifiedListing;
use Modules\Monetization\Entities\BoostPackage;
use Modules\Monetization\Entities\SellerKyc;
use Modules\Monetization\Entities\SponsoredVideoAd;
use Tests\TestCase;

class MonetizationAndKycTest extends TestCase
{
    use DatabaseTransactions;

    public function test_boost_purchase_sponsored_video_ads_and_seller_kyc_apis(): void
    {
        $user = User::create([
            'f_name' => 'Oumar',
            'l_name' => 'Sankara',
            'phone' => '+22675' . random_int(100000, 999999),
            'email' => 'oumar.' . uniqid() . '@example.com',
            'password' => Hash::make('Secret123!'),
            'wallet_balance' => 5000,
        ]);

        $cat = ClassifiedCategory::create([
            'name' => 'Electronics',
            'slug' => 'electronics-' . uniqid(),
            'vertical_type' => 'classifieds',
            'status' => true,
        ]);

        $listing = ClassifiedListing::create([
            'user_id' => $user->id,
            'classified_category_id' => $cat->id,
            'title' => 'iPhone 13 Ouaga',
            'price' => 250000,
            'approval_status' => 'approved',
            'status' => 'active',
        ]);

        $package = BoostPackage::create([
            'name' => '24h Top Lift',
            'duration_hours' => 24,
            'price_xof' => 1500,
            'priority_weight' => 5,
            'status' => true,
        ]);

        $pkgResponse = $this->getJson('/api/v1/monetization/boost-packages');
        $pkgResponse->assertStatus(200)
            ->assertJsonFragment(['name' => '24h Top Lift']);

        $boostResponse = $this->actingAs($user, 'api')->postJson('/api/v1/monetization/boost', [
            'boost_package_id' => $package->id,
            'target_type' => 'classified',
            'target_id' => $listing->id,
        ]);
        $boostResponse->assertStatus(200)
            ->assertJsonPath('content.boost_order.status', 'active');

        $this->assertEquals(3500.0, (float) $user->fresh()->wallet_balance);
        $this->assertTrue((bool) $listing->fresh()->is_boosted);

        $adResponse = $this->actingAs($user, 'api')->postJson('/api/v1/monetization/ads', [
            'title' => 'Ouaga Motors Promo',
            'video_url' => 'https://cdn.example.com/ad.mp4',
            'target_city' => 'Ouagadougou',
            'target_language' => 'moore',
            'budget_xof' => 10000,
        ]);
        $adResponse->assertStatus(200)
            ->assertJsonPath('content.ad.approval_status', 'pending');

        $adId = $adResponse->json('content.ad.id');
        SponsoredVideoAd::where('id', $adId)->update(['approval_status' => 'approved']);

        $adsList = $this->getJson('/api/v1/monetization/ads?city=Ouagadougou');
        $adsList->assertStatus(200)
            ->assertJsonFragment(['title' => 'Ouaga Motors Promo']);

        $this->postJson("/api/v1/monetization/ads/{$adId}/track", ['event' => 'click'])
            ->assertStatus(200);
        $this->assertSame(1, SponsoredVideoAd::find($adId)->clicks_count);

        $kycSubmit = $this->actingAs($user, 'api')->postJson('/api/v1/monetization/kyc', [
            'business_name' => 'Sankara Auto',
            'document_type' => 'cnib',
            'document_number' => 'B12345678',
        ]);
        $kycSubmit->assertStatus(200)
            ->assertJsonPath('content.kyc.status', 'pending');

        SellerKyc::where('user_id', $user->id)->update(['status' => 'approved']);

        $this->actingAs($user, 'api')->getJson('/api/v1/monetization/kyc/status')
            ->assertStatus(200)
            ->assertJsonPath('content.is_verified', true);
    }
}
