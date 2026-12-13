<?php

namespace App\Http\Requests\Api;

use App\Models\Product;
use App\Rules\ProductNotEnded;
use App\Services\RequestOrigin;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class RegistrationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return trim((string) $this->userAgent()) !== ''
            && RequestOrigin::fromUrl($this->header('Referer')) !== null;
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $origin = RequestOrigin::fromUrl($this->header('Referer'));
            $products = Product::query()->whereIn('id', $validator->validated()['products'])->get();

            foreach ($products as $product) {
                abort_if(RequestOrigin::fromUrl($product->url) !== $origin, 403);
            }
        });
    }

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
