<?php

namespace App\Http\Requests;

use App\Support\Status;
use Illuminate\Validation\Rule;

class BillRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'paymentMethod' => ['required', Rule::in(Status::PAYMENT_METHODS)],
        ];
    }
}
