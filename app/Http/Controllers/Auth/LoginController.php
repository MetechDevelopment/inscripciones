<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Providers\RouteServiceProvider;
use App\Services\InternalOtp;
use App\Services\WebSession;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LoginController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Login Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles authenticating users for the application and
    | redirecting them to your home screen. The controller uses a trait
    | to conveniently provide its functionality to your applications.
    |
    */

    use AuthenticatesUsers;

    protected string $redirectTo = RouteServiceProvider::HOME;

    /**
     * Create a new controller instance.
     */
    public function __construct(private WebSession $webSession)
    {
        $this->middleware('guest')->except('logout');
    }

    public function login(LoginRequest $request, InternalOtp $otp): RedirectResponse
    {
        $otp->start($request);

        return to_route('login.code');
    }

    public function logout(Request $request): JsonResponse|RedirectResponse
    {
        $this->webSession->logout($request);

        return $request->wantsJson() ? response()->json([], 204) : redirect('/');
    }
}
