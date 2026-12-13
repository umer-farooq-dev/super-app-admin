<?php

namespace Modules\ReelsModule\Http\Controllers\Admin;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Services\System\BusinessSettingService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Modules\ReelsModule\Entities\LiveStream;

class LiveStreamAdminController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->query('status');
        $streams = LiveStream::withCount('pinnedItems')
            ->when($status, fn ($q) => $q->where('status', $status))
            ->latest()
            ->paginate(20);

        $liveConfig = [
            'provider' => (string) (Helpers::get_business_settings('superapp_live_provider') ?? 'livekit_self_hosted'),
            'server_url' => (string) (Helpers::get_business_settings('superapp_live_server_url') ?? ''),
            'ws_url' => (string) (Helpers::get_business_settings('superapp_live_ws_url') ?? ''),
            'rtmp_ingest_url' => (string) (Helpers::get_business_settings('superapp_live_rtmp_ingest_url') ?? ''),
            'hls_base_url' => (string) (Helpers::get_business_settings('superapp_live_hls_base_url') ?? ''),
            'api_key' => (string) (Helpers::get_business_settings('superapp_live_api_key') ?? ''),
            'api_secret' => (string) (Helpers::get_business_settings('superapp_live_api_secret') ?? ''),
            'max_pinned_items' => (int) (Helpers::get_business_settings('superapp_live_max_pinned_items') ?? 10),
        ];

        return view('reelsmodule::admin.live.index', compact('streams', 'status', 'liveConfig'));
    }

    public function updateConfig(Request $request)
    {
        if (getEnvMode() == 'demo') {
            Toastr::info(translate('messages.Update option is disable for demo'));
            return back();
        }

        $request->validate([
            'superapp_live_provider' => 'required|in:livekit_self_hosted,srs_self_hosted,agora,zegocloud',
            'superapp_live_server_url' => 'nullable|string|max:255',
            'superapp_live_ws_url' => 'nullable|string|max:255',
            'superapp_live_rtmp_ingest_url' => 'nullable|string|max:255',
            'superapp_live_hls_base_url' => 'nullable|string|max:255',
            'superapp_live_api_key' => 'nullable|string|max:255',
            'superapp_live_api_secret' => 'nullable|string|max:255',
            'superapp_live_max_pinned_items' => 'required|integer|min:1|max:30',
        ]);

        $businessSettings = app(BusinessSettingService::class);
        $fields = [
            'superapp_live_provider',
            'superapp_live_server_url',
            'superapp_live_ws_url',
            'superapp_live_rtmp_ingest_url',
            'superapp_live_hls_base_url',
            'superapp_live_api_key',
            'superapp_live_api_secret',
        ];

        foreach ($fields as $key) {
            $businessSettings->saveValue($key, (string) $request->input($key, ''));
        }
        $businessSettings->saveValue('superapp_live_max_pinned_items', (int) $request->input('superapp_live_max_pinned_items', 10));

        Cache::flush();
        Toastr::success(translate('messages.Live streaming server configuration updated'));

        return back();
    }

    public function kill(Request $request, $id)
    {
        $stream = LiveStream::findOrFail($id);
        $stream->update([
            'status' => 'killed_by_admin',
            'ended_at' => now(),
            'kill_reason' => $request->input('kill_reason', 'Terminated by SuperApp Admin'),
        ]);

        Toastr::success(translate('messages.Live stream terminated'));

        return back();
    }
}
