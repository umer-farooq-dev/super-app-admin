<?php

namespace App\Services\Parcel;

use App\Models\ParcelCancellationReason;
use App\Services\BaseService;
use Illuminate\Pagination\LengthAwarePaginator;

class ParcelCancellationReasonService extends BaseService
{
    public function getList(
        array $filters = [],
        array $paginate = []
    ): LengthAwarePaginator {
        return ParcelCancellationReason::where('status', 1)
            ->select('id', 'reason')
            ->when($filters['user_type'] ?? null, fn ($query, $userType) => $query->where('user_type', $userType))
            ->when($filters['cancellation_type'] ?? null, fn ($query, $type) => $query->where('cancellation_type', $type))
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    /**
     * The active reasons the admin parcel-cancel dialog offers.
     *
     * **Not** `getList()`: that one selects `id, reason` for the API and paginates. This dialog
     * groups the options, so it needs `user_type` and `cancellation_type` too, and takes them all.
     */
    public function adminActiveList(mixed $userType, mixed $cancellationType): mixed
    {
        return ParcelCancellationReason::where('status', 1)
            ->select('id', 'reason', 'user_type', 'cancellation_type')
            ->when($userType, fn ($query) => $query->where('user_type', $userType))
            ->when($cancellationType, fn ($query) => $query->where('cancellation_type', $cancellationType))
            ->limit(50)
            ->get();
    }

    /** Cancellation reasons for the list screen. */
    public function listCancellationReasons($key)
    {
        return ParcelCancellationReason::select('id', 'reason', 'cancellation_type', 'user_type', 'status')
            ->when(isset($key), function ($query) use ($key) {
                return $query->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('reason', 'like', "%{$value}%")->orWhere('cancellation_type', 'like', "%{$value}%")->orWhere('user_type', 'like', "%{$value}%");
                    }
                });
            })
            ->paginate(config('default_pagination'));
    }

    /** Cancellation reasons for the export. */
    public function listCancellationReasonsForExport($key)
    {
        return ParcelCancellationReason::select('id', 'reason', 'cancellation_type', 'user_type', 'status')
            ->when(isset($key), function ($query) use ($key) {
                return $query->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('reason', 'like', "%{$value}%")->orWhere('cancellation_type', 'like', "%{$value}%")->orWhere('user_type', 'like', "%{$value}%");
                    }
                });
            })
            ->get();
    }
}
