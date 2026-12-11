<?php

namespace App\Repositories;

use App\Contracts\Repositories\VendorRepositoryInterface;
use App\Models\Store;
use App\Models\Vendor;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;

class VendorRepository implements VendorRepositoryInterface
{
    public function __construct(protected Vendor $vendor)
    {
    }

    public function add(array $data): string|object
    {
        $vendor = $this->vendor->newInstance();
        foreach ($data as $key => $column) {
            $vendor[$key] = $column;
        }
        $vendor->save();

        return $vendor;
    }

    public function getFirstWhere(array $params, array $relations = []): ?Model
    {
        return $this->vendor->with($relations)->where($params)->first();
    }

    public function getList(array $orderBy = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->vendor->with($relations)->latest();

        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit);
    }

    /**
     * Filters: approval_status, zone_id. Every row carries stores_count (all stores) and
     * pending_stores_count, which the vendor list and request list both show.
     */
    public function getListWhere(?string $searchValue = null, array $filters = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $key = explode(' ', $searchValue ?? '');

        $query = $this->vendor->with($relations)
            ->withCount([
                'stores',
                'stores as pending_stores_count' => fn ($q) => $q->where('approval_status', Store::APPROVAL_PENDING),
            ])
            ->when(isset($filters['approval_status']), fn ($q) => $q->whereIn('approval_status', (array) $filters['approval_status']))
            ->when(isset($filters['zone_id']) && is_numeric($filters['zone_id']), fn ($q) => $q->where('zone_id', $filters['zone_id']))
            ->when($searchValue, function ($query) use ($key) {
                $query->where(function ($query) use ($key) {
                    foreach ($key as $value) {
                        $query->orWhere('f_name', 'like', "%{$value}%")
                            ->orWhere('l_name', 'like', "%{$value}%")
                            ->orWhere('email', 'like', "%{$value}%")
                            ->orWhere('phone', 'like', "%{$value}%");
                    }
                });
            })
            ->latest();

        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit);
    }

    public function update(string $id, array $data): bool|string|object
    {
        $vendor = $this->vendor->find($id);
        foreach ($data as $key => $column) {
            $vendor[$key] = $column;
        }
        $vendor->save();

        return $vendor;
    }

    public function delete(string $id): bool
    {
        return (bool) $this->vendor->find($id)?->delete();
    }

    public function getDropdownList(?string $searchValue = null, int $limit = 20): Collection
    {
        $key = explode(' ', $searchValue ?? '');

        return $this->vendor->approved()
            ->when($searchValue, function ($query) use ($key) {
                $query->where(function ($query) use ($key) {
                    foreach ($key as $value) {
                        $query->orWhere('f_name', 'like', "%{$value}%")
                            ->orWhere('l_name', 'like', "%{$value}%")
                            ->orWhere('email', 'like', "%{$value}%")
                            ->orWhere('phone', 'like', "%{$value}%");
                    }
                });
            })
            ->orderBy('f_name')
            ->limit($limit)
            ->get(['id', 'f_name', 'l_name', 'email', 'phone']);
    }
}
