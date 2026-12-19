<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\AuditLog;
use App\Models\Contracts\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

/**
 * Writes who / what / before / after / when / IP for every create, update,
 * status change and delete on an auditable model. Runs inside the same
 * database transaction as the change itself, so the log can't drift from the data.
 */
final class AuditObserver
{
    private const array IGNORED = ['created_at', 'updated_at'];

    public function created(Model&Auditable $model): void
    {
        $this->write($model, $model->auditCreatedEvent(), null, $this->clean($model->attributesToArray()));
    }

    public function updated(Model&Auditable $model): void
    {
        $after = $this->clean($model->getChanges());
        if ($after === []) {
            return;
        }

        // Both sides are raw stored values, so before/after compare like for like.
        $before = Arr::only($model->getRawOriginal(), array_keys($after));

        $event = array_key_exists('status', $after) ? 'status_changed' : 'updated';
        $this->write($model, $event, $before, $after);
    }

    public function deleted(Model&Auditable $model): void
    {
        $this->write($model, 'deleted', $this->clean($model->attributesToArray()), null);
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    private function write(Model&Auditable $model, string $event, ?array $before, ?array $after): void
    {
        AuditLog::query()->create([
            'organisation_id' => $model->auditOrganisationId(),
            'user_id' => Auth::id(),
            'event' => $event,
            'auditable_type' => $model->getMorphClass(),
            'auditable_id' => $model->getKey(),
            'invoice_id' => $model->auditInvoiceId(),
            'before' => $before,
            'after' => $after,
            'ip_address' => Request::ip(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function clean(array $attributes): array
    {
        return Arr::except($attributes, self::IGNORED);
    }
}
