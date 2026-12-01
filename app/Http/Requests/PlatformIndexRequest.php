<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PlatformIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPlatformAccess() ?? false;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:160'],
            'sort' => ['nullable', Rule::in(['newest', 'oldest'])],
        ];
    }
}
