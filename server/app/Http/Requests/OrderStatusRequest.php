<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class OrderStatusRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(['PREPARING', 'READY', 'DELIVERED'])],
        ];
    }
}
