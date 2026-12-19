<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

/**
 * A business rule was broken. Rendered as RFC 7807 problem+json with HTTP 422.
 */
abstract class DomainException extends \RuntimeException
{
    /** Short machine-readable slug, used to build the problem "type" URI. */
    abstract public function type(): string;

    abstract public function title(): string;

    public function status(): int
    {
        return 422;
    }
}
