<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\Exceptions\CurrencyMismatch;
use App\Domain\Exceptions\InvoiceImmutable;
use App\Domain\Exceptions\InvoiceRuleViolation;
use App\Domain\Invoicing\InvoiceCalculator;
use App\Domain\Invoicing\LineInput;
use App\Enums\InvoiceStatus;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Draft editing and the draft -> sent / draft -> void transitions.
 * Money-in transitions (partially_paid, paid) live in {@see SettlementService}.
 */
final readonly class InvoiceService
{
    public function __construct(
        private InvoiceCalculator $calculator,
        private DocumentNumberGenerator $numbers,
        private int $defaultPaymentTermsDays = 30,
    ) {}

    /**
     * @param  array{customer_id:int, currency?:string|null, issue_date?:string|null, due_date?:string|null, notes?:string|null, lines:list<array<string,mixed>>}  $data
     */
    public function createDraft(array $data): Invoice
    {
        return DB::transaction(function () use ($data): Invoice {
            $customer = Customer::query()->findOrFail($data['customer_id']);

            $invoice = new Invoice([
                'customer_id' => $customer->id,
                'organisation_id' => $customer->organisation_id,
                'currency' => strtoupper($data['currency'] ?? $customer->currency),
                'issue_date' => $data['issue_date'] ?? null,
                'due_date' => $data['due_date'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status' => InvoiceStatus::Draft,
            ]);
            $invoice->save();

            $this->writeLines($invoice, $data['lines']);

            return $invoice->refresh()->load('lines', 'customer');
        });
    }

    /**
     * Replaces header fields and (if given) all lines of a draft.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateDraft(Invoice $invoice, array $data): Invoice
    {
        $this->assertEditable($invoice);

        return DB::transaction(function () use ($invoice, $data): Invoice {
            if (isset($data['customer_id'])) {
                $invoice->customer_id = Customer::query()->findOrFail($data['customer_id'])->id;
            }
            foreach (['issue_date', 'due_date', 'notes'] as $field) {
                if (array_key_exists($field, $data)) {
                    $invoice->{$field} = $data[$field];
                }
            }
            if (isset($data['currency'])) {
                $invoice->currency = strtoupper($data['currency']);
            }
            $invoice->save();

            if (isset($data['lines'])) {
                $invoice->lines()->get()->each->delete();
                $this->writeLines($invoice, $data['lines']);
            }

            return $invoice->refresh()->load('lines', 'customer');
        });
    }

    public function send(Invoice $invoice): Invoice
    {
        $invoice->status->assertCanTransitionTo(InvoiceStatus::Sent);

        if (! $invoice->lines()->exists()) {
            throw new InvoiceRuleViolation('An invoice needs at least one line before it can be sent.');
        }

        return DB::transaction(function () use ($invoice): Invoice {
            $issueDate = $invoice->issue_date ?? CarbonImmutable::today();
            $dueDate = $invoice->due_date ?? $issueDate->addDays($this->defaultPaymentTermsDays);

            if ($dueDate->lt($issueDate)) {
                throw new InvoiceRuleViolation('The due date cannot be before the issue date.');
            }

            $invoice->forceFill([
                'number' => $this->numbers->next($invoice->organisation_id, DocumentNumberGenerator::INVOICE, $issueDate->year),
                'issue_date' => $issueDate,
                'due_date' => $dueDate,
                'status' => InvoiceStatus::Sent,
                'sent_at' => CarbonImmutable::now(),
            ])->save();

            return $invoice;
        });
    }

    public function void(Invoice $invoice): Invoice
    {
        $invoice->status->assertCanTransitionTo(InvoiceStatus::Void);

        $invoice->forceFill(['status' => InvoiceStatus::Void, 'voided_at' => CarbonImmutable::now()])->save();

        return $invoice;
    }

    public function deleteDraft(Invoice $invoice): void
    {
        $this->assertEditable($invoice);
        $invoice->delete();
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function writeLines(Invoice $invoice, array $lines): void
    {
        if ($lines === []) {
            throw new InvoiceRuleViolation('An invoice needs at least one line.');
        }

        $inputs = [];
        $rows = [];
        foreach (array_values($lines) as $position => $line) {
            $product = isset($line['product_id']) ? Product::query()->findOrFail($line['product_id']) : null;

            if ($product !== null && $product->currency !== $invoice->currency && ! isset($line['unit_price'])) {
                throw new CurrencyMismatch($invoice->currency, $product->currency);
            }

            $input = new LineInput(
                quantity: (string) $line['quantity'],
                unitPrice: (int) ($line['unit_price'] ?? $product?->unit_price ?? 0),
                discountBp: (int) ($line['discount_bp'] ?? 0),
                taxRateBp: (int) ($line['tax_rate_bp'] ?? $product?->tax_rate_bp ?? 0),
            );
            $inputs[] = $input;
            $rows[] = [
                'product_id' => $product?->id,
                'position' => $position + 1,
                'description' => $line['description'] ?? $product?->name ?? 'Item',
                'input' => $input,
            ];
        }

        $totals = $this->calculator->calculate($inputs, $invoice->currency);

        foreach ($rows as $i => $row) {
            $amounts = $totals->lines[$i];
            $invoice->lines()->create([
                'product_id' => $row['product_id'],
                'position' => $row['position'],
                'description' => $row['description'],
                'quantity' => $row['input']->quantity,
                'unit_price' => $row['input']->unitPrice,
                'discount_bp' => $row['input']->discountBp,
                'tax_rate_bp' => $row['input']->taxRateBp,
                'gross_amount' => $amounts->gross->amount,
                'discount_amount' => $amounts->discount->amount,
                'net_amount' => $amounts->net->amount,
                'tax_amount' => $amounts->tax->amount,
                'total_amount' => $amounts->total->amount,
            ]);
        }

        $invoice->forceFill([
            'subtotal' => $totals->subtotal->amount,
            'discount_total' => $totals->discount->amount,
            'tax_total' => $totals->tax->amount,
            'total' => $totals->total->amount,
        ])->save();
    }

    private function assertEditable(Invoice $invoice): void
    {
        if (! $invoice->status->isEditable()) {
            throw new InvoiceImmutable($invoice->status->value);
        }
    }
}
