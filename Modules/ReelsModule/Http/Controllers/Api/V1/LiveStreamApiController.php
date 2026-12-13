<?php

namespace Modules\ReelsModule\Http\Controllers\Api\V1;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Api\BaseApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Modules\ReelsModule\Entities\LiveStream;
use Modules\ReelsModule\Entities\LiveStreamPinnedItem;

class LiveStreamApiController extends BaseApiController
{
    public function config(): JsonResponse
    {
        return $this->responseFormatter(config('response.default_200'), [
            'enabled' => (bool) (Helpers::get_business_settings('superapp_live_selling') ?? 1),
            'provider' => (string) (Helpers::get_business_settings('superapp_live_provider') ?? 'livekit_self_hosted'),
            'ws_url' => (string) (Helpers::get_business_settings('superapp_live_ws_url') ?? ''),
            'hls_base_url' => (string) (Helpers::get_business_settings('superapp_live_hls_base_url') ?? ''),
            'max_pinned_items' => (int) (Helpers::get_business_settings('superapp_live_max_pinned_items') ?? 10),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        if (! (int) (Helpers::get_business_settings('superapp_live_selling') ?? 1)) {
            return $this->responseFormatter(config('response.default_200'), ['streams' => []]);
        }

        $streams = LiveStream::with('pinnedItems')
            ->where('status', 'live')
            ->when($request->query('zone_id'), fn ($q, $z) => $q->where('zone_id', $z))
            ->orderByDesc('viewer_count')
            ->latest('started_at')
            ->paginate((int) $request->query('limit', 20));

        return $this->responseFormatter(config('response.default_200'), [
            'total_size' => $streams->total(),
            'streams' => $streams->items(),
        ]);
    }

    public function show($id): JsonResponse
    {
        $stream = LiveStream::with('pinnedItems')->findOrFail($id);

        return $this->responseFormatter(config('response.default_200'), [
            'stream' => $stream,
        ]);
    }

    public function start(Request $request): JsonResponse
    {
        if (! (int) (Helpers::get_business_settings('superapp_live_selling') ?? 1)) {
            return response()->json([
                'errors' => [['code' => 'feature_disabled', 'message' => 'Live selling is disabled by Admin']],
            ], 403);
        }

        $request->validate([
            'title' => 'required|string|max:191',
            'host_type' => 'nullable|in:user,vendor',
            'zone_id' => 'nullable|integer',
        ]);

        $streamKey = 'live_' . Str::random(24);
        $channelName = 'superapp-live-' . Str::lower(Str::random(10));
        $hlsBaseUrl = rtrim((string) (Helpers::get_business_settings('superapp_live_hls_base_url') ?? ''), '/');
        $hlsUrl = $hlsBaseUrl ? "{$hlsBaseUrl}/{$streamKey}.m3u8" : null;

        $stream = LiveStream::create([
            'host_type' => $request->input('host_type', 'user'),
            'host_id' => $request->user()->id,
            'zone_id' => $request->zone_id,
            'title' => $request->title,
            'stream_key' => $streamKey,
            'channel_name' => $channelName,
            'hls_url' => $hlsUrl,
            'status' => 'live',
            'viewer_count' => 0,
            'started_at' => now(),
        ]);

        return $this->responseFormatter(config('response.default_200'), [
            'stream' => $stream,
            'connection' => [
                'provider' => (string) (Helpers::get_business_settings('superapp_live_provider') ?? 'livekit_self_hosted'),
                'ws_url' => (string) (Helpers::get_business_settings('superapp_live_ws_url') ?? ''),
                'rtmp_ingest_url' => (string) (Helpers::get_business_settings('superapp_live_rtmp_ingest_url') ?? ''),
                'hls_url' => $hlsUrl,
                'channel_name' => $channelName,
            ],
        ]);
    }

    public function pinItem(Request $request, $id): JsonResponse
    {
        $stream = LiveStream::where('host_id', $request->user()->id)
            ->where('status', 'live')
            ->findOrFail($id);

        $request->validate([
            'item_type' => 'required|in:item,classified',
            'item_id' => 'required|integer',
            'pinned_price' => 'nullable|numeric|min:0',
        ]);

        $maxPinned = (int) (Helpers::get_business_settings('superapp_live_max_pinned_items') ?? 10);
        $activeCount = $stream->pinnedItems()->count();
        if ($activeCount >= $maxPinned) {
            return response()->json([
                'errors' => [['code' => 'limit_reached', 'message' => "Maximum {$maxPinned} pinned items allowed per live stream"]],
            ], 422);
        }

        $pinned = LiveStreamPinnedItem::create([
            'live_stream_id' => $stream->id,
            'item_type' => $request->item_type,
            'item_id' => $request->item_id,
            'pinned_price' => $request->pinned_price,
            'sort_order' => $activeCount + 1,
            'is_active' => true,
        ]);

        return $this->responseFormatter(config('response.default_200'), [
            'pinned_item' => $pinned,
        ]);
    }

    public function end(Request $request, $id): JsonResponse
    {
        $stream = LiveStream::where('host_id', $request->user()->id)->findOrFail($id);
        $stream->update([
            'status' => 'ended',
            'ended_at' => now(),
        ]);

        return $this->responseFormatter(config('response.default_200'), [
            'stream' => $stream,
        ]);
    }
}
