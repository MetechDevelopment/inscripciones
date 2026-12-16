<?php

declare(strict_types=1);

namespace Tests;

use App\Models\User;
use App\Notifications\InternalLoginCode;
use App\Services\WebSession;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Spatie\Multitenancy\Models\Tenant;
use Symfony\Component\HttpFoundation\Response;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    /**
     * @param  array<string, mixed>  $extra
     * @return TestResponse<Response>
     */
    protected function loginWithCode(User $user, string $password = 'password', array $extra = [], string $uri = '/login'): TestResponse
    {
        Notification::fake();
        $response = $this->post($uri, ['email' => $user->email, 'password' => $password] + $extra)
            ->assertRedirect('/login/code');
        $this->assertGuest();
        $this->withCookie(session()->getName(), $response->getCookie(session()->getName())->getValue());
        $code = Notification::sent($user, InternalLoginCode::class)->last()->code;
        $response = $this->post('/login/code', ['code' => $code]);
        $this->withCookie(session()->getName(), $response->getCookie(session()->getName())->getValue());

        return $response;
    }

    protected function actingAsWebUser(User $user): static
    {
        Auth::shouldUse('web');

        return $this->withSession([
            Auth::getName() => $user->getKey(),
            WebSession::MARKER => [
                'tenant' => Tenant::current()?->getKey(),
                'user' => $user->getKey(),
                'version' => $user->auth_version,
            ],
        ]);
    }
}
