<?php

use App\Models\AuthSession;
use App\Models\User;
use App\Services\RlsContext;
use Tests\Support\ScratchDatabase;
use Tests\Support\TenantFixture;
use Tests\Support\UserFixture;

/**
 * Switching consultancies (D-22, D-23, RF-005).
 *
 * The four behaviours below are the ones an attacker cares about: the previous
 * token must die, a foreign tenant must be refused before anything rotates,
 * switching to the active tenant must not log the user out, and replaying the
 * old token must fail.
 */

/**
 * @return array{0: AuthSession, 1: string}
 */
function issueTenantSession(int $userId, ?int $tenantId): array
{
    return app(RlsContext::class)->as($userId, null, function () use ($userId, $tenantId): array {
        $user = User::query()->findOrFail($userId);

        return AuthSession::issue($user, $tenantId, 'tenant');
    });
}

function sessionCookieName(): string
{
    return (string) config('alinova.session.cookie', 'alinova_session');
}

it('rotates the session on switch so the previous token no longer resolves', function () {
    ScratchDatabase::run(function (): void {
        $user = UserFixture::create(['email' => 'switch@example.test']);
        $alfa = TenantFixture::tenant(['name' => 'Alfa Consultoria']);
        $beta = TenantFixture::tenant(['name' => 'Beta Consultoria']);

        TenantFixture::membership($user, $alfa);
        TenantFixture::membership($user, $beta);

        [, $token] = issueTenantSession($user->id, $alfa->id);

        $response = $this->withCredentials()
            ->withUnencryptedCookie(sessionCookieName(), $token)
            ->postJson('/api/v1/tenancy/switch', ['tenant_id' => $beta->id]);

        $response->assertStatus(200)
            ->assertJsonPath('switched', true)
            ->assertJsonPath('tenant_id', $beta->id);

        $newToken = $response->getCookie(sessionCookieName(), false)?->getValue();

        expect($newToken)->toBeString()->not->toBe($token);

        // A captured pre-switch cookie is already dead (T-01-13).
        $this->withCredentials()
            ->withUnencryptedCookie(sessionCookieName(), (string) $token)
            ->getJson('/api/v1/me')
            ->assertStatus(401);

        // The new cookie is live and carries the new tenant.
        $this->withCredentials()
            ->withUnencryptedCookie(sessionCookieName(), (string) $newToken)
            ->getJson('/api/v1/me')
            ->assertStatus(200)
            ->assertJsonPath('active_tenant_id', $beta->id);
    });
});

it('refuses a tenant the user holds no membership in and leaves the session alone', function () {
    ScratchDatabase::run(function (): void {
        $user = UserFixture::create(['email' => 'foreign@example.test']);
        $outsider = UserFixture::create(['email' => 'outsider@example.test']);
        $alfa = TenantFixture::tenant(['name' => 'Alfa Consultoria']);
        $beta = TenantFixture::tenant(['name' => 'Beta Consultoria']);

        TenantFixture::membership($user, $alfa);
        TenantFixture::membership($outsider, $beta);

        [, $token] = issueTenantSession($user->id, $alfa->id);

        $this->withCredentials()
            ->withUnencryptedCookie(sessionCookieName(), $token)
            ->postJson('/api/v1/tenancy/switch', ['tenant_id' => $beta->id])
            ->assertStatus(403)
            ->assertJsonPath('code', 'tenancy.error_not_a_member');

        // 403 BEFORE rotation: the old session is still usable (T-01-10).
        $this->withCredentials()
            ->withUnencryptedCookie(sessionCookieName(), $token)
            ->getJson('/api/v1/me')
            ->assertStatus(200)
            ->assertJsonPath('active_tenant_id', $alfa->id);
    });
});

