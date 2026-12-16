<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class VerifyOneTimePasswordRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['code' => ['required', 'string', 'regex:/^[0-9]{6}$/']];
    }

    public function messages(): array
    {
        return [
            'code.required' => 'Introduce el código recibido por email.',
            'code.string' => 'Introduce un código de 6 dígitos.',
            'code.regex' => 'Introduce un código de 6 dígitos.',
        ];
    }
}
