<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;

class Cif implements Rule
{
    /**
     * Create a new rule instance.
     */
    public function __construct()
    {
        //
    }

    /**
     * Determine if the validation rule passes.
     *
     * @param  string  $attribute
     * @param  mixed  $value
     * @return bool
     */
    public function passes($attribute, $value)
    {
        $cif = strtoupper($value);

        $cif_codes = 'JABCDEFGHI';

        if (ctype_alnum($cif) && strlen($cif) === 9 && preg_match('/([ABCDEFGHJKLMNPQRSUVW])(\d{7})([0-9A-J])/', $cif)) {
            $sum = (string) $this->getCifSum($cif);
            $n = (10 - (int) substr($sum, -1)) % 10;
            if (preg_match('/^[ABCDEFGHJNPQRSUVW]{1}/', $cif)) {
                if (in_array($cif[0], ['A', 'B', 'E', 'H'], true)) {
                    // Numerico
                    return $cif[8] == $n;
                }

                if (in_array($cif[0], ['K', 'P', 'Q', 'S'], true)) {
                    // Letras
                    return $cif[8] == $cif_codes[$n];
                }

                if (is_numeric($cif[8])) {
                    // Alfanumérico
                    return $cif[8] == $n;
                }

                return $cif[8] == $cif_codes[$n];
            }
        }

        return false;
    }

    private function getCifSum(string $cif): int
    {
        $sum = (int) $cif[2] + (int) $cif[4] + (int) $cif[6];

        for ($i = 1; $i < 8; $i += 2) {
            $tmp = (string) (2 * (int) $cif[$i]);

            $tmp = (int) $tmp[0] + ((strlen($tmp) === 2) ? (int) $tmp[1] : 0);

            $sum += $tmp;
        }

        return $sum;
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message()
    {
        return 'Documento de identidad no válido';
    }
}
