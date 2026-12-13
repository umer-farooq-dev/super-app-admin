<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\System\BusinessSettingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Modules\ReelsModule\Entities\LiveStream;
use Tests\TestCase;

class LiveSellingModuleTest extends TestCase
{
    use DatabaseTransactions;

    public function test_live_selling_start_pin_item_and_admin_kill_switch_flow(): void
    {
        $user = User::create([
            'f_name' => 'Awa',
            'l_name' => 'Traore',
            'phone' => '+22671' . random_int(100000, 999999),
            'email' => 'awa.' . uniqid() . '@example.com',
            'password' => Hash::make('Secret123!'),
        ]);

        app(BusinessSettingService::class)->saveValue('superapp_live_selling', 1);
        app(BusinessSettingService::class)->saveValue('superapp_live_provider', 'livekit_self_hosted');
        app(BusinessSettingService::class)->saveValue('superapp_live_ws_url', 'wss://live.superapp.bf');
        app(BusinessSettingService::class)->saveValue('superapp_live_hls_base_url', 'https://live.superapp.bf/hls');
        app(BusinessSettingService::class)->saveValue('superapp_live_api_secret', 'super-secret-value');
        app(BusinessSettingService::class)->saveValue('superapp_live_max_pinned_items', 8);

        $configRes = $this->getJson('/api/v1/live-streams/config');
        $configRes->assertStatus(200)
            ->assertJsonPath('content.provider', 'livekit_self_hosted')
            ->assertJsonPath('content.ws_url', 'wss://live.superapp.bf')
            ->assertJsonPath('content.max_pinned_items', 8)
            ->assertDontSee('super-secret-value');

        $startResponse = $this->actingAs($user, 'api')->postJson('/api/v1/live-streams/start', [
            'title' => 'Ouaga Fashion Live Sale',
            'host_type' => 'user',
        ]);

        $startResponse->assertStatus(200)
            ->assertJsonPath('content.stream.status', 'live')
            ->assertJsonPath('content.connection.provider', 'livekit_self_hosted');

        $this->assertStringStartsWith(
            'https://live.superapp.bf/hls/',
            (string) $startResponse->json('content.stream.hls_url')
        );

        $streamId = $startResponse->json('content.stream.id');

        $pinResponse = $this->actingAs($user, 'api')->postJson("/api/v1/live-streams/{$streamId}/pin-item", [
            'item_type' => 'classified',
            'item_id' => 101,
            'pinned_price' => 15000,
        ]);

        $pinResponse->assertStatus(200)
            ->assertJsonPath('content.pinned_item.item_id', 101);

        $listResponse = $this->getJson('/api/v1/live-streams');
        $listResponse->assertStatus(200)
            ->assertJsonPath('content.streams.0.id', $streamId)
            ->assertJsonPath('content.streams.0.pinned_items.0.item_id', 101);

        LiveStream::where('id', $streamId)->update(['status' => 'killed_by_admin', 'ended_at' => now()]);

        $afterKillResponse = $this->getJson('/api/v1/live-streams');
        $afterKillResponse->assertStatus(200)
            ->assertJsonCount(0, 'content.streams');

        app(BusinessSettingService::class)->saveValue('superapp_live_selling', 0);

        $disabledResponse = $this->actingAs($user, 'api')->postJson('/api/v1/live-streams/start', [
            'title' => 'Should Be Blocked',
        ]);
        $disabledResponse->assertStatus(403);
    }
}
