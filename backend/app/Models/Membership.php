<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * User ↔ tenant. This is the table that makes one person able to serve two
 * consultancies (D-23), and the table the switcher reads.
 *
 * The RT designation is a legal flag on the membership, not an RBAC role
 * (ENG: "the Technical Responsible is a legal designation") — which is why it
 * is a boolean here and a role is a separate row.
 */
class Membership extends Model
{
    protected $table = 'memberships';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'tenant_id' => 'integer',
            'role_id' => 'integer',
            'technical_responsible' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * Only an accepted membership grants anything. A row still in `invited`
     * is a pending offer — it must not put a consultancy in the switcher or
     * authorise a tenant switch (plan 01-06 owns the transition).
     */
    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
