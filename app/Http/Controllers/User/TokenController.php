<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;

class TokenController extends Controller
{
    /**
     * Store a newly created resource in storage.
     *
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request, User $user)
    {
        $this->authorize('manageTokens', $user);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $token = $user->createToken($validated['name'])->plainTextToken;

        session()->flash('token', $token);

        return redirect()->route('users.show', ['user' => $user]);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @return \Illuminate\Http\Response
     */
    public function destroy(User $user, int $id)
    {
        $this->authorize('manageTokens', $user);

        $token = $user->tokens()
            ->where('id', $id)
            ->first();

        $token->delete();

        return redirect()->route('users.show', $user);
    }
}
