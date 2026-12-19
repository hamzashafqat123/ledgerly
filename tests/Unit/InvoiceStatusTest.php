<?php

namespace Tests\Unit;

use App\Domain\Exceptions\IllegalStateTransition;
use App\Enums\InvoiceStatus as S;
use App\Support\WebhookSigner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class InvoiceStatusTest extends TestCase
{
    /** @return array<string, array{S, S, bool}> */
    public static function transitions(): array
    {
        $allowed = [
            ['draft', 'sent'], ['draft', 'void'],
            ['sent', 'partially_paid'], ['sent', 'paid'],
            ['partially_paid', 'paid'],
        ];

        $cases = [];
        foreach (S::cases() as $from) {
            foreach (S::cases() as $to) {
                $cases["{$from->value} -> {$to->value}"] = [$from, $to, in_array([$from->value, $to->value], $allowed, true)];
            }
        }

        return $cases;
    }

    #[DataProvider('transitions')]
    public function test_transition_table(S $from, S $to, bool $allowed): void
    {
        $this->assertSame($allowed, $from->canTransitionTo($to));
    }

    public function test_illegal_transition_throws(): void
    {
        $this->expectException(IllegalStateTransition::class);
        $this->expectExceptionMessage("from 'paid' to 'draft'");

        S::Paid->assertCanTransitionTo(S::Draft);
    }

    public function test_only_drafts_are_editable_and_only_sent_or_partial_are_open(): void
    {
        $this->assertSame([S::Draft], array_values(array_filter(S::cases(), fn (S $s) => $s->isEditable())));
        $this->assertSame([S::Sent, S::PartiallyPaid], array_values(array_filter(S::cases(), fn (S $s) => $s->isOpen())));
    }

    public function test_webhook_signature_round_trip_and_tamper_detection(): void
    {
        $signer = new WebhookSigner;
        $header = $signer->sign('{"a":1}', 'secret', 1_766_000_000);

        $this->assertTrue($signer->verify('{"a":1}', $header, 'secret', 300, 1_766_000_100));
        $this->assertFalse($signer->verify('{"a":2}', $header, 'secret', 300, 1_766_000_100), 'body tampered');
        $this->assertFalse($signer->verify('{"a":1}', $header, 'other', 300, 1_766_000_100), 'wrong secret');
        $this->assertFalse($signer->verify('{"a":1}', $header, 'secret', 300, 1_766_009_999), 'replay outside tolerance');
    }
}
