<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Resolves the organisation of the authenticated user.
 *
 * Returns null outside an authenticated request (console, seeders, queued jobs),
 * in which case tenant scoping is not applied and code must scope explicitly.
 */
final class CurrentTenant
{
    public static function id(): ?int
    {
        $user = Auth::user();

        return $user instanceof User ? $user->organisation_id : null;
    }
}
