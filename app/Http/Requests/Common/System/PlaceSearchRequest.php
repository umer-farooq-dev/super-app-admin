<?php

namespace App\Http\Requests\Common\System;

use App\Http\Requests\BaseRequest;

class PlaceSearchRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'search_text' => 'required',
            'session_token' => 'nullable|string|max:128',
        ];
    }

    public function searchText(): string
    {
        return (string) $this->input('search_text');
    }

    public function sessionToken(): ?string
    {
        $token = $this->input('session_token');

        return is_string($token) && $token !== '' ? $token : null;
    }
}
