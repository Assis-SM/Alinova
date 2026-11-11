<?php

namespace App\Data;

use Carbon\CarbonImmutable;

/**
 * The single row `app.login_lookup()` returns.
 *
 * Credentials are resolved before a tenant exists, which is the one place the
 * users policy cannot help. The function returns only the columns the login
 * path needs, and this object is that contract in PHP: no `name`, no timestamps,
 * nothing that would make it a general-purpose user reader.
 */
final readonly class LoginSnapshot
{
    public function __construct(
        public int $id,
        public string $email,
        public string $passwordHash,
        public string $status,
        public int $failedAttempts,
        public ?CarbonImmutable $lockedUntil,
        public bool $mfaEnabled,
    ) {}

    /**
     * @param  object{id: int|string, email: string, password: string, status: string, failed_attempts: int|string, locked_until: ?string, mfa_enabled: bool}  $row
     */
    public static function fromRow(object $row): self
    {
        return new self(
            id: (int) $row->id,
            email: (string) $row->email,
            passwordHash: (string) $row->password,
            status: (string) $row->status,
            failedAttempts: (int) $row->failed_attempts,
            lockedUntil: $row->locked_until === null
                ? null
                : CarbonImmutable::parse($row->locked_until),
            mfaEnabled: (bool) $row->mfa_enabled,
        );
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isLocked(?CarbonImmutable $now = null): bool
    {
        return $this->lockedUntil !== null
            && $this->lockedUntil->greaterThan($now ?? CarbonImmutable::now());
    }
}
