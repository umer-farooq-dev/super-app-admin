<?php

namespace App\Services\System;

use App\Models\FAQ;
use App\Services\BaseService;
use App\Support\Cache\ApiCache;

class FaqService extends BaseService
{
    public function getGeneral(): mixed
    {
        return FAQ::whereNull('faqable_id')->get();
    }

    public function getCachedByUserType(string $userType, int $limit = 5): mixed
    {
        return ApiCache::remember('reference_list', ['faq', $userType, $limit, app()->getLocale()], function () use ($userType, $limit) {
            return FAQ::latest()
                ->whereNull('faqable_id')
                ->where('user_type', $userType)
                ->take($limit)
                ->get();
        });
    }

    /** The row behind a status toggle or a delete. */
    public function panelFind(mixed $id): FAQ
    {
        return FAQ::findOrFail($id);
    }

    /** The row an edit screen renders: translations loaded raw, with the `translate` scope off. */
    public function panelEditableRow(mixed $id): FAQ
    {
        return FAQ::withoutGlobalScope('translate')->with('translations')->findOrfail($id);
    }

    /** The row an update is about to write. */
    public function panelRowForWrite(mixed $id): ?FAQ
    {
        return FAQ::findOrFail($id);
    }
}
