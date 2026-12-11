<?php

namespace Modules\VoicePack\Http\Controllers\Admin;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Modules\VoicePack\Entities\VoicePack;

class VoicePackController extends Controller
{
    public function index(Request $request)
    {
        $language = $request->query('language');
        $scope = $request->query('scope');
        $search = $request->query('search');

        $voicePacks = VoicePack::query()
            ->when($language, fn ($q) => $q->where('language', $language))
            ->when($scope, fn ($q) => $q->where('scope', $scope))
            ->when($search, fn ($q) => $q->where(function ($sub) use ($search) {
                $sub->where('prompt_key', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%");
            }))
            ->latest()
            ->paginate(20);

        return view('voicepack::admin.index', compact('voicePacks', 'language', 'scope', 'search'));
    }

    public function store(Request $request)
    {
        if (getEnvMode() == 'demo') {
            Toastr::info(translate('messages.Update option is disable for demo'));
            return back();
        }

        $request->validate([
            'prompt_key' => 'required|string|max:120',
            'scope' => 'required|in:ui,onboarding,category',
            'language' => 'required|string|max:20',
            'title' => 'required|string|max:191',
            'duration_sec' => 'nullable|integer|min:1|max:300',
            'audio_file' => 'required|file|mimes:mp3,ogg,wav,m4a,aac|max:10240',
        ]);

        $existing = VoicePack::where('prompt_key', $request->prompt_key)
            ->where('language', $request->language)
            ->first();

        $ext = $request->file('audio_file')->getClientOriginalExtension() ?: 'mp3';
        $filename = Helpers::upload('voice-packs/', $ext, $request->file('audio_file'));

        if ($existing) {
            if ($existing->audio_file && Storage::disk('public')->exists('voice-packs/' . $existing->audio_file)) {
                Storage::disk('public')->delete('voice-packs/' . $existing->audio_file);
            }
            $existing->update([
                'scope' => $request->scope,
                'title' => $request->title,
                'audio_file' => $filename,
                'duration_sec' => $request->duration_sec,
                'version' => $existing->version + 1,
                'status' => true,
            ]);
        } else {
            VoicePack::create([
                'prompt_key' => $request->prompt_key,
                'scope' => $request->scope,
                'language' => $request->language,
                'title' => $request->title,
                'audio_file' => $filename,
                'duration_sec' => $request->duration_sec,
                'status' => true,
                'version' => 1,
            ]);
        }

        Cache::flush();
        Toastr::success(translate('messages.Voice prompt saved successfully'));

        return back();
    }

    public function status($id, $status)
    {
        $voicePack = VoicePack::findOrFail($id);
        $voicePack->update(['status' => (bool) $status]);
        Cache::flush();
        Toastr::success(translate('messages.Status updated'));

        return back();
    }

    public function destroy($id)
    {
        $voicePack = VoicePack::findOrFail($id);
        if ($voicePack->audio_file && Storage::disk('public')->exists('voice-packs/' . $voicePack->audio_file)) {
            Storage::disk('public')->delete('voice-packs/' . $voicePack->audio_file);
        }
        $voicePack->delete();
        Cache::flush();
        Toastr::success(translate('messages.Voice prompt deleted'));

        return back();
    }
}
