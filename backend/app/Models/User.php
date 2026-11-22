<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'status'])]
#[Hidden(['password', 'remember_token', 'mfa_secret', 'invite_token_hash'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'invite_expires_at' => 'datetime',
            'invite_accepted_at' => 'datetime',
            'locked_until' => 'datetime',
            'last_login_at' => 'datetime',
            'mfa_enabled' => 'boolean',
            'failed_attempts' => 'integer',
        ];
    }

    /**
     * Sessions issued to this user. Revoking a row ends that session on any
     * device (RF-005).
     */
    public function authSessions(): HasMany
    {
        return $this->hasMany(AuthSession::class);
    }

    /**
     * The consultancies this person belongs to. Membership is where tenancy
     * lives; `users` itself carries no tenant.
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /**
     * Whether this person administers any consultancy.
     *
     * RNF-002 makes a second factor mandatory for administrators and optional
     * for consultants, so this predicate decides who is forced to enrol. It
     * reads the ROLE CODE rather than a column on `users`: the role is the
     * authority, and a boolean here would be one more thing to keep in step.
     *
     * Platform administration is deliberately absent: `/admin` is its own
     * authentication environment with its own guard (plan 01-05).
     */
    public function isAdministrator(): bool
    {
        return $this->memberships()
            ->where('memberships.status', 'active')
            ->join('roles', 'roles.id', '=', 'memberships.role_id')
            ->whereIn('roles.code', ['admin', 'tenant_admin', 'owner'])
            ->exists();
    }

    /**
     * Only an `active` identity may authenticate. `invite_pending` holds a
     * future identity with no usable password; `disabled` is a deactivated
     * member, whose live sessions are revoked separately.
     */
    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
