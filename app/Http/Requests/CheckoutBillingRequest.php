<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Address;
use App\Models\Checkout;
use App\Rules\Cif;
use App\Rules\Nie;
use App\Rules\Nif;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CheckoutBillingRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        if ($this->has('address_id')) {
            $checkout = $this->route('checkout');
            abort_unless($checkout instanceof Checkout, 404);

            return [
                'address_id' => ['required', 'ulid', Rule::exists(Address::class, 'public_id')->where('user_id', $checkout->user_id)],
            ];
        }

        $taxId = match ($this->input('tax_type')) {
            'NIF' => ['alpha_num', 'required', 'size:9', 'regex:/(\d{8}[TRWAGMYFPDXBNJZSQVHLCKE]{1})/', new Nif],
            'NIE' => ['alpha_num', 'required', 'size:9', 'regex:/([XYZ]\d{7,8}[A-Z])/', new Nie],
            'CIF' => ['alpha_num', 'required', 'size:9', 'regex:/([ABCDEFGHJKLMNPQRSUVW])(\d{7})([0-9A-J])/', new Cif],
            'Pasaporte' => ['alpha_num', 'required', 'min:6', 'max:12'],
            default => ['required'],
        };

        return [
            'name' => ['required', 'string', 'max:255'],
            'tax_type' => ['required', Rule::in(['CIF', 'NIF', 'NIE', 'Pasaporte', 'Extranjero'])],
            'tax_id' => $taxId,
            'street' => ['required'],
            'street_number' => ['required'],
            'zip' => ['required'],
            'city' => ['required'],
            'country' => ['required', 'string', 'max:2'],
            'state' => ['required', 'string'],
            'ofcont' => ['nullable', 'string'],
            'gestor' => ['nullable', 'string'],
            'untram' => ['nullable', 'string'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'address_id.required' => 'Selecciona una dirección de facturación.',
            'address_id.ulid' => 'La dirección de facturación no es válida.',
            'address_id.exists' => 'La dirección no está disponible para esta compra.',
            'tax_type.in' => 'Selecciona un tipo de documento válido.',
        ];
    }
}
