<?php

namespace App\Contracts\Repositories;

use Illuminate\Database\Eloquent\Collection;

interface VendorRepositoryInterface extends RepositoryInterface
{
    /**
     * Approved vendors for the store forms' vendor picker, matched on name, email or phone.
     *
     * @param string|null $searchValue
     * @param int $limit
     * @return Collection
     */
    public function getDropdownList(?string $searchValue = null, int $limit = 20): Collection;
}
