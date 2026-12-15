<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Campaign;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CampaignPageRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['c' => ['required', 'ulid', Rule::exists(Campaign::class, 'public_id')]];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['c.required' => 'Indica la campaña.', 'c.ulid' => 'El identificador de campaña no es válido.', 'c.exists' => 'La campaña no existe.'];
    }
}
