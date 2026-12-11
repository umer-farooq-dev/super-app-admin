<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\System\BusinessSettingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Escrow\Entities\IntercityHub;
use Tests\TestCase;

class EscrowModuleTest extends TestCase
{
    use DatabaseTransactions;

    public function test_escrow_hold_otp_release_dispute_and_intercity_hubs(): void
    {
        $buyer = User::create([
            'f_name' => 'Salif',
            'l_name' => 'Diallo',
            'phone' => '+22673' . random_int(100000, 999999),
            'email' => 'salif.' . uniqid() . '@example.com',
            'password' => Hash::make('Secret123!'),
        ]);

        $seller = User::create([
            'f_name' => 'Fatou',
            'l_name' => 'Sawadogo',
            'phone' => '+22674' . random_int(100000, 999999),
            'email' => 'fatou.' . uniqid() . '@example.com',
            'password' => Hash::make('Secret123!'),
            'wallet_balance' => 0,
        ]);

        $settings = app(BusinessSettingService::class);
        $settings->saveValue('superapp_escrow_enabled', 1);
        $settings->saveValue('superapp_escrow_commission_percent', 10);
        $settings->saveValue('superapp_intercity_hub_enabled', 1);

        $holdResponse = $this->actingAs($buyer, 'api')->postJson('/api/v1/escrow/hold', [
            'seller_id' => $seller->id,
            'gateway' => 'orange_money',
            'amount' => 10000,
        ]);

        $holdResponse->assertStatus(200)
            ->assertJsonPath('content.escrow.status', 'held');
        $this->assertEquals(1000.0, (float) $holdResponse->json('content.escrow.commission_amount'));
        $this->assertEquals(9000.0, (float) $holdResponse->json('content.escrow.net_seller_amount'));

        $escrowId = $holdResponse->json('content.escrow.id');
        $otp = $holdResponse->json('content.escrow.delivery_otp');

        $badOtp = $this->actingAs($buyer, 'api')->postJson("/api/v1/escrow/{$escrowId}/verify-otp", [
            'delivery_otp' => '0000' === $otp ? '9999' : '0000',
        ]);
        $badOtp->assertStatus(422);

        $releaseResponse = $this->actingAs($buyer, 'api')->postJson("/api/v1/escrow/{$escrowId}/verify-otp", [
            'delivery_otp' => $otp,
        ]);
        $releaseResponse->assertStatus(200)
            ->assertJsonPath('content.escrow.status', 'released');

        $this->assertEquals(9000.0, (float) $seller->fresh()->wallet_balance);

        $hold2 = $this->actingAs($buyer, 'api')->postJson('/api/v1/escrow/hold', [
            'seller_id' => $seller->id,
            'gateway' => 'cinetpay',
            'amount' => 5000,
        ]);
        $escrow2Id = $hold2->json('content.escrow.id');

        $disputeResponse = $this->actingAs($buyer, 'api')->postJson("/api/v1/escrow/{$escrow2Id}/dispute", [
            'dispute_reason' => 'Item damaged on arrival',
        ]);
        $disputeResponse->assertStatus(200)
            ->assertJsonPath('content.escrow.status', 'disputed');

        IntercityHub::create([
            'city_name' => 'Ouagadougou',
            'hub_name' => 'Gare STMB Gounghin',
            'carrier_name' => 'STMB',
            'base_fee_xof' => 1500,
            'status' => true,
        ]);

        $hubsResponse = $this->getJson('/api/v1/escrow/intercity-hubs');
        $hubsResponse->assertStatus(200)
            ->assertJsonPath('content.hubs.0.carrier_name', 'STMB');

        DB::table('addon_settings')->where('key_name', 'orange_money')->update(['is_active' => 1]);
        $gwResponse = $this->getJson('/api/v1/escrow/gateways');
        $gwResponse->assertStatus(200)
            ->assertJsonFragment(['key' => 'orange_money']);
    }
}
