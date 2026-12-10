<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

class StatusController extends Controller
{
    public function update(User $user): RedirectResponse
    {
        $this->authorize('update', $user);

        $user->status = 'canapero';
        $user->save();

        return redirect()->back();
    }
}
