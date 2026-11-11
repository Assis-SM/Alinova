<?php

namespace App\Data;

use Carbon\CarbonImmutable;

/**
 * The single row `app.session_lookup()` returns.
 *
 * Resolving a cookie to its session happens before any user context exists, so
 * the SELECT policy on `auth_sessions` cannot be used to find the row. This
 * object carries exactly what the request path needs to decide whether the
 * caller may continue.
 */
final readonly class SessionSnapshot
{
    public function __construct(
        public int $userId,
        public ?int $tenantId,
        public CarbonImmutable $expiresAt,
        public ?CarbonImmutable $revokedAt,
        public bool $mfaSatisfied,
        public string $scope,
    ) {}

    /**
     * @param  object{user_id: int|string, tenant_id: int|string|null, expires_at: string, revoked_at: ?string, mfa_satisfied: bool, scope: string}  $row
     */
    public static function fromRow(object $row): self
    {
        return new self(
            userId: (int) $row->user_id,
            tenantId: $row->tenant_id === null ? null : (int) $row->tenant_id,
            expiresAt: CarbonImmutable::parse($row->expires_at),
            revokedAt: $row->revoked_at === null ? null : CarbonImmutable::parse($row->revoked_at),
            mfaSatisfied: (bool) $row->mfa_satisfied,
            scope: (string) $row->scope,
        );
    }

    public function isUsable(?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now();

        return $this->revokedAt === null && $this->expiresAt->greaterThan($now);
    }

    public function isTenantSession(): bool
    {
        return $this->scope === 'tenant';
    }

    public function isPlatformSession(): bool
    {
        return $this->scope === 'platform';
    }
}
