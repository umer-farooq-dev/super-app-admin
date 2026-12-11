<?php

namespace App\Http\Requests\Customer\Store;

use App\Http\Requests\BaseRequest;

/**
 * "More from same Vendor" — the panel asks for one vendor's other stores.
 *
 * `exists` rather than a bare `required`: an unknown id would otherwise come back as a successful
 * empty list, which a client cannot tell apart from a vendor who genuinely runs one store.
 */
class VendorStoreListRequest extends BaseRequest
{
    public function rules(): array
    {
        return ['vendor_id' => 'required|exists:vendors,id'];
    }
}
