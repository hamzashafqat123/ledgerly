<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Issues gap-free, per-organisation, per-year document numbers such as INV-2026-0001.
 *
 * Concurrency: the counter row is created if missing (INSERT ... ON CONFLICT DO NOTHING),
 * then read with SELECT ... FOR UPDATE inside a transaction. On PostgreSQL the row lock
 * makes a second concurrent caller wait until the first commits; on SQLite the whole
 * database is write-locked for the transaction, which gives the same guarantee.
 * A unique index on (organisation_id, number) is the final safety net.
 *
 * Call this inside the transaction that also stores the number, so a rollback
 * gives the number back and the sequence stays gap-free.
 */
final class DocumentNumberGenerator
{
    public const string INVOICE = 'INV';

    public const string CREDIT_NOTE = 'CN';

    public function next(int $organisationId, string $type, int $year): string
    {
        return DB::transaction(function () use ($organisationId, $type, $year): string {
            $now = Carbon::now();

            DB::table('number_sequences')->insertOrIgnore([
                'organisation_id' => $organisationId,
                'type' => $type,
                'year' => $year,
                'last_number' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $sequence = DB::table('number_sequences')
                ->where(['organisation_id' => $organisationId, 'type' => $type, 'year' => $year])
                ->lockForUpdate()
                ->first();

            $next = (int) $sequence->last_number + 1;

            DB::table('number_sequences')
                ->where('id', $sequence->id)
                ->update(['last_number' => $next, 'updated_at' => $now]);

            return sprintf('%s-%d-%04d', $type, $year, $next);
        });
    }
}
