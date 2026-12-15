<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Auth\Recaller;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;

class SessionOnlyGuard extends SessionGuard
{
    public function login(Authenticatable $user, mixed $remember = false): void
    {
        parent::login($user);
    }

    protected function recaller(): ?Recaller
    {
        return null;
    }

    public function getName(): string
    {
        return 'login_'.$this->name.'_'.sha1(SessionGuard::class);
    }

    public function getRecallerName(): string
    {
        return 'remember_'.$this->name.'_'.sha1(SessionGuard::class);
    }
}
