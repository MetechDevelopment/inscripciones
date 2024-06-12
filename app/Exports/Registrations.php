<?php

namespace App\Exports;

use Illuminate\Database\Eloquent\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;

class Registrations implements FromArray, WithHeadings
{
    protected Collection $registrations;

    public function __construct(Collection $registrations)
    {
        $this->registrations = $registrations;
    }

    public function array(): array
    {
        $export = [];

        foreach ($this->registrations as $registration) {
            if (! empty($registration->metadata['metadata'])) {
                $metadata = json_decode($registration->metadata['metadata'], true);
            }

            $export[] = [
                'status' => $registration->status,
                'fecha' => ! empty($registration->checkout->paid_at) ? $registration->checkout->paid_at->translatedFormat('d M Y H:i') : $registration->created_at->translatedFormat('d M Y H:i'),
                'nombre' => $registration->user->full_name,
                'empresa' => $registration->user->company,
                'cargo' => $registration->user->position,
                'email' => $registration->user->email,
                'tlf' => $registration->user->phone,
                'type' => $registration->type,
                ...$metadata,
            ];
        }

        return $export;
    }

    public function headings(): array
    {
        return ['status', 'fecha', 'nombre', 'empresa', 'cargo', 'email', 'tlf'];
    }
}
