<?php

namespace App\Http\Requests;

class TableRequest extends ApiRequest
{
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'tableNumber' => [$required, 'integer', 'min:1', 'max:999'],
            'capacity' => [$required, 'integer', 'min:1', 'max:50'],
            'isActive' => ['sometimes', 'boolean'],
        ];
    }
}
