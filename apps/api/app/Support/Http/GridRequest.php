<?php

namespace App\Support\Http;

use Illuminate\Foundation\Http\FormRequest;

abstract class GridRequest extends FormRequest
{
    public function authorize(): bool
    {
        return false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['page' => ['sometimes', 'integer', 'min:1', 'max:1000'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']];
    }
    // Concrete requests must authorize the resource and whitelist sorting and filters.
}
