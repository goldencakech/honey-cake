<?php

namespace App\Http\Requests;

use App\Support\Status;
use Illuminate\Validation\Rule;

/** Pesanan baru dari kasir: bungkus (TAKEAWAY) atau aplikasi online (ONLINE). */
class CashierOrderRequest extends ApiRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('externalOrderId'))) {
            $this->merge(['externalOrderId' => trim($this->input('externalOrderId'))]);
        }
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in([Status::CHANNEL_TAKEAWAY, Status::CHANNEL_ONLINE])],
            'customerName' => ['sometimes', 'nullable', 'string', 'max:60'],
            'platform' => ['required_if:type,ONLINE', 'prohibited_unless:type,ONLINE', 'nullable', Rule::in(Status::PLATFORMS)],
            'externalOrderId' => ['required_if:type,ONLINE', 'prohibited_unless:type,ONLINE', 'nullable', 'string', 'regex:/^[A-Za-z0-9_.:#\/-]{1,120}$/'],
            'commission' => ['sometimes', 'prohibited_unless:type,ONLINE', 'nullable', 'integer', 'between:0,1000000000'],
            'shiftId' => ['sometimes', 'nullable', 'string', 'max:64'],
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.menuId' => ['required', 'string', 'max:64'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'items.*.notes' => ['sometimes', 'nullable', 'string', 'max:200'],
            'items.*.variants' => ['sometimes', 'array', 'max:5'],
            'items.*.variants.*.name' => ['required', 'string', 'max:40'],
            'items.*.variants.*.label' => ['required', 'string', 'max:40'],
        ];
    }

    public function messages(): array
    {
        return [
            'platform.required_if' => 'Pilih platform pesanan online.',
            'externalOrderId.required_if' => 'ID pesanan dari aplikasi wajib diisi.',
            'externalOrderId.regex' => 'ID pesanan hanya boleh huruf, angka, dan tanda - _ . : # /',
        ];
    }
}
