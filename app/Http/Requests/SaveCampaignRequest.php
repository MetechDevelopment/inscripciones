<?php

namespace App\Http\Requests;

use App\Models\Campaign;
use App\Models\Partner;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Stringable;

class SaveCampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role, ['admin', 'financial', 'superadmin'], true);
    }

    /** @return array<string, list<string|\Illuminate\Contracts\Validation\Rule|Stringable>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'folder' => ['required', 'string', 'max:255', 'regex:/^[a-zA-Z0-9_-]+$/'],
            'image' => [$this->route('campaign') !== null || $this->filled('source_campaign_id') ? 'nullable' : 'required', 'image', 'mimes:jpg,jpeg,png', 'max:1000'],
            'partner_id' => ['required', 'integer', Rule::exists(Partner::class, 'id')],
            'source_campaign_id' => ['nullable', 'integer', Rule::exists(Campaign::class, 'id')],
            'mailer' => ['required', 'string', Rule::in(array_keys(config('mail.mailers')))],
            'from_address' => ['required', 'email', 'max:255'],
            'from_name' => ['required', 'string', 'max:255'],
            'url' => ['required', 'url:http,https', 'max:255'],
            'short_name' => ['required', 'string', 'max:255'],
            'conditions' => ['required', 'string'],
            'legal' => ['required', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'folder.regex' => 'La carpeta solo puede contener letras, números, guiones y guiones bajos.',
            'image.required' => 'Selecciona una imagen para la campaña.',
            'image.max' => 'La imagen no puede superar 1000 KB.',
            'partner_id.exists' => 'Selecciona una cabecera disponible.',
            'source_campaign_id.exists' => 'La campaña de origen ya no está disponible.',
            'mailer.in' => 'Selecciona un servicio de correo configurado.',
        ];
    }
}
