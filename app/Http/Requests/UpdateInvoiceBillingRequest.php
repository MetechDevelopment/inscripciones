<?php

namespace App\Http\Requests;

use App\Rules\Cif;
use App\Rules\Nie;
use App\Rules\Nif;
use Illuminate\Foundation\Http\FormRequest;

class UpdateInvoiceBillingRequest extends FormRequest
{
    /**
     * Authorization relies on the route middleware (auth, admin).
     */
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        switch ($this->input('tax_type')) {
            case 'NIF':
                $taxId = ['alpha_num', 'required', 'size:9', 'regex:/(\d{8}[TRWAGMYFPDXBNJZSQVHLCKE]{1})/', new Nif()];
                break;
            case 'NIE':
                $taxId = ['alpha_num', 'required', 'size:9', 'regex:/([XYZ]\d{7,8}[A-Z])/', new Nie()];
                break;
            case 'CIF':
                $taxId = ['alpha_num', 'required', 'size:9', 'regex:/([ABCDEFGHJKLMNPQRSUVW])(\d{7})([0-9A-J])/', new Cif()];
                break;
            case 'Pasaporte':
                $taxId = ['alpha_num', 'required', 'min:6', 'max:12'];
                break;
            default:
                $taxId = ['required'];
                break;
        }

        return [
            'name' => 'required|max:255',
            'tax_type' => 'required|in:CIF,NIF,NIE,Pasaporte,Extranjero',
            'tax_id' => $taxId,
            'street' => 'required',
            'street_number' => 'required',
            'zip' => 'required',
            'city' => 'required',
            'country' => 'required|string|max:2',
            'state' => 'required|string',
            'ofcont' => 'nullable|string',
            'gestor' => 'nullable|string',
            'untram' => 'nullable|string',
        ];
    }
}
