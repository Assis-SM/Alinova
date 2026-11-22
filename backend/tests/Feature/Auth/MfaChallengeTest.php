<?php

use App\Models\AuthSession;
use App\Models\BackupCode;
use App\Models\User;
use App\Services\RlsContext;
use App\Support\BackupCodes;
use App\Support\Totp;
use Tests\Support\ScratchDatabase;
use Tests\Support\TenantFixture;
use Tests\Support\UserFixture;

/**
 * The gate and the challenge (D-08, D-15, RNF-002, RF-001 idempotency).
 *
 * The properties here are the ones plan 01-05 depends on: a half-authenticated
 * session can do nothing privileged, the gate keys on the SESSION rather than
 * the user, a code cannot be replayed, a backup code cannot be spent twice, and
 * guessing is bounded.
 */

/**
 * @return array{0: AuthSession, 1: string}
 */
function issueMfaSession(int $userId, ?int $tenantId = null): array
{
    return app(RlsContext::class)->as($userId, null, function () use ($userId, $tenantId): array {
        $user = User::query()->findOrFail($userId);

        return AuthSession::issue($user, $tenantId, 'tenant');
    });
}

function mfaCookie(): string
{
    return (string) config('alinova.session.cookie', 'alinova_session');
}

/**
 * Enrol the factor directly, the way an administrator who completed enrolment
 * earlier would be found.
 *
 * @return array{0: string, 1: list<string>}
 */
function enrolMfa(User $user): array
{
    $secret = app(Totp::class)->generateSecret();

    $user->forceFill(['mfa_secret' => $secret, 'mfa_enabled' => true])->save();

    $generated = app(BackupCodes::class)->generate();

    foreach ($generated['hashed'] as $hash) {
        BackupCode::on((string) config('alinova.connections.platform'))->create([
            'user_id' => $user->getKey(),
            'code_hash' => $hash,
        ]);
    }

    return [$secret, $generated['plain']];
}

function currentTotpCode(string $secret): string
{
    $totp = app(Totp::class);

    return $totp->codeAt($secret, $totp->stepFor());
}

it('blocks a privileged route for an administrator until the challenge passes', function () {
    ScratchDatabase::run(function (): void {
        $user = UserFixture::create(['email' => 'admin@mfa.test']);
        $tenant = TenantFixture::tenant(['name' => 'Alfa Consultoria']);
        TenantFixture::membership($user, $tenant, TenantFixture::role(['code' => 'admin']));

        [$secret] = enrolMfa($user);

        // A fresh sign-in: enrolled, but this session has not challenged.
        [, $token] = issueMfaSession($user->id, $tenant->id);

        $this->withCredentials()
            ->withUnencryptedCookie(mfaCookie(), $token)
            ->getJson('/api/v1/memberships')
            ->assertStatus(409)
            ->assertJsonPath('code', 'mfa_required')
            ->assertJsonPath('mfa_enrolled', true);

        $this->withCredentials()
            ->withUnencryptedCookie(mfaCookie(), $token)
            ->postJson('/api/v1/mfa/challenge', ['code' => currentTotpCode($secret)])
            ->assertStatus(200)
            ->assertJsonPath('mfa_satisfied', true);

        $this->withCredentials()
            ->withUnencryptedCookie(mfaCookie(), $token)
            ->getJson('/api/v1/memberships')
            ->assertStatus(200);
    });
});

it('never blocks a consultant, who may leave the second factor off', function () {
    ScratchDatabase::run(function (): void {
        $user = UserFixture::create(['email' => 'consultant@mfa.test']);
        $tenant = TenantFixture::tenant(['name' => 'Alfa Consultoria']);
        TenantFixture::membership($user, $tenant, TenantFixture::role([
            'code' => 'consultant',
            'name' => 'Consultor',
            'is_system' => true,
        ]));

        [, $token] = issueMfaSession($user->id, $tenant->id);

        $this->withCredentials()
            ->withUnencryptedCookie(mfaCookie(), $token)
            ->getJson('/api/v1/memberships')
            ->assertStatus(200);
    });
});

it('refuses to replay the same totp code on the same session', function () {
    ScratchDatabase::run(function (): void {
        $user = UserFixture::create(['email' => 'replay@mfa.test']);
        $tenant = TenantFixture::tenant(['name' => 'Alfa Consultoria']);
        TenantFixture::membership($user, $tenant, TenantFixture::role(['code' => 'admin']));

        [$secret] = enrolMfa($user);
        [, $token] = issueMfaSession($user->id, $tenant->id);

        $code = currentTotpCode($secret);

        $this->withCredentials()
            ->withUnencryptedCookie(mfaCookie(), $token)
            ->postJson('/api/v1/mfa/challenge', ['code' => $code])
            ->assertStatus(200);

        // Same six digits, seconds later: the step is already spent.
        $this->withCredentials()
            ->withUnencryptedCookie(mfaCookie(), $token)
            ->postJson('/api/v1/mfa/challenge', ['code' => $code])
            ->assertStatus(401)
            ->assertJsonPath('code', 'auth.mfa.error_invalid');
    });
});

it('accepts a backup code exactly once', function () {
    ScratchDatabase::run(function (): void {
        $user = UserFixture::create(['email' => 'backup@mfa.test']);
        $tenant = TenantFixture::tenant(['name' => 'Alfa Consultoria']);
        TenantFixture::membership($user, $tenant, TenantFixture::role(['code' => 'admin']));

        [, $codes] = enrolMfa($user);
        $code = $codes[0];

        [, $firstToken] = issueMfaSession($user->id, $tenant->id);

        $this->withCredentials()
            ->withUnencryptedCookie(mfaCookie(), $firstToken)
            ->postJson('/api/v1/mfa/challenge', ['backup_code' => $code])
            ->assertStatus(200)
            ->assertJsonPath('method', 'backup_code');

        // A different session still cannot spend the same code again.
        [, $secondToken] = issueMfaSession($user->id, $tenant->id);

        $this->withCredentials()
            ->withUnencryptedCookie(mfaCookie(), $secondToken)
            ->postJson('/api/v1/mfa/challenge', ['backup_code' => $code])
            ->assertStatus(401);

        expect(BackupCode::on((string) config('alinova.connections.platform'))
            ->where('user_id', $user->id)
            ->whereNotNull('used_at')
            ->count())->toBe(1);
    });
});

it('locks the session after five wrong codes', function () {
    ScratchDatabase::run(function (): void {
        $user = UserFixture::create(['email' => 'lock@mfa.test']);
        $tenant = TenantFixture::tenant(['name' => 'Alfa Consultoria']);
        TenantFixture::membership($user, $tenant, TenantFixture::role(['code' => 'admin']));

        enrolMfa($user);
        [, $token] = issueMfaSession($user->id, $tenant->id);

        foreach (range(1, 5) as $attempt) {
            $response = $this->withCredentials()
                ->withUnencryptedCookie(mfaCookie(), $token)
                ->postJson('/api/v1/mfa/challenge', ['code' => '000000']);

            // The fifth attempt flips it to 429: the session is now locked.
            $response->assertStatus($attempt < 5 ? 401 : 429);
        }

        $this->withCredentials()
            ->withUnencryptedCookie(mfaCookie(), $token)
            ->postJson('/api/v1/mfa/challenge', ['code' => '000000'])
            ->assertStatus(429)
            ->assertJsonPath('code', 'auth.mfa.error_locked');
    });
});
