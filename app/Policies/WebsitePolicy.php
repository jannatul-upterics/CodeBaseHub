<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Website;

class WebsitePolicy
{
    /**
     * Determine whether the user can view any websites.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can view the website.
     */
    public function view(User $user, Website $website): bool
    {
        return true;
    }

    /**
     * Determine whether the user can create websites.
     */
    public function create(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can update the website.
     */
    public function update(User $user, Website $website): bool
    {
        return true;
    }

    /**
     * Determine whether the user can delete the website.
     */
    public function delete(User $user, Website $website): bool
    {
        return true;
    }

    /**
     * Determine whether the user can view database connection details for the website.
     */
    public function viewDatabase(User $user, Website $website): bool
    {
        return true;
    }

    /**
     * Determine whether the user can update database credentials for the website.
     */
    public function updateDatabase(User $user, Website $website): bool
    {
        return true;
    }

    /**
     * Determine whether the user can test the database connection for the website.
     */
    public function testDatabase(User $user, Website $website): bool
    {
        return true;
    }

    /**
     * Determine whether the user can rotate database credentials for the website.
     */
    public function rotateDatabaseCredentials(User $user, Website $website): bool
    {
        return true;
    }

    /**
     * Determine whether the user can retry tenant database provisioning for the website.
     */
    public function retryProvisioning(User $user, Website $website): bool
    {
        return true;
    }
}
