<?php

namespace App\Http\Requests\Pharmacy;

use App\CentralLogics\Helpers;

class VendorPharmacyStoreItemRequest extends PharmacyStoreItemRequest
{
    protected function fixedStoreId(): ?int
    {
        return (int) Helpers::get_store_id();
    }
}
