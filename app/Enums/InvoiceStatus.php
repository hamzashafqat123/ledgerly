<?php

declare(strict_types=1);

namespace App\Enums;

use App\Domain\Exceptions\IllegalStateTransition;

/**
 * Invoice lifecycle.
 *
 *   draft ──send──> sent ──payment──> partially_paid ──payment──> paid
 *     │               └──────────── payment (in full) ───────────────┘
 *     └──void──> void
 *
 * "overdue" is not stored: it is derived from due_date for open invoices.
 */
enum InvoiceStatus: string
{
    case Draft = 'draft';
    case Sent = 'sent';
    case PartiallyPaid = 'partially_paid';
    case Paid = 'paid';
    case Void = 'void';

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Sent, self::Void],
            self::Sent => [self::PartiallyPaid, self::Paid],
            self::PartiallyPaid => [self::Paid],
            self::Paid, self::Void => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }

    /** @throws IllegalStateTransition */
    public function assertCanTransitionTo(self $next): void
    {
        if (! $this->canTransitionTo($next)) {
            throw new IllegalStateTransition($this, $next);
        }
    }

    /** Open = issued and still awaiting money. */
    public function isOpen(): bool
    {
        return $this === self::Sent || $this === self::PartiallyPaid;
    }

    /** Only drafts may be edited; everything else changes through payments or credit notes. */
    public function isEditable(): bool
    {
        return $this === self::Draft;
    }

    public function label(): string
    {
        return ucfirst(str_replace('_', ' ', $this->value));
    }
}
