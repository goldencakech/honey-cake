<?php

namespace App\Http\Requests;

use App\Support\AuthContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Dasar FormRequest API: menolak field tingkat atas yang tidak dikenal.
 */
abstract class ApiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function auth(): AuthContext
    {
        return $this->attributes->get('auth');
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $allowed = array_unique(array_map(
                fn ($key) => explode('.', $key)[0],
                array_keys($this->rules()),
            ));

            foreach (array_keys($this->json()->all() ?: $this->request->all()) as $key) {
                if (! in_array($key, $allowed, true)) {
                    $validator->errors()->add($key, "Field {$key} tidak dikenal.");
                }
            }
        }];
    }
}
