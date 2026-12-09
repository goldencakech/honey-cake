<?php

namespace App\Http\Requests;

use App\Support\Status;
use Illuminate\Validation\Rule;

class CloseSessionRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'paymentMethod' => ['sometimes', Rule::in(Status::CASHIER_PAYMENT_METHODS)],
            'shiftId' => ['sometimes', 'string', 'max:64'],
            'expectedTotal' => ['sometimes', 'integer', 'min:0'],
        ];
    }
}
