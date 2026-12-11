<?php

namespace App\Models;

use App\CentralLogics\Helpers;
use App\Traits\Model\DemoMaskableTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class CustomerAddress extends Model
{
    use DemoMaskableTrait;
    
    protected $guarded = ['id'];

    protected $casts = [
        'user_id' => 'integer',
        'zone_id' => 'integer',
        'voice_direction_sec' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime'
    ];

    protected $appends = ['voice_direction_full_url'];

    public function getVoiceDirectionFullUrlAttribute(): ?string
    {
        if (! $this->voice_direction_file) {
            return null;
        }

        return Helpers::getDisk() === 's3'
            ? Storage::disk('s3')->url('address/voice/' . $this->voice_direction_file)
            : asset('storage/app/public/address/voice/' . $this->voice_direction_file);
    }
}
