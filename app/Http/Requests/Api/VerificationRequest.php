<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\Models\Campaign;
use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;

class VerificationRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        foreach (['product_id', 'campaign_id'] as $field) {
            $value = $this->input($field);
            if (is_string($value)) {
                $this->merge([$field => strtolower($value)]);
            }
        }
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'product_id' => ['bail', 'required_without:campaign_id', 'ulid', 'exists:'.Product::class.',public_id'],
            'campaign_id' => ['bail', 'required_without:product_id', 'ulid', 'exists:'.Campaign::class.',public_id'],
            'allow-duplicates' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'product_id.ulid' => 'El identificador de producto debe ser un ULID válido.',
            'product_id.exists' => 'El producto seleccionado no existe.',
            'campaign_id.ulid' => 'El identificador de campaña debe ser un ULID válido.',
            'campaign_id.exists' => 'La campaña seleccionada no existe.',
        ];
    }
}
