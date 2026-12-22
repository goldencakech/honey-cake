<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rules\Password;

class ResetPasswordRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'password' => ['required', 'string', Password::min(8)->letters()->numbers()],
        ];
    }
}
