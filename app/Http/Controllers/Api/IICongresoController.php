<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IICongresoController extends Controller
{
    /** @return array{congreso: string, meditacion: string, health: string, alimentos: string, piel: string}|JsonResponse */
    public function streaming(Request $request): array|JsonResponse
    {
        $user = auth()->user();

        $products = [7, 9];
        $paid = false;

        foreach ($user->registrations as $registration) {
            if ($registration->status !== 'paid') {
                continue;
            }

            if (! in_array($registration->product_id, $products, true)) {
                continue;
            }

            $paid = true;
        }

        if (! $paid) {
            return response()->json(['error' => 'Unauthenticated.'], 401);
        }

        return $this->getStream();
    }

    /** @return array{congreso: string, meditacion: string, health: string, alimentos: string, piel: string} */
    private function getStream(): array
    {
        return [
            'congreso' => 'aq2wZvM3_H0',
            'meditacion' => 'DWJwhJX5b3E',
            'health' => 'wrjvdzLoV1E',
            'alimentos' => 'OtAndny1ias',
            'piel' => 'aIL_hnux28k',
        ];
    }
}
