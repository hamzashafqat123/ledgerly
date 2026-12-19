<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Support\CurrentTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Every query on a tenant-owned model is limited to the current user's organisation.
 * Because route-model binding goes through this scope too, a record from another
 * organisation simply does not exist (404) rather than being forbidden (403).
 */
final class OrganisationScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $tenantId = CurrentTenant::id();

        if ($tenantId !== null) {
            $builder->where($model->qualifyColumn('organisation_id'), $tenantId);
        }
    }
}
