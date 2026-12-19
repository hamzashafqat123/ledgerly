<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The tenant. Every billing record belongs to exactly one organisation.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string $default_currency
 * @property string|null $webhook_url
 * @property string|null $webhook_secret
 */
#[Fillable(['name', 'slug', 'default_currency', 'webhook_url', 'webhook_secret'])]
#[Hidden(['webhook_secret'])]
class Organisation extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return ['webhook_secret' => 'encrypted'];
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
