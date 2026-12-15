<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return in_array($actor->role, ['admin', 'superadmin', 'financial'], true);
    }

    public function view(User $actor, User $user): bool
    {
        return $actor->role === 'superadmin'
            || ($actor->role === 'admin' && $user->role !== 'staff')
            || ($actor->role === 'financial' && $user->role === 'customer');
    }

    public function create(User $actor): bool
    {
        return in_array($actor->role, ['admin', 'superadmin'], true);
    }

    public function update(User $actor, User $user): bool
    {
        return $this->view($actor, $user);
    }

    public function delete(User $actor, User $user): bool
    {
        return $actor->role === 'superadmin'
            || ($actor->role === 'admin' && $user->role !== 'staff');
    }

    public function updatePassword(User $actor, User $user): bool
    {
        return $actor->role === 'superadmin'
            && ! $actor->is($user)
            && $user->role !== 'customer';
    }

    public function manageTokens(User $actor, User $user): bool
    {
        return $user->role !== 'customer'
            && ($actor->role === 'superadmin' || ($actor->is($user) && $actor->role !== 'staff'));
    }
}
