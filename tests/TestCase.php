<?php

namespace Tests;

use App\Enums\Role;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Organisation;
use App\Models\User;
use App\Services\InvoiceService;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Sanctum\Sanctum;

abstract class TestCase extends BaseTestCase
{
    protected function userWithRole(Role $role = Role::Owner, ?Organisation $org = null): User
    {
        return User::factory()
            ->role($role)
            ->for($org ?? Organisation::factory()->create())
            ->create();
    }

    protected function actingAsRole(Role $role = Role::Owner, ?Organisation $org = null): User
    {
        $user = $this->userWithRole($role, $org);
        Sanctum::actingAs($user);

        return $user;
    }

    /**
     * Creates a draft for the user's organisation through the real service.
     *
     * @param  list<array<string, mixed>>|null  $lines
     */
    protected function draftFor(User $user, ?array $lines = null, string $currency = 'GBP'): Invoice
    {
        $customer = Customer::factory()->create(['organisation_id' => $user->organisation_id, 'currency' => $currency]);

        $this->actingAs($user);

        return app(InvoiceService::class)->createDraft([
            'customer_id' => $customer->id,
            'lines' => $lines ?? [
                ['description' => 'Design', 'quantity' => '2', 'unit_price' => 50000, 'tax_rate_bp' => 2000],
            ],
        ]);
    }

    protected function sentInvoiceFor(User $user, ?array $lines = null): Invoice
    {
        return app(InvoiceService::class)->send($this->draftFor($user, $lines));
    }
}
