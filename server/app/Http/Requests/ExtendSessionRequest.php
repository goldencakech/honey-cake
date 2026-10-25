<?php

namespace App\Http\Requests;

class ExtendSessionRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'hours' => ['sometimes', 'integer', 'min:1', 'max:8'],
        ];
    }
}
