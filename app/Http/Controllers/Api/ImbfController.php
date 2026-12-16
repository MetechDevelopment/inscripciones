<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ImbfController extends Controller
{
    /** @return array{streaming: string}|JsonResponse */
    public function streaming(Request $request): array|JsonResponse
    {
        $user = auth()->user();

        $products = [17, 18];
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

        return [
            'streaming' => '2114368',
        ];
    }
}
