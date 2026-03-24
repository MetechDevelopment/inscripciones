<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\TrackitRegistrationRequest;
use App\Http\Resources\RegistrationResource;
use App\Models\User;
use App\Services\OnsiteRegistrationService;

class TrackitRegistrationController extends Controller
{
    public function __construct(private OnsiteRegistrationService $onsiteRegistrationService)
    {
    }

    public function store(TrackitRegistrationRequest $request)
    {
        $user = User::findOrFail($request->integer('user_id'));

        $registrations = $this->onsiteRegistrationService->create(
            $user,
            $request->input('products', []),
            $request->input('metadata', []),
            $request->input('type', 'asistente')
        );

        $registrationResources = RegistrationResource::collection($registrations)->resolve();
        $firstRegistration = $registrations->first();

        return response()->json([
            'registration' => $firstRegistration ? (new RegistrationResource($firstRegistration))->resolve() : null,
            'registrations' => $registrationResources,
            'user' => $firstRegistration ? $registrationResources[0]['user'] : null,
            'product' => $firstRegistration ? $registrationResources[0]['product'] : null,
            'unique_id' => $firstRegistration?->unique_id,
            'unique_ids' => $registrations->pluck('unique_id')->values(),
            'final_status' => $firstRegistration?->status,
        ], 201);
    }
}
