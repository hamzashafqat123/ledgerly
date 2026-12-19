<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToOrganisation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only record of a change. Never updated or deleted by the application.
 *
 * @property int $id
 * @property int $organisation_id
 * @property int|null $user_id
 * @property string $event
 * @property string $auditable_type
 * @property int $auditable_id
 * @property int|null $invoice_id
 * @property array<string, mixed>|null $before
 * @property array<string, mixed>|null $after
 * @property string|null $ip_address
 * @property CarbonImmutable $created_at
 */
#[Fillable(['organisation_id', 'user_id', 'event', 'auditable_type', 'auditable_id', 'invoice_id', 'before', 'after', 'ip_address'])]
class AuditLog extends Model
{
    use BelongsToOrganisation;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array', 'created_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Audit log entries are append-only.'));
        static::deleting(fn () => throw new \LogicException('Audit log entries are append-only.'));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
