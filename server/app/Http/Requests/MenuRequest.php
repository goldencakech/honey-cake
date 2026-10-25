<?php

namespace App\Http\Requests;

class MenuRequest extends ApiRequest
{
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'min:2', 'max:100'],
            'categoryId' => [$required, 'string', 'max:64'],
            'price' => [$required, 'integer', 'min:0', 'max:10000000'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'imageUrl' => ['sometimes', 'nullable', 'url:https,http', 'max:500'],
            'isAvailable' => ['sometimes', 'boolean'],
            'variants' => ['sometimes', 'array', 'max:5'],
            'variants.*.name' => ['required', 'string', 'max:40', 'distinct'],
            'variants.*.options' => ['required', 'array', 'min:1', 'max:10'],
            'variants.*.options.*.label' => ['required', 'string', 'max:40'],
            'variants.*.options.*.extraPrice' => ['required', 'integer', 'min:0', 'max:1000000'],
        ];
    }
}
