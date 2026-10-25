<?php

namespace App\Http\Requests;

use App\Support\Status;
use Illuminate\Validation\Rule;

class CloseSessionRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'paymentMethod' => ['sometimes', Rule::in(Status::PAYMENT_METHODS)],
        ];
    }
}
