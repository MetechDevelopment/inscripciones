<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Campaign;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Stringable;

class SaveProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role, ['admin', 'financial', 'superadmin'], true);
    }

    /** @return array<string, list<string|\Illuminate\Contracts\Validation\Rule|Stringable>> */
    public function rules(): array
    {
        return [
            'product_id' => [$this->route('product') !== null ? 'exclude' : 'required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'status' => ['sometimes', 'required', Rule::in(['active', 'inactive'])],
            'url' => ['required', 'url:http,https', 'active_url'],
            'description' => ['nullable', 'string'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'mode' => ['required', Rule::in(['presencial', 'online'])],
            'place' => ['nullable', 'string', 'max:255'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
            'campaign_id' => ['required', 'integer', Rule::exists(Campaign::class, 'id')],
            'first_action' => ['nullable', Rule::in(['accept', 'pay'])],
            'max_quantity' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'product_id.required' => 'Introduce el identificador del producto.',
            'status.in' => 'Selecciona un estado de inscripción válido.',
            'status.required' => 'Selecciona el estado de inscripción.',
            'campaign_id.exists' => 'Selecciona una campaña disponible.',
            'end_date.after' => 'La fecha de fin debe ser posterior al inicio.',
            'max_quantity.min' => 'La cantidad máxima no puede ser negativa.',
            'first_action.in' => 'Selecciona una acción inicial válida.',
        ];
    }
}
