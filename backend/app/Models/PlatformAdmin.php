<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Platform authority: the third level of the memberships family.
 *
 *   memberships          user <-> tenant
 *   company_assignments  user <-> tenant <-> company
 *   platform_admins      user <-> platform
 *
 * The runtime role holds SELECT only here, and every write runs on the platform
 * connection (D-27). That is why the flag is a table and not a boolean on
 * `users`: the runtime role can update its own user row, so a boolean would be
 * self-grantable.
 *
 * `user_id` is the primary key, so the model is non-incrementing.
 *
 * @property int $user_id
 * @property int|null $granted_by
 * @property \Illuminate\Support\Carbon $granted_at
 * @property \Illuminate\Support\Carbon|null $revoked_at
 */
class PlatformAdmin extends Model
{
    protected $table = 'platform_admins';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'granted_by' => 'integer',
            'granted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Rows that currently grant platform authority (revocation is the only
     * removal mechanism; nothing here is ever deleted).
     */
    public function scopeLive(Builder $query): Builder
    {
        return $query->whereNull('revoked_at');
    }
}
