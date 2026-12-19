<?php

declare(strict_types=1);

namespace App\Http\Requests\Concerns;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

trait TenantRules
{
    /** exists:table,id but only within the caller's organisation, so foreign IDs are "invalid", not leaked. */
    protected function existsInTenant(string $table): Exists
    {
        return Rule::exists($table, 'id')->where('organisation_id', $this->user()->organisation_id);
    }

    /** @return list<string> */
    protected function currencyRule(): array
    {
        return ['string', 'size:3', 'regex:/^[A-Za-z]{3}$/'];
    }
}
