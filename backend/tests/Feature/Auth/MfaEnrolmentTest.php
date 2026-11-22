<?php

use App\Models\AuthSession;
use App\Models\BackupCode;
use App\Models\User;
use App\Services\RlsContext;
use App\Support\Totp;
use Tests\Support\ScratchDatabase;
use Tests\Support\UserFixture;

/**
 * Enrolment (D-13, D-14, D-15, D-41).
 *
 * The assertions that matter: a stored secret is not enrolment, the codes are
 * returned once and stored only as hashes, and the session is only marked
 * satisfied by a code that actually verified.
 */

/**
 * @return array{0: AuthSession, 1: string}
 */
function issueEnrolmentSession(int $userId): array
{
    return app(RlsContext::class)->as($userId, null, function () use ($userId): array {
        $user = User::query()->findOrFail($userId);

        return AuthSession::issue($user, null, 'tenant');
    });
}

function mfaSessionCookie(): string
{
    return (string) config('alinova.session.cookie', 'alinova_session');
}

function platformUser(int $id): User
{
    return User::on((string) config('alinova.connections.platform'))->findOrFail($id);
}

it('starts enrolment without enabling mfa', function () {
    ScratchDatabase::run(function (): void {
        $user = UserFixture::create(['email' => 'enrol@example.test']);
        [, $token] = issueEnrolmentSession($user->id);

        $response = $this->withCredentials()
            ->withUnencryptedCookie(mfaSessionCookie(), $token)
            ->postJson('/api/v1/mfa/enrol')
            ->assertStatus(200);

        $secret = (string) $response->json('secret');

        expect($secret)->not->toBeEmpty()
            ->and($response->json('otpauth_uri'))->toStartWith('otpauth://totp/')
            ->and($response->json('otpauth_uri'))->toContain($secret);

        // A secret nobody proved is not enrolment (D-15).
        $fresh = platformUser($user->id);
        expect($fresh->mfa_enabled)->toBeFalse()
            ->and($fresh->mfa_secret)->toBe($secret);
    });
});

it('refuses to enable mfa when the code does not verify', function () {
    ScratchDatabase::run(function (): void {
        $user = UserFixture::create(['email' => 'wrong@example.test']);
        [, $token] = issueEnrolmentSession($user->id);

        $this->withCredentials()
            ->withUnencryptedCookie(mfaSessionCookie(), $token)
            ->postJson('/api/v1/mfa/enrol')
            ->assertStatus(200);

        $this->withCredentials()
            ->withUnencryptedCookie(mfaSessionCookie(), $token)
            ->postJson('/api/v1/mfa/confirm', ['code' => '000000'])
            ->assertStatus(401)
            ->assertJsonPath('code', 'auth.mfa.error_invalid');

        expect(platformUser($user->id)->mfa_enabled)->toBeFalse()
            ->and(BackupCode::on((string) config('alinova.connections.platform'))->count())->toBe(0);
    });
});

it('enables mfa on a valid code and hands out ten codes exactly once', function () {
    ScratchDatabase::run(function (): void {
        $user = UserFixture::create(['email' => 'confirm@example.test']);
        [$session, $token] = issueEnrolmentSession($user->id);

        $secret = (string) $this->withCredentials()
            ->withUnencryptedCookie(mfaSessionCookie(), $token)
            ->postJson('/api/v1/mfa/enrol')
            ->assertStatus(200)
            ->json('secret');

        $totp = app(Totp::class);
        $code = $totp->codeAt($secret, $totp->stepFor());

        $response = $this->withCredentials()
            ->withUnencryptedCookie(mfaSessionCookie(), $token)
            ->postJson('/api/v1/mfa/confirm', ['code' => $code])
            ->assertStatus(200)
            ->assertJsonCount(10, 'backup_codes');

        $plain = $response->json('backup_codes');
        expect($plain)->toHaveCount(10)
            ->and(array_unique($plain))->toHaveCount(10);

        // Stored hashed: the plaintext never reaches the database (D-14).
        $connection = (string) config('alinova.connections.platform');
        $stored = BackupCode::on($connection)->where('user_id', $user->id)->get();

        expect($stored)->toHaveCount(10);
        foreach ($stored as $backupCode) {
            expect($backupCode->code_hash)->not->toBeIn($plain);
            expect($backupCode->code_hash)->toStartWith('$2y$');
            expect($backupCode->used_at)->toBeNull();
        }

        // Proving possession satisfies this session and records the step used.
        $fresh = AuthSession::on($connection)->findOrFail($session->id);
        expect($fresh->mfa_satisfied)->toBeTrue()
            ->and((int) $fresh->mfa_last_step)->toBe($totp->stepFor())
            ->and(platformUser($user->id)->mfa_enabled)->toBeTrue();
    });
});

it('refuses to regenerate backup codes without a valid code', function () {
    ScratchDatabase::run(function (): void {
        $user = UserFixture::create(['email' => 'regen@example.test']);
        [, $token] = issueEnrolmentSession($user->id);

        $this->withCredentials()
            ->withUnencryptedCookie(mfaSessionCookie(), $token)
            ->postJson('/api/v1/mfa/backup-codes/regenerate', ['code' => '123456'])
            ->assertStatus(401)
            ->assertJsonPath('code', 'auth.mfa.error_invalid');
    });
});
