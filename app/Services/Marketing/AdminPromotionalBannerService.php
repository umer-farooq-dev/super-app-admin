<?php

namespace App\Services\Marketing;

use App\Models\AdminPromotionalBanner;
use App\Services\BaseService;

class AdminPromotionalBannerService extends BaseService
{
    /** The row behind a status toggle or a delete. */
    public function panelFind(mixed $id): AdminPromotionalBanner
    {
        return AdminPromotionalBanner::findOrFail($id);
    }

    /** The row an edit screen renders: translations loaded raw, with the `translate` scope off. */
    public function panelEditableRow(mixed $id): AdminPromotionalBanner
    {
        return AdminPromotionalBanner::withoutGlobalScope('translate')->withStorage()->with('translations')->findOrFail($id);
    }

    /** The row an update is about to write. */
    public function panelRowForWrite(mixed $id): ?AdminPromotionalBanner
    {
        return AdminPromotionalBanner::withStorage()->find($id);
    }

    /** The active rows the public landing page shows. */
    public function activeForLanding()
    {
        return AdminPromotionalBanner::withStorage()->where('status', 1)->get();
    }
}
