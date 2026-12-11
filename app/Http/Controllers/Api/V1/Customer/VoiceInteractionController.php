<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Api\BaseApiController;
use App\Models\Conversation;
use App\Models\CustomerAddress;
use App\Models\Message;
use App\Models\UserInfo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VoiceInteractionController extends BaseApiController
{
    private function resolveSenderInfo(Request $request): UserInfo
    {
        $user = $request->user();
        $info = UserInfo::where('user_id', $user->id)->first();
        if (! $info) {
            $info = new UserInfo();
            $info->user_id = $user->id;
            $info->f_name = $user->f_name;
            $info->l_name = $user->l_name;
            $info->phone = $user->phone;
            $info->email = $user->email;
            $info->image = $user->image;
            $info->save();
        }

        return $info;
    }

    public function sendVoice(Request $request): JsonResponse
    {
        $request->validate([
            'conversation_id' => 'required|exists:conversations,id',
            'voice_file' => 'required|file|mimes:mp3,ogg,wav,m4a,aac|max:10240',
            'voice_duration_sec' => 'nullable|integer|min:1|max:300',
            'classified_listing_id' => 'nullable|integer',
        ]);

        $senderInfo = $this->resolveSenderInfo($request);

        $ext = $request->file('voice_file')->getClientOriginalExtension() ?: 'm4a';
        $filename = Helpers::upload('conversation/voice/', $ext, $request->file('voice_file'));

        $message = new Message();
        $message->conversation_id = $request->conversation_id;
        $message->sender_id = $senderInfo->id;
        $message->message_type = 'voice';
        $message->voice_file = $filename;
        $message->voice_duration_sec = $request->voice_duration_sec;
        $message->classified_listing_id = $request->classified_listing_id;
        $message->is_seen = 0;
        $message->save();

        Conversation::where('id', $request->conversation_id)->update([
            'last_message_id' => $message->id,
            'last_message_time' => now(),
        ]);

        return $this->responseFormatter(config('response.default_200'), [
            'message' => $message,
        ]);
    }

    public function sendOffer(Request $request): JsonResponse
    {
        if (! (int) (Helpers::get_business_settings('superapp_quick_offer_enabled') ?? 1)) {
            return response()->json([
                'errors' => [['code' => 'feature_disabled', 'message' => 'Quick-Offer is disabled by Admin']],
            ], 403);
        }

        $request->validate([
            'conversation_id' => 'required|exists:conversations,id',
            'offer_amount' => 'required|numeric|min:1',
            'offer_percent' => 'nullable|integer|min:-90|max:0',
            'classified_listing_id' => 'nullable|integer',
        ]);

        $senderInfo = $this->resolveSenderInfo($request);

        $message = new Message();
        $message->conversation_id = $request->conversation_id;
        $message->sender_id = $senderInfo->id;
        $message->message_type = 'offer';
        $message->offer_amount = $request->offer_amount;
        $message->offer_percent = $request->offer_percent;
        $message->offer_status = 'pending';
        $message->classified_listing_id = $request->classified_listing_id;
        $message->is_seen = 0;
        $message->save();

        Conversation::where('id', $request->conversation_id)->update([
            'last_message_id' => $message->id,
            'last_message_time' => now(),
        ]);

        return $this->responseFormatter(config('response.default_200'), [
            'message' => $message,
        ]);
    }

    public function respondOffer(Request $request, $id): JsonResponse
    {
        $request->validate([
            'offer_status' => 'required|in:accepted,rejected',
        ]);

        $message = Message::where('message_type', 'offer')->findOrFail($id);
        $message->offer_status = $request->offer_status;
        $message->save();

        return $this->responseFormatter(config('response.default_200'), [
            'message' => $message,
        ]);
    }

    public function saveVoiceAddress(Request $request, $id): JsonResponse
    {
        $maxSec = (int) (Helpers::get_business_settings('superapp_voice_address_max_sec') ?? 15);

        $request->validate([
            'voice_direction_file' => 'required|file|mimes:mp3,ogg,wav,m4a,aac|max:5120',
            'voice_direction_sec' => "required|integer|min:1|max:{$maxSec}",
        ]);

        $address = CustomerAddress::where('user_id', $request->user()->id)->findOrFail($id);
        $ext = $request->file('voice_direction_file')->getClientOriginalExtension() ?: 'm4a';
        $filename = Helpers::upload('address/voice/', $ext, $request->file('voice_direction_file'));

        $address->voice_direction_file = $filename;
        $address->voice_direction_sec = (int) $request->voice_direction_sec;
        $address->save();

        return $this->responseFormatter(config('response.default_200'), [
            'address' => $address,
        ]);
    }
}
