<?php

namespace Modules\Classifieds\Entities;

use App\CentralLogics\Helpers;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class ClassifiedListing extends Model
{
    protected $fillable = [
        'user_id',
        'classified_category_id',
        'zone_id',
        'title',
        'description',
        'price',
        'is_negotiable',
        'condition',
        'voice_note',
        'video_file',
        'images_json',
        'attributes_json',
        'latitude',
        'longitude',
        'address_text',
        'approval_status',
        'status',
        'is_boosted',
        'boost_expires_at',
        'views_count',
    ];

    protected $casts = [
        'price' => 'float',
        'is_negotiable' => 'boolean',
        'images_json' => 'array',
        'attributes_json' => 'array',
        'is_boosted' => 'boolean',
        'boost_expires_at' => 'datetime',
        'views_count' => 'integer',
    ];

    protected $appends = ['voice_note_full_url', 'video_full_url', 'images_full_url'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ClassifiedCategory::class, 'classified_category_id');
    }

    public function getVoiceNoteFullUrlAttribute(): ?string
    {
        return $this->mediaUrl('classifieds/voice', $this->voice_note);
    }

    public function getVideoFullUrlAttribute(): ?string
    {
        return $this->mediaUrl('classifieds/videos', $this->video_file);
    }

    public function getImagesFullUrlAttribute(): array
    {
        $images = $this->images_json ?? [];

        return array_values(array_filter(array_map(
            fn ($img) => $this->mediaUrl('classifieds/images', $img),
            is_array($images) ? $images : []
        )));
    }

    private function mediaUrl(string $folder, ?string $filename): ?string
    {
        if (! $filename) {
            return null;
        }

        return Helpers::getDisk() === 's3'
            ? Storage::disk('s3')->url($folder . '/' . $filename)
            : asset('storage/app/public/' . $folder . '/' . $filename);
    }
}
