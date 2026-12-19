@php
    /** @var \App\Models\Invoice $invoice */
    $m = fn (int $minor) => $invoice->money($minor)->format();
    $pct = fn (int $bp) => rtrim(rtrim(number_format($bp / 100, 2), '0'), '.').'%';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $invoice->number ?? 'Draft invoice' }}</title>
<style>
    @page { margin: 0; }
    body { margin: 0; font-family: "DejaVu Sans", sans-serif; font-size: 10pt; color: #0b0b0b; }
    .band { background: #f1eee8; padding: 34px 48px 26px; border-bottom: 3px solid #0e4f4a; }
    .page { padding: 28px 48px 40px; }
    h1 { font-family: "DejaVu Serif", serif; font-weight: normal; font-size: 26pt; margin: 0; color: #0e4f4a; }
    .brand { font-family: "DejaVu Serif", serif; font-size: 14pt; }
    .muted { color: #5a5a55; }
    .accent { display: inline-block; width: 28px; height: 3px; background: #ff6f5e; margin: 8px 0; }
    table { width: 100%; border-collapse: collapse; }
    .meta td { vertical-align: top; padding: 0; }
    .label { text-transform: uppercase; letter-spacing: 1px; font-size: 7pt; color: #5a5a55; }
    .lines { margin-top: 26px; }
    .lines th { text-align: left; font-size: 7.5pt; text-transform: uppercase; letter-spacing: .8px; color: #0e4f4a; border-bottom: 1px solid #0e4f4a; padding: 6px 4px; }
    .lines td { padding: 8px 4px; border-bottom: 1px solid #e2ddd3; }
    .num { text-align: right; white-space: nowrap; }
    .totals { width: 45%; margin-left: 55%; margin-top: 16px; }
    .totals td { padding: 4px; }
    .totals .grand td { border-top: 2px solid #0e4f4a; font-weight: bold; font-size: 11.5pt; padding-top: 8px; }
    .status { display: inline-block; padding: 3px 10px; border-radius: 10px; font-size: 8pt; text-transform: uppercase; letter-spacing: 1px; background: #0e4f4a; color: #f1eee8; }
    .status.void, .status.draft { background: #b9b3a7; }
    .status.overdue { background: #ff6f5e; color: #0b0b0b; }
    .section { margin-top: 24px; }
    .notes { margin-top: 28px; padding: 12px 14px; background: #f1eee8; }
    .footer { position: fixed; bottom: 24px; left: 48px; right: 48px; font-size: 7.5pt; color: #5a5a55; border-top: 1px solid #e2ddd3; padding-top: 8px; }
</style>
</head>
<body>
<div class="band">
    <table class="meta">
        <tr>
            <td>
                <div class="brand">{{ $invoice->organisation->name }}</div>
                <div class="muted">Invoice issued with Ledgerly</div>
            </td>
            <td class="num">
                <h1>Invoice</h1>
                <div>{{ $invoice->number ?? 'DRAFT' }}</div>
                <span class="status {{ $invoice->displayStatus() }}">{{ str_replace('_', ' ', $invoice->displayStatus()) }}</span>
            </td>
        </tr>
    </table>
</div>

<div class="page">
    <table class="meta">
        <tr>
            <td style="width: 50%">
                <div class="label">Bill to</div>
                <div class="accent"></div>
                <div><strong>{{ $invoice->customer->name }}</strong></div>
                @if ($invoice->customer->email)<div class="muted">{{ $invoice->customer->email }}</div>@endif
                @if ($invoice->customer->address)<div class="muted">{!! nl2br(e($invoice->customer->address)) !!}</div>@endif
            </td>
            <td style="width: 25%">
                <div class="label">Issue date</div>
                <div class="accent"></div>
                <div>{{ $invoice->issue_date?->format('j M Y') ?? '-' }}</div>
            </td>
            <td style="width: 25%">
                <div class="label">Due date</div>
                <div class="accent"></div>
                <div>{{ $invoice->due_date?->format('j M Y') ?? '-' }}</div>
            </td>
        </tr>
    </table>

    <table class="lines">
        <thead>
        <tr>
            <th>Description</th>
            <th class="num">Qty</th>
            <th class="num">Unit price</th>
            <th class="num">Discount</th>
            <th class="num">Tax</th>
            <th class="num">Amount</th>
        </tr>
        </thead>
        <tbody>
        @foreach ($invoice->lines as $line)
            <tr>
                <td>{{ $line->description }}</td>
                <td class="num">{{ rtrim(rtrim($line->quantity, '0'), '.') }}</td>
                <td class="num">{{ $m($line->unit_price) }}</td>
                <td class="num">{{ $line->discount_bp ? $pct($line->discount_bp) : '-' }}</td>
                <td class="num">{{ $pct($line->tax_rate_bp) }}</td>
                <td class="num">{{ $m($line->net_amount) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td>Subtotal</td><td class="num">{{ $m($invoice->subtotal) }}</td></tr>
        @if ($invoice->discount_total)<tr><td class="muted">Includes discounts of</td><td class="num muted">{{ $m($invoice->discount_total) }}</td></tr>@endif
        <tr><td>Tax</td><td class="num">{{ $m($invoice->tax_total) }}</td></tr>
        <tr class="grand"><td>Total {{ $invoice->currency }}</td><td class="num">{{ $m($invoice->total) }}</td></tr>
        @if ($invoice->amount_paid)<tr><td>Paid</td><td class="num">-{{ $m($invoice->amount_paid) }}</td></tr>@endif
        @if ($invoice->amount_credited)<tr><td>Credited</td><td class="num">-{{ $m($invoice->amount_credited) }}</td></tr>@endif
        <tr><td><strong>Balance due</strong></td><td class="num"><strong>{{ $invoice->balanceDue()->format() }}</strong></td></tr>
    </table>

    @if ($invoice->payments->isNotEmpty() || $invoice->creditNotes->isNotEmpty())
        <div class="section">
            <div class="label">Payments and credits</div>
            <div class="accent"></div>
            <table class="lines" style="margin-top: 4px">
                @foreach ($invoice->payments as $payment)
                    <tr><td>{{ $payment->paid_on->format('j M Y') }}</td><td>Payment ({{ str_replace('_', ' ', $payment->method) }}) {{ $payment->reference }}</td><td class="num">{{ $payment->money()->format() }}</td></tr>
                @endforeach
                @foreach ($invoice->creditNotes as $credit)
                    <tr><td>{{ $credit->issued_on->format('j M Y') }}</td><td>Credit note {{ $credit->number }}: {{ $credit->reason }}</td><td class="num">{{ $credit->money()->format() }}</td></tr>
                @endforeach
            </table>
        </div>
    @endif

    @if ($invoice->notes)
        <div class="notes">{{ $invoice->notes }}</div>
    @endif
</div>

<div class="footer">
    {{ $invoice->organisation->name }} &middot; {{ $invoice->number ?? 'Draft' }} &middot; Amounts in {{ $invoice->currency }}. Tax is calculated per line and {{ config('ledgerly.rounding') === 'half_even' ? 'rounded half-even' : 'rounded half-up' }} to the nearest minor unit.
</div>
</body>
</html>
