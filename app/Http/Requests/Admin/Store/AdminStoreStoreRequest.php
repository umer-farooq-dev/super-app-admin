<?php

namespace App\Http\Requests\Admin\Store;

use App\Http\Requests\Admin\Vendor\AdminStoreAddRequest;
use Illuminate\Support\Facades\Config;

/**
 * Admin → Add Store.
 *
 * The rules themselves stay in `AdminStoreAddRequest`, which is a plain holder shared by five
 * surfaces (this screen, the vendor page, the vendor's own form and two APIs). Only the dialect
 * and the placement checks belong to this screen.
 */
class AdminStoreStoreRequest extends AdminStorePanelRequest
{
    public function rules(): array
    {
        // The store belongs to an existing vendor (decision #9); its email and phone are the
        // store's own business contact, not the vendor's sign-in. Same rules as the vendor page.
        return AdminStoreAddRequest::rules(moduleChosenOnForm: false);
    }

    public function messages(): array
    {
        return AdminStoreAddRequest::messages();
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            // Only the first placement problem was ever reported: the original loop returned
            // inside its first iteration.
            foreach (AdminStoreAddRequest::placementErrors($this, (int) Config::get('module.current_module_id')) as $field => $message) {
                $validator->errors()->add($field, $message);

                return;
            }
        });
    }
}
