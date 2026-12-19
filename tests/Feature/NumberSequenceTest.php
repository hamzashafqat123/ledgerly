<?php

namespace Tests\Feature;

use App\Models\Organisation;
use App\Services\DocumentNumberGenerator;
use App\Services\InvoiceService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class NumberSequenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_numbers_are_sequential_and_unique_per_org_and_year(): void
    {
        $gen = app(DocumentNumberGenerator::class);
        $a = Organisation::factory()->create();
        $b = Organisation::factory()->create();

        $numbers = [];
        for ($i = 0; $i < 50; $i++) {
            $numbers[] = $gen->next($a->id, 'INV', 2026);
        }

        $this->assertSame('INV-2026-0001', $numbers[0]);
        $this->assertSame('INV-2026-0050', $numbers[49]);
        $this->assertCount(50, array_unique($numbers));

        // Another organisation and another year each start their own sequence.
        $this->assertSame('INV-2026-0001', $gen->next($b->id, 'INV', 2026));
        $this->assertSame('INV-2027-0001', $gen->next($a->id, 'INV', 2027));
        // Credit notes have their own series.
        $this->assertSame('CN-2026-0001', $gen->next($a->id, 'CN', 2026));
    }

    public function test_number_follows_the_issue_date_year(): void
    {
        $this->travelTo('2026-12-31 23:00:00');
        $user = $this->userWithRole();
        $first = app(InvoiceService::class)->send($this->draftFor($user));

        $this->travelTo('2027-01-01 08:00:00');
        $second = app(InvoiceService::class)->send($this->draftFor($user));

        $this->assertSame('INV-2026-0001', $first->number);
        $this->assertSame('INV-2027-0001', $second->number);
    }

    public function test_a_rolled_back_send_does_not_burn_a_number(): void
    {
        $user = $this->userWithRole();
        $service = app(InvoiceService::class);
        $draft = $this->draftFor($user);

        try {
            DB::transaction(function () use ($service, $draft) {
                $service->send($draft);
                throw new \RuntimeException('simulated failure after numbering');
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame('INV-'.now()->year.'-0001', $service->send($draft->fresh())->number);
    }

    public function test_database_rejects_duplicate_numbers_as_a_last_line_of_defence(): void
    {
        $user = $this->userWithRole();
        $sent = app(InvoiceService::class)->send($this->draftFor($user));
        $other = $this->draftFor($user);

        $this->expectException(QueryException::class);
        DB::table('invoices')->where('id', $other->id)->update(['number' => $sent->number]);
    }

    public function test_many_sends_produce_a_gap_free_series(): void
    {
        $user = $this->userWithRole();
        $service = app(InvoiceService::class);

        $numbers = collect(range(1, 20))->map(fn () => $service->send($this->draftFor($user))->number);

        $expected = collect(range(1, 20))->map(fn ($n) => sprintf('INV-%d-%04d', now()->year, $n));
        $this->assertEquals($expected, $numbers);
    }
}
