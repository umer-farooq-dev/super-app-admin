<?php

namespace App\Services\System;

use App\Models\SocialMedia;
use App\Services\BaseService;
use App\Support\Cache\ApiCache;

class SocialMediaService extends BaseService
{
    public function find(mixed $id): ?SocialMedia
    {
        return SocialMedia::where('id', $id)->first();
    }

    /** Newest first — what the settings table lists over ajax. */
    public function getAllNewestFirst(): mixed
    {
        return SocialMedia::orderBy('id', 'desc')->get();
    }

    /**
     * One row per network name: the form posts a name and a link, and saving the same name twice
     * updates the link rather than adding a second row.
     *
     * `updateOrInsert()` and not `updateOrCreate()`, so no model events fire and no timestamps are
     * written — which is why these rows have null `created_at`. Kept as it was.
     */
    public function upsertByName(array $data): void
    {
        SocialMedia::updateOrInsert(
            ['name' => $data['name'] ?? null],
            ['name' => $data['name'] ?? null, 'link' => $data['link'] ?? null]
        );
    }

    public function update(SocialMedia $socialMedia, array $data): bool
    {
        $socialMedia->name = $data['name'] ?? null;
        $socialMedia->link = $data['link'] ?? null;

        return $socialMedia->save();
    }

    public function updateStatus(mixed $id, mixed $status): int
    {
        return SocialMedia::where(['id' => $id])->update(['status' => $status]);
    }

    public function getActive(): array
    {
        return SocialMedia::active()->get()->toArray();
    }

    public function getActiveCached(): mixed
    {
        return ApiCache::remember('reference_list', 'social_media_active', function () {
            return SocialMedia::active()->get();
        });
    }
}
