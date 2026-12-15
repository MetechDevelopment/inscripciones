<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\Models\Campaign;
use Illuminate\Foundation\Http\FormRequest;

class ProductIndexRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $campaign = $this->input('campaign_id');
        if (is_string($campaign)) {
            $this->merge(['campaign_id' => strtolower($campaign)]);
        }
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'campaign_id' => ['bail', 'nullable', 'ulid', 'exists:'.Campaign::class.',public_id'],
            'mode' => ['nullable', 'in:online,presencial'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'campaign_id.ulid' => 'El identificador de campaña debe ser un ULID válido.',
            'campaign_id.exists' => 'La campaña seleccionada no existe.',
        ];
    }
}
