<?php

namespace App\Http\Requests\Panel\Vendor\Search;

use Illuminate\Foundation\Http\FormRequest;

class StoreClickedRouteRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'routeName' => 'nullable|string|max:255',
            'routeUri' => 'nullable|string|max:255',
            'routeFullUrl' => ['nullable', 'string', 'max:255', 'starts_with:' . url('/') . '/'],
            'searchKeyword' => 'nullable|string|max:255',
        ];
    }
}
