<?php

declare(strict_types=1);

namespace App\Domain\Money;

use App\Domain\Exceptions\CurrencyMismatch;
use JsonSerializable;

/**
 * An immutable amount of money in integer minor units (e.g. pence) plus an ISO 4217 code.
 *
 * Arithmetic between different currencies is refused rather than converted.
 */
final readonly class Money implements JsonSerializable
{
    /** Currencies whose minor unit is not 1/100. Everything else is assumed to have 2 decimals. */
    private const array ZERO_DECIMAL = ['JPY', 'KRW', 'VND', 'CLP', 'ISK'];

    private function __construct(
        public int $amount,
        public string $currency,
    ) {}

    public static function of(int $minor, string $currency): self
    {
        $currency = strtoupper($currency);
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new \InvalidArgumentException("Invalid currency code [{$currency}].");
        }

        return new self($minor, $currency);
    }

    public static function zero(string $currency): self
    {
        return self::of(0, $currency);
    }

    public function plus(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self(self::checked($this->amount + $other->amount), $this->currency);
    }

    public function minus(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self(self::checked($this->amount - $other->amount), $this->currency);
    }

    /**
     * A percentage of this amount, given in basis points (1 bp = 0.01%).
     */
    public function percentage(int $basisPoints, RoundingMode $mode = RoundingMode::HalfUp): self
    {
        return new self($mode->divide(self::checked($this->amount * $basisPoints), 10_000), $this->currency);
    }

    /**
     * Multiply by a decimal quantity with up to 3 decimal places, e.g. "1.5" hours.
     */
    public function times(string $quantity, RoundingMode $mode = RoundingMode::HalfUp): self
    {
        return new self($mode->divide(self::checked($this->amount * Quantity::toMilli($quantity)), 1000), $this->currency);
    }

    public function isZero(): bool
    {
        return $this->amount === 0;
    }

    public function isNegative(): bool
    {
        return $this->amount < 0;
    }

    public function greaterThan(self $other): bool
    {
        $this->assertSameCurrency($other);

        return $this->amount > $other->amount;
    }

    public function equals(self $other): bool
    {
        return $this->currency === $other->currency && $this->amount === $other->amount;
    }

    public function decimals(): int
    {
        return in_array($this->currency, self::ZERO_DECIMAL, true) ? 0 : 2;
    }

    /** "1234.50" - exact, built from integers. */
    public function toDecimal(): string
    {
        $decimals = $this->decimals();
        $abs = abs($this->amount);
        $sign = $this->amount < 0 ? '-' : '';

        if ($decimals === 0) {
            return $sign.$abs;
        }

        $divisor = 10 ** $decimals;

        return sprintf('%s%d.%0'.$decimals.'d', $sign, intdiv($abs, $divisor), $abs % $divisor);
    }

    /** "£1,234.50" for display only. */
    public function format(): string
    {
        $symbol = match ($this->currency) {
            'GBP' => '£', 'USD' => '$', 'EUR' => '€', 'JPY' => '¥',
            default => $this->currency.' ',
        };
        [$whole, $fraction] = array_pad(explode('.', ltrim($this->toDecimal(), '-')), 2, null);
        $formatted = number_format((int) $whole).($fraction !== null ? '.'.$fraction : '');

        return ($this->amount < 0 ? '-' : '').$symbol.$formatted;
    }

    public function assertSameCurrency(self $other): void
    {
        if ($other->currency !== $this->currency) {
            throw new CurrencyMismatch($this->currency, $other->currency);
        }
    }

    /** @return array{amount:int,currency:string,formatted:string} */
    public function jsonSerialize(): array
    {
        return ['amount' => $this->amount, 'currency' => $this->currency, 'formatted' => $this->format()];
    }

    /** PHP silently turns an overflowing int into a float; refuse that instead. */
    private static function checked(int|float $value): int
    {
        if (! is_int($value)) {
            throw new \OverflowException('Money amount overflowed 64-bit integer range.');
        }

        return $value;
    }
}
