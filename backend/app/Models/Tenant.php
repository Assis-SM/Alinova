<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The consultancy — the tenant and the paying customer. Its branding lives in
 * `styles` (hence `style_id`), and its `slug` is what the URL segment carries.
 *
 * There is deliberately no global scope on this model: RLS is the boundary,
 * and hiding it behind Eloquent would make the isolation suite test the wrong
 * layer.
 */
class Tenant extends Model
{
    protected $table = 'tenants';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'style_id' => 'integer',
            'contact' => 'array',
        ];
    }

    public function style(): BelongsTo
    {
        return $this->belongsTo(Style::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
