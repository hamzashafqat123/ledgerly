<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\Payment;
use Carbon\CarbonImmutable;

/**
 * Read-only reports. Every figure is grouped by currency, because amounts in
 * different currencies are never added together.
 *
 * Aggregation happens in PHP over the tenant-scoped rows. That keeps the SQL
 * portable between SQLite and PostgreSQL and is fine at small-business volumes.
 */
final class ReportService
{
    public const array AGE_BUCKETS = ['current', '0_30', '31_60', '61_90', '90_plus'];

    /**
     * Outstanding balances by how many days past the due date they are.
     * "current" = not yet due; the other buckets count days overdue.
     *
     * @return list<array{currency:string, buckets:array<string,int>, total:int, invoice_count:int}>
     */
    public function agedReceivables(?CarbonImmutable $asOf = null): array
    {
        $asOf ??= CarbonImmutable::today();
        $result = [];

        foreach (Invoice::query()->open()->get() as $invoice) {
            $row = $result[$invoice->currency] ??= [
                'currency' => $invoice->currency,
                'buckets' => array_fill_keys(self::AGE_BUCKETS, 0),
                'total' => 0,
                'invoice_count' => 0,
            ];

            $balance = $invoice->balanceDue()->amount;
            $days = $invoice->due_date->lt($asOf) ? (int) $invoice->due_date->diffInDays($asOf) : -1;
            $bucket = match (true) {
                $days < 0 => 'current',
                $days <= 30 => '0_30',
                $days <= 60 => '31_60',
                $days <= 90 => '61_90',
                default => '90_plus',
            };

            $row['buckets'][$bucket] += $balance;
            $row['total'] += $balance;
            $row['invoice_count']++;
            $result[$invoice->currency] = $row;
        }

        ksort($result);

        return array_values($result);
    }

    /**
     * Cash received per calendar month (payments, by payment date).
     *
     * @return list<array{currency:string, months:array<string,int>, total:int}>
     */
    public function revenueByMonth(int $year): array
    {
        $months = [];
        for ($m = 1; $m <= 12; $m++) {
            $months[sprintf('%d-%02d', $year, $m)] = 0;
        }

        $result = [];
        $payments = Payment::query()
            ->whereDate('paid_on', '>=', "{$year}-01-01")
            ->whereDate('paid_on', '<=', "{$year}-12-31")
            ->get(['amount', 'currency', 'paid_on']);

        foreach ($payments as $payment) {
            $row = $result[$payment->currency] ??= ['currency' => $payment->currency, 'months' => $months, 'total' => 0];
            $row['months'][$payment->paid_on->format('Y-m')] += $payment->amount;
            $row['total'] += $payment->amount;
            $result[$payment->currency] = $row;
        }

        ksort($result);

        return array_values($result);
    }

    /**
     * Dashboard headline numbers per currency.
     *
     * @return list<array{currency:string, outstanding:int, overdue:int, overdue_count:int, paid_this_month:int, draft_count:int}>
     */
    public function summary(?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $result = [];
        $blank = fn (string $c) => ['currency' => $c, 'outstanding' => 0, 'overdue' => 0, 'overdue_count' => 0, 'paid_this_month' => 0, 'draft_count' => 0];

        foreach (Invoice::query()->whereIn('status', [InvoiceStatus::Sent, InvoiceStatus::PartiallyPaid, InvoiceStatus::Draft])->get() as $invoice) {
            $row = $result[$invoice->currency] ??= $blank($invoice->currency);
            if ($invoice->status === InvoiceStatus::Draft) {
                $row['draft_count']++;
            } else {
                $balance = $invoice->balanceDue()->amount;
                $row['outstanding'] += $balance;
                if ($invoice->isOverdue($today)) {
                    $row['overdue'] += $balance;
                    $row['overdue_count']++;
                }
            }
            $result[$invoice->currency] = $row;
        }

        $payments = Payment::query()
            ->whereDate('paid_on', '>=', $today->startOfMonth()->toDateString())
            ->whereDate('paid_on', '<=', $today->endOfMonth()->toDateString())
            ->get(['amount', 'currency']);
        foreach ($payments as $payment) {
            $row = $result[$payment->currency] ??= $blank($payment->currency);
            $row['paid_this_month'] += $payment->amount;
            $result[$payment->currency] = $row;
        }

        ksort($result);

        return array_values($result);
    }
}
