<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class JornadaCfController extends Controller
{
    public function streaming(Request $request): Response|JsonResponse
    {
        $user = auth()->user();

        $products = [19, 21];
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

        return response([
            'streaming' => '<iframe width="560" height="315" src="https://www.youtube.com/embed/AhxkIgbnkJ8" title="YouTube video player" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen></iframe>',
        ]);
    }
}
