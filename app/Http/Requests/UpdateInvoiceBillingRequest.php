<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Rules\Cif;
use App\Rules\Nie;
use App\Rules\Nif;
use Illuminate\Contracts\Validation\Rule;
use Illuminate\Foundation\Http\FormRequest;
use Stringable;

class UpdateInvoiceBillingRequest extends FormRequest
{
    /** @return array<string, list<string|Rule|Stringable>> */
    public function rules(): array
    {
        switch ($this->input('tax_type')) {
            case 'NIF':
                $taxId = ['alpha_num', 'required', 'size:9', 'regex:/(\d{8}[TRWAGMYFPDXBNJZSQVHLCKE]{1})/', new Nif];
                break;
            case 'NIE':
                $taxId = ['alpha_num', 'required', 'size:9', 'regex:/([XYZ]\d{7,8}[A-Z])/', new Nie];
                break;
            case 'CIF':
                $taxId = ['alpha_num', 'required', 'size:9', 'regex:/([ABCDEFGHJKLMNPQRSUVW])(\d{7})([0-9A-J])/', new Cif];
                break;
            case 'Pasaporte':
                $taxId = ['alpha_num', 'required', 'min:6', 'max:12'];
                break;
            default:
                $taxId = ['required'];
                break;
        }

        return [
            'name' => ['required', 'max:255'],
            'tax_type' => ['required', 'in:CIF,NIF,NIE,Pasaporte,Extranjero'],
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
}
