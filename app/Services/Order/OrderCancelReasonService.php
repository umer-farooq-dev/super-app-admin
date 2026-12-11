<?php

namespace App\Services\Order;

use App\Models\OrderCancelReason;
use App\Services\BaseService;
use App\Services\System\TranslationService;
use Illuminate\Pagination\LengthAwarePaginator;

class OrderCancelReasonService extends BaseService
{
    /** The row plus its raw translation rows — what the admin edit partial renders. */
    public function findWithTranslations(mixed $id): ?OrderCancelReason
    {
        return OrderCancelReason::withoutGlobalScope('translate')->with('translations')->find($id);
    }

    public function find(mixed $id): OrderCancelReason
    {
        return OrderCancelReason::findOrFail($id);
    }

    /**
     * `$data['reason']` is the whole posted array and `$data['lang']` its locale labels; the row
     * stores whichever one is labelled `default`, and the rest become translation rows.
     */
    public function create(array $data): OrderCancelReason
    {
        $reason = new OrderCancelReason;
        $reason->reason = $this->defaultValue($data);
        $reason->user_type = $data['user_type'] ?? null;
        $reason->created_at = now();
        $reason->updated_at = now();
        $reason->save();

        $this->syncTranslations($data, $reason);

        return $reason;
    }

    public function update(OrderCancelReason $reason, array $data): OrderCancelReason
    {
        $reason->reason = $this->defaultValue($data);
        $reason->user_type = $data['user_type'] ?? null;
        $reason->save();

        $this->syncTranslations($data, $reason);

        return $reason;
    }

    public function updateStatus(OrderCancelReason $reason, mixed $status): bool
    {
        $reason->status = $status;

        return $reason->save();
    }

    /** The translation rows go first: nothing else cleans them up. */
    public function delete(OrderCancelReason $reason): bool
    {
        $reason->translations()->delete();

        return (bool) $reason->delete();
    }

    /**
     * `array_search('default', $lang)` is kept exactly as it was, including that it returns
     * `false` when no locale is labelled `default` — `$reason[false]` then reads index 0, which is
     * the behaviour the screens have always had.
     */
    private function defaultValue(array $data): mixed
    {
        return ($data['reason'] ?? [])[array_search('default', $data['lang'] ?? [])] ?? null;
    }

    private function syncTranslations(array $data, OrderCancelReason $reason): void
    {
        app(TranslationService::class)->addOrUpdate(
            $data, 'reason', 'reason', 'OrderCancelReason', $reason->id, $reason->reason
        );
    }

    public function getList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return OrderCancelReason::where('status', 1)
            ->when($filters['user_type'] ?? null, fn ($query) => $query->where('user_type', $filters['user_type']))
            ->paginate($this->pageSize($paginate), ['id', 'reason', 'user_type', 'status'], 'page', $this->pageNumber($paginate));
    }

    /** The admin cancel-reason list, optionally narrowed to one user type. */
    public function panelListQuery(?string $userType): mixed
    {
        return OrderCancelReason::when(
            $userType && $userType !== 'all',
            fn ($query) => $query->where('user_type', $userType)
        )->latest();
    }
}
