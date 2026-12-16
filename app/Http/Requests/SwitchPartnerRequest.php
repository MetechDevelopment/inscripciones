<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\User;
use App\Services\PartnerAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Stringable;

class SwitchPartnerRequest extends FormRequest
{
    /** @var list<string> */
    private array $availablePartners = [];

    public function authorize(PartnerAccess $access): bool
    {
        $user = $this->user('web');

        if (! $user instanceof User) {
            return false;
        }

        $this->availablePartners = array_keys($access->entries($this));

        return $this->availablePartners !== [];
    }

    /** @return array<string, list<string|\Illuminate\Contracts\Validation\Rule|Stringable>> */
    public function rules(): array
    {
        return [
            'destination' => ['required', 'string', Rule::in($this->availablePartners)],
        ];
    }

    public function messages(): array
    {
        return [
            'destination.required' => 'Selecciona una cabecera.',
            'destination.string' => 'La cabecera no es válida.',
            'destination.in' => 'La cabecera no está disponible.',
        ];
    }
}
