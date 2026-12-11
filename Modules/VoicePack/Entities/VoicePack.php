<?php

namespace Modules\VoicePack\Entities;

use App\CentralLogics\Helpers;
use Illuminate\Database\Eloquent\Model;

class VoicePack extends Model
{
    protected $fillable = [
        'prompt_key',
        'scope',
        'language',
        'title',
        'audio_file',
        'duration_sec',
        'status',
        'version',
    ];

    protected $casts = [
        'status' => 'boolean',
        'duration_sec' => 'integer',
        'version' => 'integer',
    ];

    protected $appends = ['audio_full_url'];

    public function getAudioFullUrlAttribute(): ?string
    {
        if (! $this->audio_file) {
            return null;
        }

        if (Helpers::getDisk() === 's3') {
            return \Illuminate\Support\Facades\Storage::disk('s3')->url('voice-packs/' . $this->audio_file);
        }

        return asset('storage/app/public/voice-packs/' . $this->audio_file);
    }
}
