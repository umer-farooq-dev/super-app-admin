<?php

namespace Modules\Rental\Http\Resources\Customer\Document;

use App\Http\Resources\BaseResource;
use Illuminate\Http\Request;

/** A customer document as the customer app, the vendor app and the panels show it. */
class CustomerDocumentResource extends BaseResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'type' => $this->resource->type,
            'number' => $this->resource->number,
            'expiry_date' => $this->resource->expiry_date?->toDateString(),
            'expired' => $this->resource->isExpired(),
            // 1–4 files: [{name, type: image|pdf, url}]; send `name` back in keep_images to keep one.
            'images' => $this->resource->files(),
            // pending (waits for the first provider to confirm a trip) | approved
            'status' => $this->resource->isExpired() ? 'expired' : $this->resource->status,
            'approved_at' => $this->resource->approved_at?->toDateTimeString(),
            'updated_at' => $this->resource->updated_at?->toDateTimeString(),
        ];
    }
}
