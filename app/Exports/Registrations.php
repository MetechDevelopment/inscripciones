<?php

namespace App\Exports;

use App\Models\Registration;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;

class Registrations implements FromArray, WithHeadings
{
    /** @var Collection<int, Registration> */
    protected Collection $registrations;

    /**
     * @param  Collection<int, Registration>  $registrations
     */
    public function __construct(Collection $registrations)
    {
        $this->registrations = $registrations;
    }

    public function array(): array
    {
        $export = [];

        foreach ($this->registrations as $registration) {
            $data = [
                'status' => $registration->status,
                'fecha' => $registration->checkout->paid_at === null ? $registration->created_at->translatedFormat('d M Y H:i') : Date::parse($registration->checkout->paid_at)->translatedFormat('d M Y H:i'),
                'nombre' => $registration->user->full_name,
                'empresa' => $registration->user->company,
                'cargo' => $registration->user->position,
                'email' => $registration->user->email,
                'tlf' => $registration->user->phone,
                'type' => $registration->type,
                'advertising' => $registration->user->advertising ? 'si' : 'no',
            ];

            $metadata = [];

            if (is_array($registration->metadata) && $registration->metadata !== []) {
                foreach ($registration->metadata as $key => $value) {
                    // si $value es un array, se convierte a string, puede ser un array multidimensional
                    if (is_array($value)) {
                        $string = '';
                        foreach ($value as $v) {
                            if (is_array($v)) {
                                foreach ($v as $key2 => $v2) {
                                    $string .= $key2.': '.$v2."\n";
                                }
                            } else {
                                $string .= $v."\n";
                            }
                        }
                    } else {
                        $string = $value;
                    }

                    $metadata[$key] = $string;
                }
            }

            $export[] = [...$data, ...$metadata];
        }

        return $export;
    }

    public function headings(): array
    {
        $moreHeaders = [];
        foreach ($this->registrations as $registration) {
            if (is_array($registration->metadata) && $registration->metadata !== []) {
                $metadata = $registration->metadata;
                unset($metadata['name'], $metadata['email'], $metadata['phone'], $metadata['company'], $metadata['position'], $metadata['last_name']);

                $moreHeaders = array_merge($moreHeaders, array_keys($metadata));
            }
        }

        $moreHeaders = array_unique($moreHeaders);

        $headers = ['status', 'fecha', 'nombre', 'empresa', 'cargo', 'email', 'tlf', 'type', 'publicidad'];

        return array_unique(array_merge($headers, $moreHeaders));
    }
}
