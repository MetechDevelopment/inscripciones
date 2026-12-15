<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\WebSession;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class PasswordController extends Controller
{
    public function edit(): Factory|View
    {
        return view('auth.change-password');
    }

    public function update(Request $request, WebSession $webSession): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'max:255', 'confirmed'],
        ]);

        $user = $request->user();
        $attributes = [
            'password' => Hash::make($request->password),
            'remember_token' => Str::random(60),
        ];

        $user->getConnection()->transaction(function () use ($user, $attributes): void {
            if ($user->forceFill($attributes)->save()) {
                $user->tokens()->delete();
            }
        });

        $webSession->closeLocal($request);

        return to_route('login')->with('status', 'Contraseña actualizada.');
    }
}
