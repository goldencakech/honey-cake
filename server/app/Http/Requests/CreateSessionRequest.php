<?php

namespace App\Http\Requests;

class CreateSessionRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'requiresFirstOrderApproval' => ['sometimes', 'boolean'],
        ];
    }
}
