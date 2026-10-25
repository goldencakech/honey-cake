<?php

namespace App\Http\Requests;

class PlaceOrderRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.menuId' => ['required', 'string', 'max:64'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'items.*.notes' => ['sometimes', 'nullable', 'string', 'max:200'],
            'items.*.variants' => ['sometimes', 'array', 'max:5'],
            'items.*.variants.*.name' => ['required', 'string', 'max:40'],
            'items.*.variants.*.label' => ['required', 'string', 'max:40'],
        ];
    }
}
