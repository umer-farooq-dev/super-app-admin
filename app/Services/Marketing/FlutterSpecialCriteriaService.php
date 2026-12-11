<?php

namespace App\Services\Marketing;

use App\Models\FlutterSpecialCriteria;
use App\Services\BaseService;

class FlutterSpecialCriteriaService extends BaseService
{
    public function getActive(): mixed
    {
        return FlutterSpecialCriteria::withStorage()->where('status', 1)->get();
    }

    /** The row behind a status toggle or a delete. */
    public function panelFind(mixed $id): FlutterSpecialCriteria
    {
        return FlutterSpecialCriteria::findOrFail($id);
    }

    /** The row an edit screen renders: translations loaded raw, with the `translate` scope off. */
    public function panelEditableRow(mixed $id): FlutterSpecialCriteria
    {
        return FlutterSpecialCriteria::withoutGlobalScope('translate')->withStorage()->with('translations')->findOrFail($id);
    }

    /** The row an update is about to write. */
    public function panelRowForWrite(mixed $id): ?FlutterSpecialCriteria
    {
        return FlutterSpecialCriteria::withStorage()->find($id);
    }
}
