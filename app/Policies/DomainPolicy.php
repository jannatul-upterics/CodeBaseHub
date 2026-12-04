<?php

namespace App\Policies;

use App\Models\Domain;
use App\Models\User;

class DomainPolicy
{
    /**
     * Determine whether the user can view any domains.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can view the domain.
     */
    public function view(User $user, Domain $domain): bool
    {
        return true;
    }

    /**
     * Determine whether the user can create domains.
     */
    public function create(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can update the domain.
     */
    public function update(User $user, Domain $domain): bool
    {
        return true;
    }

    /**
     * Determine whether the user can delete the domain.
     */
    public function delete(User $user, Domain $domain): bool
    {
        return true;
    }

    /**
     * Determine whether the user can trigger DNS and SSL verification for the domain.
     */
    public function verify(User $user, Domain $domain): bool
    {
        return true;
    }

    /**
     * Determine whether the user can force-verify a domain bypassing DNS checks.
     */
    public function forceVerify(User $user, Domain $domain): bool
    {
        return true;
    }
}
