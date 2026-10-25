<?php

namespace App\Http\Requests;

class EnterSessionRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'min:20', 'max:100', 'regex:/^[A-Za-z0-9_-]+$/'],
        ];
    }
}
