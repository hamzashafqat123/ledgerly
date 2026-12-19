<?php

namespace Tests\Feature;

use App\Domain\Money\Money;
use App\Enums\Role;
use App\Models\Invoice;
use App\Services\SettlementService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PdfAndReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_pdf_endpoint_returns_a_pdf(): void
    {
        $user = $this->userWithRole(Role::Viewer);
        $invoice = $this->sentInvoiceFor($user);
        Sanctum::actingAs($user);

        $response = $this->get("/api/invoices/{$invoice->id}/pdf");

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertStringContainsString($invoice->number.'.pdf', $response->headers->get('Content-Disposition'));
    }

    public function test_aged_receivables_buckets(): void
    {
        $user = $this->userWithRole();
        // Each invoice is due 30 days after issue; ages measured on 2026-12-31.
        foreach (['2026-12-20', '2026-11-15', '2026-10-15', '2026-09-10', '2026-06-01'] as $issued) {
            $this->travelTo($issued.' 09:00:00');
            $this->sentInvoiceFor($user); // 1,200.00 each
        }
        // Part-pay the 31-60 one: only the balance counts.
        $invoices = Invoice::query()->orderBy('id')->get();
        app(SettlementService::class)->recordPayment($invoices[2], Money::of(20000, 'GBP'), CarbonImmutable::parse('2026-11-20'));

        $this->travelTo('2026-12-31 09:00:00');
        Sanctum::actingAs($user);

        $this->getJson('/api/reports/aged-receivables')
            ->assertOk()
            ->assertJsonPath('as_of', '2026-12-31')
            ->assertJsonPath('data.0.currency', 'GBP')
            ->assertJsonPath('data.0.buckets', [
                'current' => 120000,   // due 2027-01-19
                '0_30' => 120000,      // due 2026-12-15 (16 days)
                '31_60' => 100000,     // due 2026-11-14 (47 days), part paid
                '61_90' => 120000,     // due 2026-10-10 (82 days)
                '90_plus' => 120000,   // due 2026-07-01
            ])
            ->assertJsonPath('data.0.total', 580000)
            ->assertJsonPath('data.0.invoice_count', 5);
    }

    public function test_revenue_by_month_and_summary(): void
    {
        $this->travelTo('2026-03-01 09:00:00');
        $user = $this->userWithRole();
        $a = $this->sentInvoiceFor($user);
        $b = $this->sentInvoiceFor($user);
        $settle = app(SettlementService::class);
        $settle->recordPayment($a, Money::of(120000, 'GBP'), CarbonImmutable::parse('2026-03-15'));
        $settle->recordPayment($b, Money::of(30000, 'GBP'), CarbonImmutable::parse('2026-05-31'));

        $this->travelTo('2026-05-31 12:00:00');
        Sanctum::actingAs($user);

        $months = $this->getJson('/api/reports/revenue?year=2026')->assertOk()->json('data.0.months');
        $this->assertSame(120000, $months['2026-03']);
        $this->assertSame(30000, $months['2026-05']);
        $this->assertSame(0, $months['2026-04']);
        $this->assertCount(12, $months);

        $this->getJson('/api/reports/summary')
            ->assertJsonPath('data.0.outstanding', 90000)
            ->assertJsonPath('data.0.overdue', 90000)        // due 2026-03-31
            ->assertJsonPath('data.0.overdue_count', 1)
            ->assertJsonPath('data.0.paid_this_month', 30000);
    }
}
