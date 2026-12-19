<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Invoice;
use App\Models\User;

final class InvoicePolicy extends TenantResourcePolicy
{
    /** Send, void, record payments, issue credit notes. */
    public function transact(User $user, Invoice $invoice): bool
    {
        return $this->update($user, $invoice);
    }
}
