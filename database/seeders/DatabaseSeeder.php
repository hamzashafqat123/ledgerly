<?php

namespace Database\Seeders;

use App\Domain\Money\Money;
use App\Enums\Role;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Organisation;
use App\Models\Product;
use App\Models\User;
use App\Services\InvoiceService;
use App\Services\SettlementService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * Demo data for "Northwind Studio": 3 users (one per role), 8 customers, 6 products and
 * 25 invoices spread over the last ~5 months in every state.
 *
 * Everything goes through the real services (with the clock moved to each event's date),
 * so numbers, totals, statuses and the audit trail are exactly what the API would produce.
 * Deterministic: the same data every run.
 */
class DatabaseSeeder extends Seeder
{
    public function run(InvoiceService $invoices, SettlementService $settlement): void
    {
        mt_srand(2026);
        $today = CarbonImmutable::today();

        $org = Organisation::query()->create(['name' => 'Northwind Studio', 'slug' => 'northwind-studio', 'default_currency' => 'GBP']);
        $password = 'password'; // local demo only; see README
        User::query()->create(['organisation_id' => $org->id, 'role' => Role::Owner, 'name' => 'Nadia Park', 'email' => 'owner@northwind.test', 'password' => $password]);
        $accountant = User::query()->create(['organisation_id' => $org->id, 'role' => Role::Accountant, 'name' => 'Sam Ellis', 'email' => 'accountant@northwind.test', 'password' => $password]);
        User::query()->create(['organisation_id' => $org->id, 'role' => Role::Viewer, 'name' => 'Demo Viewer', 'email' => 'viewer@northwind.test', 'password' => $password]);

        // A second tenant, so isolation can be tried by hand.
        $globex = Organisation::query()->create(['name' => 'Globex Ltd', 'slug' => 'globex', 'default_currency' => 'GBP']);
        User::query()->create(['organisation_id' => $globex->id, 'role' => Role::Owner, 'name' => 'Greta Globex', 'email' => 'owner@globex.test', 'password' => $password]);
        Customer::query()->create(['organisation_id' => $globex->id, 'name' => 'Initech', 'email' => 'ap@initech.test', 'currency' => 'GBP']);

        // The accountant does the day-to-day billing; audit entries are attributed to them.
        Auth::setUser($accountant);

        $customers = collect([
            ['Bramble & Co', 'accounts@bramble.test', "14 Mill Lane\nBristol BS1 4QA", 'GBP'],
            ['Oakline Architects', 'finance@oakline.test', "2 Harbour Street\nLeith EH6 6QW", 'GBP'],
            ['Kestrel Coffee', 'hello@kestrel.test', "88 Northgate\nYork YO1 7HD", 'GBP'],
            ['Marlow Health', 'ap@marlowhealth.test', "Unit 5, Thames Park\nMarlow SL7 1RD", 'GBP'],
            ['Fernhill School', 'bursar@fernhill.test', "Fernhill Road\nLeeds LS6 2AB", 'GBP'],
            ['Tideway Rowing Club', 'treasurer@tideway.test', "The Boathouse\nPutney SW15 1LB", 'GBP'],
            ['Lumen GmbH', 'buchhaltung@lumen.test', "Torstrasse 101\n10119 Berlin", 'EUR'],
            ['Harbor & Pine Inc', 'billing@harborpine.test', "410 Market St\nPortland, OR 97204", 'USD'],
        ])->map(fn ($c) => Customer::query()->create(['name' => $c[0], 'email' => $c[1], 'address' => $c[2], 'currency' => $c[3]]));

        $products = collect([
            ['Brand strategy workshop', 'Full-day facilitated workshop', 180000, 2000, ['1']],
            ['Website design', 'Day rate', 65000, 2000, ['2', '3', '5', '1.5']],
            ['Copywriting', 'Per page', 18000, 2000, ['3', '4', '6']],
            ['Hosting and maintenance', 'Monthly', 9500, 2000, ['1', '3']],
            ['Illustration', 'Per illustration', 42000, 2000, ['1', '2', '4']],
            ['Photography', 'Half day on location', 55000, 0, ['1', '0.5']],
        ])->map(fn ($p) => [
            'model' => Product::query()->create(['name' => $p[0], 'description' => $p[1], 'unit_price' => $p[2], 'currency' => 'GBP', 'tax_rate_bp' => $p[3]]),
            'qty' => $p[4],
        ]);

        // Outcome per invoice, oldest first. Ages are chosen so every aged-receivables bucket has data.
        $outcomes = [
            'paid', 'paid', 'open', 'paid', 'paid', 'partial', 'paid', 'paid', 'open', 'paid', 'credit', 'paid', 'partial',
            'paid', 'paid', 'open', 'void', 'paid', 'partial', 'open', 'paid_recent', 'open', 'partial_recent', 'draft', 'draft',
        ];
        $fx = ['GBP' => 100, 'EUR' => 117, 'USD' => 127]; // price lists per currency, not conversion

        foreach ($outcomes as $i => $outcome) {
            $issued = $today->subDays(160 - (int) round($i * 6.4));
            $customer = $customers[$i % 8];
            $this->travelTo($issued->setTime(9, 15 + $i));

            $lines = [];
            foreach ($this->pick($products->all(), mt_rand(1, 3)) as $p) {
                $lines[] = [
                    'product_id' => $p['model']->id,
                    'description' => $p['model']->name,
                    'quantity' => $p['qty'][mt_rand(0, count($p['qty']) - 1)],
                    'unit_price' => intdiv($p['model']->unit_price * $fx[$customer->currency], 100),
                    'tax_rate_bp' => $customer->currency === 'GBP' ? $p['model']->tax_rate_bp : 0,
                    'discount_bp' => mt_rand(1, 5) === 1 ? 1000 : 0,
                ];
            }

            $invoice = $invoices->createDraft([
                'customer_id' => $customer->id,
                'issue_date' => $outcome === 'draft' ? null : $issued->toDateString(),
                'due_date' => null,
                'notes' => 'Thank you for your business. Payment terms: 30 days from the issue date.',
                'lines' => $lines,
            ]);

            if ($outcome === 'draft') {
                continue;
            }
            if ($outcome === 'void') {
                $this->travelTo($issued->setTime(16, 40));
                $invoices->void($invoice);

                continue;
            }

            $this->travelTo($issued->setTime(10, 5));
            $invoices->send($invoice);

            $paidOn = $issued->addDays(mt_rand(12, 34));
            $paidOn = $paidOn->gte($today) ? $today->subDay() : $paidOn;
            $method = mt_rand(0, 3) === 0 ? 'card' : 'bank_transfer';

            match ($outcome) {
                'paid' => $this->pay($settlement, $invoice, $invoice->total, $paidOn, $method),
                'partial' => $this->pay($settlement, $invoice, intdiv($invoice->total * mt_rand(35, 60), 100), $paidOn, $method),
                'credit' => $this->creditThenPay($settlement, $invoice, $paidOn),
                // A couple of payments this month so the dashboard's 'paid this month' card has data.
                'paid_recent' => $this->pay($settlement, $invoice, $invoice->total, $today->subDays(4)->max($today->startOfMonth()), 'card'),
                'partial_recent' => $this->pay($settlement, $invoice, intdiv($invoice->total, 2), $today->subDays(2)->max($today->startOfMonth()), $method),
                default => null,
            };
        }

        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        Auth::forgetUser();
    }

    private function pay(SettlementService $settlement, Invoice $invoice, int $amount, CarbonImmutable $on, string $method): void
    {
        $this->travelTo($on->setTime(14, 30));
        $settlement->recordPayment($invoice, Money::of($amount, $invoice->currency), $on, $method, 'REF-'.mt_rand(10000, 99999));
    }

    private function creditThenPay(SettlementService $settlement, Invoice $invoice, CarbonImmutable $on): void
    {
        $this->travelTo($on->subDays(5)->setTime(11, 0));
        $credit = Money::of($invoice->total, $invoice->currency)->percentage(1000);
        $settlement->issueCreditNote($invoice, $credit, 'Agreed 10% reduction for late delivery', $on->subDays(5));
        $this->pay($settlement, $invoice, $invoice->balanceDue()->amount, $on, 'bank_transfer');
    }

    /**
     * Picks $n distinct items using mt_rand, so the seed stays deterministic.
     *
     * @template T
     *
     * @param  list<T>  $items
     * @return list<T>
     */
    private function pick(array $items, int $n): array
    {
        $picked = [];
        while (count($picked) < $n) {
            $picked[mt_rand(0, count($items) - 1)] = true;
        }

        return array_map(fn (int $k) => $items[$k], array_keys($picked));
    }

    private function travelTo(CarbonImmutable $moment): void
    {
        Carbon::setTestNow($moment);
        CarbonImmutable::setTestNow($moment);
    }
}
