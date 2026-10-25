<?php

namespace App\Http\Requests;

class AvailabilityRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'isAvailable' => ['required', 'boolean'],
        ];
    }
}
