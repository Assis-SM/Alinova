<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A role is either a system role (`tenant_id` is null, readable by every
 * tenant) or a tenant-defined one. Custom roles are an Enterprise feature and
 * belong to a later phase; the model exists now because memberships point at
 * it and the switcher needs the role's name.
 */
class Role extends Model
{
    protected $table = 'roles';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tenant_id' => 'integer',
            'is_system' => 'boolean',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
