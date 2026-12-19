<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthAndPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_token_is_issued_for_valid_credentials_and_works(): void
    {
        $user = $this->userWithRole(Role::Accountant);

        $token = $this->postJson('/api/auth/token', ['email' => $user->email, 'password' => 'password'])
            ->assertCreated()
            ->assertJsonPath('user.role', 'accountant')
            ->json('token');

        $this->withToken($token)->getJson('/api/me')->assertOk()->assertJsonPath('data.email', $user->email);
    }

    public function test_wrong_password_is_rejected(): void
    {
        $user = $this->userWithRole();

        $this->postJson('/api/auth/token', ['email' => $user->email, 'password' => 'nope'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    public function test_requests_without_a_token_get_401_problem_json(): void
    {
        $this->getJson('/api/invoices')
            ->assertUnauthorized()
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('type', 'urn:ledgerly:problem:unauthenticated');
    }

    public function test_unknown_routes_are_problem_json_404(): void
    {
        $this->getJson('/api/nothing-here')->assertNotFound()->assertJsonPath('status', 404);
    }

    public function test_demo_page_signs_in_the_seeded_viewer(): void
    {
        config(['ledgerly.demo' => true]);
        $this->seed();

        $this->get('/')->assertOk()->assertSee('Ledgerly')->assertSee('Demo Viewer')->assertSee('Northwind Studio');
        $this->assertSame(Role::Viewer, auth('web')->user()?->role);
    }

    public function test_demo_page_without_demo_mode_does_not_sign_anyone_in(): void
    {
        config(['ledgerly.demo' => false]);
        User::factory()->create(['email' => 'viewer@northwind.test', 'role' => Role::Viewer]);

        $this->get('/')->assertOk()->assertSee('No demo data yet');
        $this->assertNull(auth('web')->user());
    }

    public function test_seeder_builds_a_realistic_dataset(): void
    {
        $this->seed();

        $this->assertSame(25, Invoice::query()->whereHas('organisation', fn ($q) => $q->where('slug', 'northwind-studio'))->count());
        $statuses = Invoice::query()->pluck('status')->map->value->unique()->sort()->values()->all();
        $this->assertSame(['draft', 'paid', 'partially_paid', 'sent', 'void'], $statuses);
    }

    public function test_openapi_docs_are_served(): void
    {
        $this->get('/docs/api')->assertOk();

        $spec = $this->getJson('/docs/api.json')->assertOk()->json();
        $this->assertArrayHasKey('/invoices/{invoice}/payments', $spec['paths']);
        $this->assertArrayHasKey('/reports/aged-receivables', $spec['paths']);
    }
}
