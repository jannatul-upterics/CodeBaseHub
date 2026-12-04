<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WebsiteDatabaseConnection;

class WebsiteDatabaseConnectionPolicy
{
    /**
     * Determine whether the user can view the database connection.
     */
    public function view(User $user, WebsiteDatabaseConnection $connection): bool
    {
        return true;
    }

    /**
     * Determine whether the user can update the database connection.
     */
    public function update(User $user, WebsiteDatabaseConnection $connection): bool
    {
        return true;
    }

    /**
     * Determine whether the user can test the database connection.
     */
    public function test(User $user, WebsiteDatabaseConnection $connection): bool
    {
        return true;
    }

    /**
     * Determine whether the user can rotate credentials for the database connection.
     */
    public function rotate(User $user, WebsiteDatabaseConnection $connection): bool
    {
        return true;
    }
}
