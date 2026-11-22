<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * One row per issued session — the inventory that makes "deactivation kills
 * that member's sessions immediately" (RF-005) possible.
 *
 * The table stores only `token_hash`. The plaintext token exists in the client
 * cookie and nowhere else (D-10), so a database dump yields no usable session.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $tenant_id
 * @property string $token_hash
 * @property string|null $ip
 * @property string|null $user_agent
 * @property \Illuminate\Support\Carbon $expires_at
 * @property \Illuminate\Support\Carbon|null $revoked_at
 * @property bool $mfa_satisfied
 * @property string $scope
 */
class AuthSession extends Model
{
    protected $table = 'auth_sessions';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'tenant_id' => 'integer',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'mfa_satisfied' => 'boolean',
            // The second factor's per-session state: the TOTP step that last
            // succeeded, the failure count, and the lock window. Without these
            // casts `mfa_locked_until` arrives as a raw string and the lock
            // check explodes at runtime.
            'mfa_last_step' => 'integer',
            'mfa_failed_attempts' => 'integer',
            'mfa_locked_until' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Issue a session and hand back the plaintext token exactly once.
     *
     * The caller is responsible for delivering the token to the client and for
     * running this inside a transaction that set `app.user_id` — the insert
     * policy on `auth_sessions` requires that context, which is what keeps a
     * session row from being created for somebody else.
     *
     * @return array{0: self, 1: string}
     */
    public static function issue(User $user, ?int $tenantId = null, string $scope = 'tenant'): array
    {
        $plainToken = Str::random(64);

        $session = static::query()->create([
            'user_id' => $user->getKey(),
            'tenant_id' => $tenantId,
            'token_hash' => hash('sha256', $plainToken),
            'expires_at' => now()->addHours((int) config('alinova.session.lifetime_hours', 8)),
            'mfa_satisfied' => false,
            'scope' => $scope,
            'ip' => request()->ip(),
            'user_agent' => Str::limit((string) request()->userAgent(), 1000, ''),
        ]);

        return [$session, $plainToken];
    }

    /**
     * The hash a token is looked up by. One definition, so the write path and
     * the read path cannot drift apart.
     */
    public static function hashToken(string $plainToken): string
    {
        return hash('sha256', $plainToken);
    }

    public function isLive(): bool
    {
        return $this->revoked_at === null && $this->expires_at->isFuture();
    }
}
