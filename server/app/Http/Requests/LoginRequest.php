<?php

namespace App\Http\Requests;

class LoginRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:120'],
            'password' => ['required', 'string', 'max:200'],
        ];
    }
}
