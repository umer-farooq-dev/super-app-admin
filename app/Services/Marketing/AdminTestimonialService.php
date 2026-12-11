<?php

namespace App\Services\Marketing;

use App\Models\AdminTestimonial;
use App\Services\BaseService;

class AdminTestimonialService extends BaseService
{
    /** The row behind a status toggle or a delete. */
    public function panelFind(mixed $id): AdminTestimonial
    {
        return AdminTestimonial::findOrFail($id);
    }

    /** The row an edit screen renders: translations loaded raw, with the `translate` scope off. */
    public function panelEditableRow(mixed $id): AdminTestimonial
    {
        return AdminTestimonial::withoutGlobalScope('translate')->withStorage()->findOrFail($id);
    }

    /** The row an update is about to write. */
    public function panelRowForWrite(mixed $id): ?AdminTestimonial
    {
        return AdminTestimonial::withStorage()->findOrFail($id);
    }

    /** The active rows the public landing page shows. */
    public function activeForLanding()
    {
        return AdminTestimonial::withStorage()->where('status', 1)->get();
    }
}
