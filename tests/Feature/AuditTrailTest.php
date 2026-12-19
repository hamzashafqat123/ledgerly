<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuditTrailTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_invoice_history_is_recorded(): void
    {
        $user = $this->actingAsRole(Role::Accountant);
        $customer = Customer::factory()->create(['organisation_id' => $user->organisation_id]);

        $id = $this->postJson('/api/invoices', [
            'customer_id' => $customer->id,
            'lines' => [['description' => 'Design', 'quantity' => '2', 'unit_price' => 50000, 'tax_rate_bp' => 2000]],
        ], ['REMOTE_ADDR' => '203.0.113.7'])->json('data.id');

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7']);
        $this->postJson("/api/invoices/{$id}/send");
        $this->postJson("/api/invoices/{$id}/payments", ['amount' => 30000]);

        $history = $this->getJson("/api/invoices/{$id}/audit")->assertOk()->json('data');
        $events = array_column($history, 'event');

        $this->assertSame(['created', 'line_added', 'updated', 'status_changed', 'payment_recorded', 'status_changed'], $events);

        $sent = $history[3];
        $this->assertSame('draft', $sent['before']['status']);
        $this->assertSame('sent', $sent['after']['status']);
        $this->assertMatchesRegularExpression('/^INV-\d{4}-0001$/', $sent['after']['number']);
        $this->assertSame($user->id, $sent['user']['id']);
        $this->assertSame('accountant', $sent['user']['role']);
        $this->assertSame('203.0.113.7', $sent['ip_address']);

        $payment = $history[4];
        $this->assertSame('Payment', $payment['subject']['type']);
        $this->assertSame(30000, $payment['after']['amount']);

        $this->assertSame(['status' => 'sent', 'amount_paid' => 0], array_intersect_key($history[5]['before'], ['status' => 1, 'amount_paid' => 1]));
        $this->assertSame('partially_paid', $history[5]['after']['status']);
    }

    public function test_customer_changes_are_audited_with_before_and_after(): void
    {
        $user = $this->actingAsRole(Role::Owner);
        $customer = Customer::factory()->create(['organisation_id' => $user->organisation_id, 'name' => 'Old Name']);

        $this->patchJson("/api/customers/{$customer->id}", ['name' => 'New Name'])->assertOk();

        $log = AuditLog::query()->where('auditable_id', $customer->id)->where('event', 'updated')->sole();
        $this->assertSame(['name' => 'Old Name'], $log->before);
        $this->assertSame(['name' => 'New Name'], $log->after);
    }

    public function test_audit_entries_are_append_only(): void
    {
        $this->sentInvoiceFor($this->userWithRole());
        $log = AuditLog::query()->firstOrFail();

        $this->expectException(\LogicException::class);
        $log->update(['event' => 'tampered']);
    }

    public function test_audit_history_is_tenant_scoped(): void
    {
        $other = $this->sentInvoiceFor($this->userWithRole());
        Sanctum::actingAs($this->userWithRole());

        $this->getJson("/api/invoices/{$other->id}/audit")->assertNotFound();
        $this->assertSame(0, AuditLog::query()->count());
    }
}
