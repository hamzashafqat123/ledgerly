<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Shared rules for organisation-owned records:
 *   viewer     -> read
 *   accountant -> read + create + update
 *   owner      -> everything, including delete
 *
 * The organisation check is a second line of defence; the global scope already
 * hides other tenants' rows (and returns 404 before a policy is ever reached).
 */
abstract class TenantResourcePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Model $model): bool
    {
        return $this->sameTenant($user, $model);
    }

    public function create(User $user): bool
    {
        return $user->canManageBilling();
    }

    public function update(User $user, Model $model): bool
    {
        return $this->sameTenant($user, $model) && $user->canManageBilling();
    }

    public function delete(User $user, Model $model): bool
    {
        return $this->sameTenant($user, $model) && $user->isOwner();
    }

    protected function sameTenant(User $user, Model $model): bool
    {
        return (int) $model->getAttribute('organisation_id') === $user->organisation_id;
    }
}
