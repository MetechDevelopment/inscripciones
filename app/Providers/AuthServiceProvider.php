<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\User;
use App\Policies\UserPolicy;
use App\Services\SessionOnlyGuard;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Session\Session;
use Illuminate\Cookie\CookieJar;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Auth;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        User::class => UserPolicy::class,
    ];

    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        $this->registerPolicies();

        Auth::extend('session-only', function (Application $app, string $name, array $config): SessionOnlyGuard {
            $guard = new SessionOnlyGuard(
                $name,
                Auth::createUserProvider($config['provider']),
                $app->make(Session::class),
                rehashOnLogin: $app->make(Repository::class)->get('hashing.rehash_on_login', true),
                timeboxDuration: $app->make(Repository::class)->get('auth.timebox_duration', 200000),
                hashKey: $app->make(Repository::class)->get('app.key'),
            );

            $guard->setCookieJar($app->make(CookieJar::class));
            $guard->setDispatcher($app->make(Dispatcher::class));
            $guard->setRequest($app->refresh('request', $guard, 'setRequest'));

            return $guard;
        });
    }
}
