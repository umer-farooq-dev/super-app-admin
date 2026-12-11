<?php

namespace App\Services\Order;

use App\Models\RefundReason;
use App\Services\BaseService;
use Illuminate\Pagination\LengthAwarePaginator;

class RefundReasonService extends BaseService
{
    public function getList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return RefundReason::where('status', 1)
            ->paginate($this->pageSize($paginate), ['id', 'reason', 'status'], 'page', $this->pageNumber($paginate));
    }

    /** The admin refund-reason list, searched word by word. */
    public function panelListQuery(array $keywords): mixed
    {
        return RefundReason::latest()
            ->when($keywords, function ($query) use ($keywords) {
                foreach ($keywords as $word) {
                    $query->where('reason', 'like', "%{$word}%");
                }
            });
    }

    /** The row the edit modal renders: translations raw, with the `translate` scope off. */
    public function panelEditableRow(mixed $reasonId): ?RefundReason
    {
        return RefundReason::withoutGlobalScope('translate')->with('translations')->find($reasonId);
    }

    /**
     * The row a panel write is about to touch. A missing id is a 404, as it was.
     *
     * Shared by the update, the status toggle and the delete -- all three fetched it the same way.
     */
    public function panelRowForWrite(mixed $reasonId): RefundReason
    {
        return RefundReason::findOrFail($reasonId);
    }
}
