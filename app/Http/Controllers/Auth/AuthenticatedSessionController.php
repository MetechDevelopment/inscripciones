<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\InternalOtp;
use App\Services\WebSession;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;

class AuthenticatedSessionController extends Controller
{
    public function __construct(private WebSession $webSession) {}

    /**
     * Display the login view.
     */
    public function create(): Factory|View
    {
        return view('auth.login');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request, InternalOtp $otp): RedirectResponse
    {
        $otp->start($request);

        return to_route('login.code');
    }

    /**
     * Destroy an authenticated session.
     *
     * @return RedirectResponse
     */
    public function destroy(Request $request): Redirector|RedirectResponse
    {
        $this->webSession->logout($request);

        return redirect('/');
    }
}
