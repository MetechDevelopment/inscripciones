<?php

namespace App\Http\Requests\Api;

use App\Models\Campaign;
use App\Services\RequestOrigin;
use Illuminate\Foundation\Http\FormRequest;

class RegistrationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $token = $this->bearerToken();
        abort_if($token === null || $token === '', 401);
        abort_unless(Campaign::query()->where('registration_token_hash', hash('sha256', $token))->exists(), 401);

        return trim((string) $this->userAgent()) !== ''
            && RequestOrigin::fromUrl($this->header('Referer')) !== null;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email'],
            'tax_id' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:255'],
            'company' => ['nullable', 'string', 'max:255'],
            'position' => ['nullable', 'string', 'max:255'],
            'advertising' => ['nullable', 'boolean'],
            'data' => ['nullable', 'array'],
            'products' => ['required', 'array', 'min:1'],
            'products.*' => ['bail', 'required', 'ulid'],
            'promo' => ['nullable', 'string'],
            'type' => ['nullable', 'string', 'max:255'],
            'metadata' => ['nullable', 'array'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'El nombre es obligatorio para registrar al usuario.',
            'last_name.required' => 'Los apellidos son obligatorios para registrar al usuario.',
            'email.required' => 'El email es obligatorio para registrar al usuario.',
            'products.required' => 'Debes indicar al menos un producto.',
            'products.min' => 'Debes indicar al menos un producto.',
            'products.*.ulid' => 'El identificador de producto debe ser un ULID válido.',
        ];
    }
}
