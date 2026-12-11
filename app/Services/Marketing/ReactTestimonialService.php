<?php

namespace App\Services\Marketing;

use App\Models\ReactTestimonial;
use App\Services\BaseService;

class ReactTestimonialService extends BaseService
{
    public function getAll(): mixed
    {
        return ReactTestimonial::withStorage()->get();
    }

    /** The row behind a status toggle or a delete. */
    public function panelFind(mixed $id): ReactTestimonial
    {
        return ReactTestimonial::findOrFail($id);
    }

    /** The row an edit screen renders: translations loaded raw, with the `translate` scope off. */
    public function panelEditableRow(mixed $id): ReactTestimonial
    {
        return ReactTestimonial::withoutGlobalScope('translate')->withStorage()->with('translations')->findOrFail($id);
    }

    /** The row an update is about to write. */
    public function panelRowForWrite(mixed $id): ?ReactTestimonial
    {
        return ReactTestimonial::withStorage()->findOrFail($id);
    }
}
