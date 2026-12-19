<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\Exceptions\AmountExceedsBalance;
use App\Domain\Exceptions\InvoiceNotPayable;
use App\Domain\Exceptions\InvoiceRuleViolation;
use App\Domain\Money\Money;
use App\Enums\InvoiceStatus;
use App\Events\InvoicePaid;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Money coming in against an invoice: payments and credit notes.
 *
 * Both reduce the balance due. When it reaches zero the invoice becomes "paid"
 * (meaning settled); anything in between is "partially_paid". The invoice row is
 * locked for the duration so two concurrent payments cannot overpay it.
 */
final readonly class SettlementService
{
    public function __construct(private DocumentNumberGenerator $numbers) {}

    public function recordPayment(
        Invoice $invoice,
        Money $amount,
        CarbonImmutable $paidOn,
        string $method = 'bank_transfer',
        ?string $reference = null,
    ): Payment {
        return DB::transaction(function () use ($invoice, $amount, $paidOn, $method, $reference): Payment {
            $locked = $this->lockOpenInvoice($invoice, 'payments');
            $this->assertWithinBalance($locked, $amount);

            $payment = Payment::query()->create([
                'organisation_id' => $locked->organisation_id,
                'invoice_id' => $locked->id,
                'amount' => $amount->amount,
                'currency' => $amount->currency,
                'paid_on' => $paidOn,
                'method' => $method,
                'reference' => $reference,
            ]);

            $locked->amount_paid += $amount->amount;
            $this->settle($locked);
            $invoice->setRawAttributes($locked->getAttributes(), true);

            return $payment;
        });
    }

    public function issueCreditNote(Invoice $invoice, Money $amount, string $reason, ?CarbonImmutable $issuedOn = null): CreditNote
    {
        return DB::transaction(function () use ($invoice, $amount, $reason, $issuedOn): CreditNote {
            $locked = $this->lockOpenInvoice($invoice, 'credit notes');
            $this->assertWithinBalance($locked, $amount);
            $issuedOn ??= CarbonImmutable::today();

            $credit = CreditNote::query()->create([
                'organisation_id' => $locked->organisation_id,
                'invoice_id' => $locked->id,
                'number' => $this->numbers->next($locked->organisation_id, DocumentNumberGenerator::CREDIT_NOTE, $issuedOn->year),
                'amount' => $amount->amount,
                'currency' => $amount->currency,
                'reason' => $reason,
                'issued_on' => $issuedOn,
            ]);

            $locked->amount_credited += $amount->amount;
            $this->settle($locked);
            $invoice->setRawAttributes($locked->getAttributes(), true);

            return $credit;
        });
    }

    private function lockOpenInvoice(Invoice $invoice, string $action): Invoice
    {
        /** @var Invoice $locked */
        $locked = Invoice::query()->whereKey($invoice->getKey())->lockForUpdate()->firstOrFail();

        if (! $locked->status->isOpen()) {
            throw new InvoiceNotPayable($locked->status->value, $action);
        }

        return $locked;
    }

    private function assertWithinBalance(Invoice $invoice, Money $amount): void
    {
        $balance = $invoice->balanceDue();
        $balance->assertSameCurrency($amount);   // throws CurrencyMismatch

        if ($amount->isZero() || $amount->isNegative()) {
            throw new InvoiceRuleViolation('Amount must be greater than zero.');
        }
        if ($amount->greaterThan($balance)) {
            throw new AmountExceedsBalance($amount, $balance);
        }
    }

    private function settle(Invoice $invoice): void
    {
        $next = $invoice->balanceDue()->isZero() ? InvoiceStatus::Paid : InvoiceStatus::PartiallyPaid;

        if ($next !== $invoice->status) {
            $invoice->status->assertCanTransitionTo($next);
            $invoice->status = $next;
        }
        if ($next === InvoiceStatus::Paid) {
            $invoice->paid_at = CarbonImmutable::now();
        }

        $invoice->save();

        if ($next === InvoiceStatus::Paid) {
            InvoicePaid::dispatch($invoice->id, $invoice->organisation_id);
        }
    }
}
