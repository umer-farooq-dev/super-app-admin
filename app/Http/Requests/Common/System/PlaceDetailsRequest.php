<?php

namespace App\Http\Requests\Common\System;

use App\Http\Requests\BaseRequest;

class PlaceDetailsRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'placeid' => 'required',
            'session_token' => 'nullable|string|max:128',
        ];
    }

    public function placeId(): string
    {
        return (string) $this->input('placeid');
    }

    public function sessionToken(): ?string
    {
        $token = $this->input('session_token');

        return is_string($token) && $token !== '' ? $token : null;
    }
}