it('is idempotent when switching to the tenant already active', function () {
    ScratchDatabase::run(function (): void {
        $user = UserFixture::create(['email' => 'idem@example.test']);
        $alfa = TenantFixture::tenant(['name' => 'Alfa Consultoria']);

        TenantFixture::membership($user, $alfa);

        [, $token] = issueTenantSession($user->id, $alfa->id);

        $before = AuthSession::on((string) config('alinova.connections.platform'))->count();

        $this->withCredentials()
            ->withUnencryptedCookie(sessionCookieName(), $token)
            ->postJson('/api/v1/tenancy/switch', ['tenant_id' => $alfa->id])
            ->assertStatus(200)
            ->assertJsonPath('switched', false)
            ->assertJsonPath('reason', 'already_active');

        $after = AuthSession::on((string) config('alinova.connections.platform'))->count();

        expect($after)->toBe($before);

        // No rotation means the same token still works.
        $this->withCredentials()
            ->withUnencryptedCookie(sessionCookieName(), $token)
            ->getJson('/api/v1/me')
            ->assertStatus(200);
    });
});

it('treats a replayed token as dead after the first switch wins', function () {
    ScratchDatabase::run(function (): void {
        $user = UserFixture::create(['email' => 'race@example.test']);
        $alfa = TenantFixture::tenant(['name' => 'Alfa Consultoria']);
        $beta = TenantFixture::tenant(['name' => 'Beta Consultoria']);

        TenantFixture::membership($user, $alfa);
        TenantFixture::membership($user, $beta);

        [, $token] = issueTenantSession($user->id, $alfa->id);

        $this->withCredentials()
            ->withUnencryptedCookie(sessionCookieName(), $token)
            ->postJson('/api/v1/tenancy/switch', ['tenant_id' => $beta->id])
            ->assertStatus(200);

        // The second request arrives with the same (now revoked) token.
        $this->withCredentials()
            ->withUnencryptedCookie(sessionCookieName(), $token)
            ->postJson('/api/v1/tenancy/switch', ['tenant_id' => $alfa->id])
            ->assertStatus(401);
    });
});

it('lists the memberships the switcher renders, ordered by tenant name', function () {
    ScratchDatabase::run(function (): void {
        $user = UserFixture::create(['email' => 'list@example.test']);
        $zulu = TenantFixture::tenant(['name' => 'Zulu Consultoria']);
        $alfa = TenantFixture::tenant(['name' => 'Alfa Consultoria']);

        TenantFixture::membership($user, $zulu);
        TenantFixture::membership($user, $alfa);

        [, $token] = issueTenantSession($user->id, $zulu->id);

        $response = $this->withCredentials()
            ->withUnencryptedCookie(sessionCookieName(), $token)
            ->getJson('/api/v1/memberships')
            ->assertStatus(200)
            ->assertJsonCount(2, 'memberships')
            ->assertJsonPath('memberships.0.tenant_name', 'Alfa Consultoria')
            ->assertJsonPath('memberships.1.tenant_name', 'Zulu Consultoria')
            ->assertJsonPath('active_tenant_id', $zulu->id);

        expect($response->json('memberships.0.tenant_slug'))->toBe($alfa->slug)
            ->and($response->json('memberships.0'))->toHaveKeys([
                'id', 'tenant_id', 'tenant_name', 'tenant_slug', 'tenant_label', 'role', 'technical_responsible',
            ]);
    });
});

it('neither offers nor accepts a consultancy whose membership is still invited', function () {
    ScratchDatabase::run(function (): void {
        $user = UserFixture::create(['email' => 'pending@example.test']);
        $accepted = TenantFixture::tenant(['name' => 'Alfa Consultoria']);
        $invited = TenantFixture::tenant(['name' => 'Beta Consultoria']);

        TenantFixture::membership($user, $accepted);
        // A pending offer: the row exists, the access does not (owner decision
        // 2026-11-20 — only ACTIVE memberships count).
        TenantFixture::membership($user, $invited, null, ['status' => 'invited']);

        [, $token] = issueTenantSession($user->id, $accepted->id);

        $this->withCredentials()
            ->withUnencryptedCookie(sessionCookieName(), $token)
            ->getJson('/api/v1/memberships')
            ->assertStatus(200)
            ->assertJsonCount(1, 'memberships')
            ->assertJsonPath('memberships.0.tenant_name', 'Alfa Consultoria');

        $this->withCredentials()
            ->withUnencryptedCookie(sessionCookieName(), $token)
            ->postJson('/api/v1/tenancy/switch', ['tenant_id' => $invited->id])
            ->assertStatus(403)
            ->assertJsonPath('code', 'tenancy.error_not_a_member');
    });
});
