<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\CustomerAddress;
use App\Models\User;
use App\Models\UserInfo;
use App\Services\System\BusinessSettingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VoiceChatAndAddressTest extends TestCase
{
    use DatabaseTransactions;

    public function test_voice_note_quick_offer_and_voice_address_apis(): void
    {
        Storage::fake('public');

        $buyer = User::create([
            'f_name' => 'Issa',
            'l_name' => 'Kabore',
            'phone' => '+22672' . random_int(100000, 999999),
            'email' => 'issa.' . uniqid() . '@example.com',
            'password' => Hash::make('Secret123!'),
        ]);

        $buyerInfo = new UserInfo();
        $buyerInfo->user_id = $buyer->id;
        $buyerInfo->f_name = $buyer->f_name;
        $buyerInfo->l_name = $buyer->l_name;
        $buyerInfo->phone = $buyer->phone;
        $buyerInfo->email = $buyer->email;
        $buyerInfo->save();

        $conversation = Conversation::create([
            'sender_id' => $buyerInfo->id,
            'sender_type' => 'customer',
            'receiver_id' => $buyerInfo->id,
            'receiver_type' => 'vendor',
        ]);

        $voiceResponse = $this->actingAs($buyer, 'api')->post('/api/v1/customer/message/send-voice', [
            'conversation_id' => $conversation->id,
            'voice_file' => UploadedFile::fake()->create('note.mp3', 100, 'audio/mpeg'),
            'voice_duration_sec' => 7,
        ]);

        $voiceResponse->assertStatus(200)
            ->assertJsonPath('content.message.message_type', 'voice')
            ->assertJsonPath('content.message.voice_duration_sec', 7);

        app(BusinessSettingService::class)->saveValue('superapp_quick_offer_enabled', 1);

        $offerResponse = $this->actingAs($buyer, 'api')->postJson('/api/v1/customer/message/send-offer', [
            'conversation_id' => $conversation->id,
            'offer_amount' => 3600000,
            'offer_percent' => -20,
        ]);

        $offerResponse->assertStatus(200)
            ->assertJsonPath('content.message.message_type', 'offer')
            ->assertJsonPath('content.message.offer_status', 'pending');

        $offerId = $offerResponse->json('content.message.id');

        $acceptResponse = $this->actingAs($buyer, 'api')->postJson("/api/v1/customer/message/respond-offer/{$offerId}", [
            'offer_status' => 'accepted',
        ]);
        $acceptResponse->assertStatus(200)
            ->assertJsonPath('content.message.offer_status', 'accepted');

        app(BusinessSettingService::class)->saveValue('superapp_voice_address_max_sec', 10);

        $address = CustomerAddress::create([
            'address_type' => 'home',
            'contact_person_number' => $buyer->phone,
            'address' => 'Ouaga 2000',
            'user_id' => $buyer->id,
            'zone_id' => 1,
        ]);

        $tooLong = $this->actingAs($buyer, 'api')->postJson("/api/v1/customer/address/voice-direction/{$address->id}", [
            'voice_direction_file' => UploadedFile::fake()->create('dir.mp3', 50, 'audio/mpeg'),
            'voice_direction_sec' => 25,
        ]);
        $tooLong->assertStatus(422);

        $validAddr = $this->actingAs($buyer, 'api')->post("/api/v1/customer/address/voice-direction/{$address->id}", [
            'voice_direction_file' => UploadedFile::fake()->create('dir.mp3', 50, 'audio/mpeg'),
            'voice_direction_sec' => 9,
        ]);
        $validAddr->assertStatus(200)
            ->assertJsonPath('content.address.voice_direction_sec', 9);
    }
}
