<?php

namespace App\Services\Marketing;

use App\Models\AdminSpecialCriteria;
use App\Services\BaseService;

class AdminSpecialCriteriaService extends BaseService
{
    /** The row behind a status toggle or a delete. */
    public function panelFind(mixed $id): AdminSpecialCriteria
    {
        return AdminSpecialCriteria::findOrFail($id);
    }

    /** The row an edit screen renders: translations loaded raw, with the `translate` scope off. */
    public function panelEditableRow(mixed $id): AdminSpecialCriteria
    {
        return AdminSpecialCriteria::withoutGlobalScope('translate')->withStorage()->with('translations')->findOrFail($id);
    }

    /** The row an update is about to write. */
    public function panelRowForWrite(mixed $id): ?AdminSpecialCriteria
    {
        return AdminSpecialCriteria::withStorage()->find($id);
    }

    /** The active rows the public landing page shows. */
    public function activeForLanding()
    {
        return AdminSpecialCriteria::withStorage()->where('status', 1)->get();
    }
}
