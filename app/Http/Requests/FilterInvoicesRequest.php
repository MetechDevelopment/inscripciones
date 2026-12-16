<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class FilterInvoicesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role, ['admin', 'financial', 'superadmin'], true);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['campaign' => ['nullable', 'integer', 'min:0']];
    }

    public function messages(): array
    {
        return [
            'campaign.integer' => 'La campaña debe ser un identificador válido.',
            'campaign.min' => 'La campaña debe ser un identificador válido.',
        ];
    }
}
