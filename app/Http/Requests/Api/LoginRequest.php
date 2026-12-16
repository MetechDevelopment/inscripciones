<?php

namespace App\Http\Requests\Api;

use App\Services\RequestOrigin;
use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    private const array ALLOWED_ORIGINS = [
        'https://trackit.expomark.es:443',
        'https://trackit.metech.es:443',
        'https://trackit-2.pages.dev:443',
        'https://trackit-unified.metech.workers.dev:443',
    ];

    public function authorize(): bool
    {
        return trim((string) $this->userAgent()) !== ''
            && in_array(RequestOrigin::fromUrl($this->header('Referer')), self::ALLOWED_ORIGINS, true);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.required' => 'El email es obligatorio para iniciar sesión.',
            'email.email' => 'El email debe ser válido.',
            'password.required' => 'La contraseña es obligatoria para iniciar sesión.',
            'password.string' => 'La contraseña debe ser texto.',
        ];
    }
}
