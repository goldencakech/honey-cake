<?php

namespace App\Http\Requests;

use App\Support\Status;
use Illuminate\Validation\Rule;

class UserUpdateRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'min:2', 'max:80'],
            'email' => ['sometimes', 'string', 'email', 'max:120'],
            'role' => ['sometimes', 'nullable', Rule::in(Status::ROLES)],
            'isActive' => ['sometimes', 'boolean'],
        ];
    }
}
