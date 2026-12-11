<?php

namespace Modules\ReelsModule\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LiveStreamPinnedItem extends Model
{
    protected $fillable = [
        'live_stream_id',
        'item_type',
        'item_id',
        'pinned_price',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'pinned_price' => 'float',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function stream(): BelongsTo
    {
        return $this->belongsTo(LiveStream::class, 'live_stream_id');
    }
}
