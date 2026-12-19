<?php

declare(strict_types=1);

namespace App\Enums;

enum Role: string
{
    /** Everything, including deleting records and organisation settings. */
    case Owner = 'owner';
    /** Day-to-day billing: customers, products, invoices, payments, credit notes. */
    case Accountant = 'accountant';
    /** Read-only. */
    case Viewer = 'viewer';

    public function canManageBilling(): bool
    {
        return $this === self::Owner || $this === self::Accountant;
    }

    public function isOwner(): bool
    {
        return $this === self::Owner;
    }
}
