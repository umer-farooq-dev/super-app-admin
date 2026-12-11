<?php

namespace App\Services\Store;

use App\Models\Store;
use App\Models\StoreSchedule;
use App\Services\BaseService;
use Illuminate\Database\Eloquent\Builder;

class StoreScheduleService extends BaseService
{
    public function upsertMany(array $rows): void
    {
        StoreSchedule::upsert($rows, ['store_id', 'day', 'opening_time', 'closing_time']);
    }

    public function find(mixed $id, array $filters = []): ?StoreSchedule
    {
        return StoreSchedule::where('store_id', $filters['store_id'] ?? null)->find($id);
    }

    public function overlaps(array $data): bool
    {
        return StoreSchedule::where('day', $data['day'] ?? null)
            ->where('store_id', $data['store_id'] ?? null)
            ->where(fn ($query) => $query
                ->where(fn ($inner) => $inner
                    ->where('opening_time', '<=', $data['opening_time'])
                    ->where('closing_time', '>=', $data['opening_time']))
                ->orWhere(fn ($inner) => $inner
                    ->where('opening_time', '<=', $data['closing_time'])
                    ->where('closing_time', '>=', $data['closing_time'])))
            ->exists();
    }

    public function create(array $data): int
    {
        return StoreSchedule::insertGetId([
            'store_id' => $data['store_id'],
            'day' => $data['day'],
            'opening_time' => $data['opening_time'],
            'closing_time' => $data['closing_time'],
        ]);
    }

    public function delete(StoreSchedule $schedule): bool
    {
        return (bool) $schedule->delete();
    }

    public function isOpenNow($store): bool
    {
        if (! $store->active) {
            return false;
        }

        if (in_array((int) $store->module_id, Store::alwaysOpenModuleIds(), true)) {
            return true;
        }

        if (in_array((string) now()->dayOfWeek, $this->offDays($store), true)) {
            return false;
        }

        return $store->schedules()
            ->where('day', now()->dayOfWeek)
            ->where('opening_time', '<', now()->format('H:i:s'))
            ->where('closing_time', '>', now()->format('H:i:s'))
            ->exists();
    }

    public function scopeOpenNow(Builder $query): Builder
    {
        return $query->where('active', 1)
            ->where(fn ($open) => $open->whereIn('module_id', Store::alwaysOpenModuleIds())
                ->orWhere(fn ($scheduled) => $scheduled
                    ->whereRaw("NOT FIND_IN_SET(?, REPLACE(COALESCE(off_day, ''), ' ', ''))", [now()->dayOfWeek])
                    ->whereHas('schedules', fn ($q) => $q
                        ->where('day', now()->dayOfWeek)
                        ->where('opening_time', '<', now()->format('H:i:s'))
                        ->where('closing_time', '>', now()->format('H:i:s')))));
    }

    /** @return string[] */
    private function offDays($store): array
    {
        return array_filter(array_map('trim', explode(',', (string) $store->off_day)), 'strlen');
    }

    /**
     * One schedule row by id alone.
     *
     * **Not** `find()`, which requires a `store_id` filter and matches nothing without one; the
     * admin remove-slot route has only the slot id and reads the store back off the row.
     */
    public function adminFind(mixed $scheduleId): ?StoreSchedule
    {
        return StoreSchedule::find($scheduleId);
    }

    /** Whether a store has any opening hours at all. */
    public function existsForStore(mixed $storeId): bool
    {
        return StoreSchedule::where('store_id', $storeId)->exists();
    }

    /** Id of the slot just saved for a store, day and opening/closing time. */
    public function scheduledSlotId($storeId, $day, $opening, $closing)
    {
        return StoreSchedule::where('store_id', $storeId)->where('day', $day)
                ->where('opening_time', $opening)->where('closing_time', $closing)
                ->value('id');
    }
}
