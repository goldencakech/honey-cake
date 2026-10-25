<?php

namespace App\Http\Requests;

class CategoryRequest extends ApiRequest
{
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'min:2', 'max:60'],
            'sortOrder' => ['sometimes', 'integer', 'min:0', 'max:999'],
        ];
    }
}
