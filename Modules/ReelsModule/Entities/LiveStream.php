<?php

namespace Modules\ReelsModule\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LiveStream extends Model
{
    protected $fillable = [
        'host_type',
        'host_id',
        'zone_id',
        'title',
        'stream_key',
        'channel_name',
        'hls_url',
        'status',
        'viewer_count',
        'started_at',
        'ended_at',
        'kill_reason',
    ];

    protected $casts = [
        'viewer_count' => 'integer',
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
    ];

    public function pinnedItems(): HasMany
    {
        return $this->hasMany(LiveStreamPinnedItem::class, 'live_stream_id')
            ->where('is_active', true)
            ->orderBy('sort_order');
    }
}
