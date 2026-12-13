<?php

namespace App\Http\Requests\Api;

use App\Rules\ProductNotEnded;
use Illuminate\Foundation\Http\FormRequest;

class RegistrationRequest extends FormRequest
{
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
            'products.*' => ['bail', 'required', 'integer', 'exists:products,id', new ProductNotEnded],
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
            'products.*.exists' => 'El producto seleccionado no existe.',
        ];
    }
}
