<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TokenController extends Controller
{
    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request, User $user): RedirectResponse
    {
        $this->authorize('manageTokens', $user);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $token = $user->createToken($validated['name'])->plainTextToken;

        session()->flash('token', $token);

        return to_route('users.show', ['user' => $user]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(User $user, int $id): RedirectResponse
    {
        $this->authorize('manageTokens', $user);

        $token = $user->tokens()
            ->whereKey($id)
            ->firstOrFail();

        $token->delete();

        return to_route('users.show', $user);
    }
}
