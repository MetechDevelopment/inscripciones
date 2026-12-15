<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\VerifyOneTimePasswordRequest;
use App\Models\InternalOneTimePassword;
use App\Services\InternalOtp;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class OneTimePasswordController extends Controller
{
    public function __construct(private InternalOtp $otp) {}

    public function show(Request $request): View|RedirectResponse
    {
        return $this->otp->pending($request) instanceof InternalOneTimePassword ? view('auth.one-time-password') : to_route('login');
    }

    public function verify(VerifyOneTimePasswordRequest $request): RedirectResponse
    {
        if (! $this->otp->verify($request, $request->validated('code'))) {
            throw ValidationException::withMessages(['code' => 'El código no es válido o ha caducado.']);
        }

        return to_route('dashboard');
    }

    public function resend(Request $request): RedirectResponse
    {
        $this->otp->resend($request);

        return to_route('login.code')->with('status', 'Te hemos enviado un nuevo código.');
    }
}
