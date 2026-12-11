<?php

namespace App\Services\Marketing;

use App\Models\AdminFeature;
use App\Services\BaseService;

class AdminFeatureService extends BaseService
{
    /** The row behind a status toggle or a delete. */
    public function panelFind(mixed $id): AdminFeature
    {
        return AdminFeature::findOrFail($id);
    }

    /** The row an edit screen renders: translations loaded raw, with the `translate` scope off. */
    public function panelEditableRow(mixed $id): AdminFeature
    {
        return AdminFeature::withoutGlobalScope('translate')->withStorage()->with('translations')->findOrFail($id);
    }

    /** The row an update is about to write. */
    public function panelRowForWrite(mixed $id): ?AdminFeature
    {
        return AdminFeature::withStorage()->find($id);
    }

    /** The active rows the public landing page shows. */
    public function activeForLanding()
    {
        return AdminFeature::withStorage()->where('status', 1)->get();
    }
}
