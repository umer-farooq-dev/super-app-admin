<?php

namespace App\Http\Resources\Common\Store;

use App\Http\Resources\BaseResource;
use Illuminate\Http\Request;

/**
 * The person behind the stores, for the storefront's "More from same Vendor" panel.
 *
 * Deliberately small. A customer is being shown who they are buying from and how to reach them,
 * so this carries the name, the contact details the vendor already publishes on every store page,
 * and the photo — and nothing about the account itself. Approval state, status, wallet, zone and
 * the rest stay on the panel side of the fence.
 *
 * The address is the vendor's own operating address, taken at sign-up. It is not a store address;
 * each store in the list keeps its own.
 */
class VendorProfileResource extends BaseResource
{
    public function toArray(Request $request): array
    {
        $vendor = $this->resource;

        return [
            'id' => (int) $vendor->id,
            'name' => trim($vendor->f_name.' '.$vendor->l_name),
            'f_name' => $vendor->f_name,
            'l_name' => $vendor->l_name,
            'phone' => $vendor->phone,
            'email' => $vendor->email,
            'address' => $vendor->address,
            'image_full_url' => $vendor->image_full_url,
        ];
    }
}
