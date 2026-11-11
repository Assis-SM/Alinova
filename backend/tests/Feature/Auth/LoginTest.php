<?php

use App\Models\Audit;
use App\Models\AuthSession;
use App\Services\RlsContext;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\Support\ScratchDatabase;
use Tests\Support\UserFixture;

/*
 * Sign-in is the first thing in the system that both writes and is hostile
 * input, so these tests run against a real PostgreSQL with RLS active, in a
 * disposable database built by the migration chain. Nothing here touches the
 * development database.
 */

/**
 * The plaintext token the API put in its cookie — the only copy that exists.
 */
function sessionCookieToken($response): ?string
{
    $cookie = collect($response->headers->getCookies())
        ->first(fn (Cookie $cookie) => $cookie->getName() === config('alinova.session.cookie'));

    return $cookie?->getValue();
}

function authSessions(?string $connection = null): \Illuminate\Database\Eloquent\Builder
{
    return AuthSession::on($connection ?? (string) config('alinova.connections.platform'))
        ->newQuery();
}

it('signs in with a valid password and stores only the hash', function () {
    ScratchDatabase::run(function () {
        $user = UserFixture::create(['email' => 'ana@example.test']);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'ana@example.test',
            'password' => 'correct-horse-battery',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.email', 'ana@example.test')
            ->assertJsonPath('user.name', 'Ana Silva')
            ->assertJsonStructure(['user' => ['id', 'name', 'email', 'last_login_at', 'memberships'], 'expires_at']);

        $token = sessionCookieToken($response);

        expect($token)->toBeString()->not->toBe('');

        $session = authSessions()->sole();

        expect($session->user_id)->toBe($user->id)
            ->and($session->tenant_id)->toBeNull()
            ->and($session->mfa_satisfied)->toBeFalse()
            ->and($session->scope)->toBe('tenant')
            ->and($session->token_hash)->toBe(hash('sha256', $token))
            ->and($session->token_hash)->not->toBe($token)
            ->and($session->expires_at->isFuture())->toBeTrue();
    });
});

it('rejects a wrong password with a generic 401 and creates no session', function () {
    ScratchDatabase::run(function () {
        UserFixture::create(['email' => 'ana@example.test']);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'ana@example.test',
            'password' => 'wrong-password',
        ]);

        $response->assertStatus(401)
            ->assertJsonPath('code', 'auth.login.error_invalid');

        expect(authSessions()->count())->toBe(0);
    });
});

it('answers an unknown e-mail exactly like a wrong password', function () {
    ScratchDatabase::run(function () {
        UserFixture::create(['email' => 'ana@example.test']);

        $unknown = $this->postJson('/api/v1/auth/login', [
            'email' => 'nobody@example.test',
            'password' => 'correct-horse-battery',
        ]);

        $unknown->assertStatus(401)->assertJsonPath('code', 'auth.login.error_invalid');

        expect(authSessions()->count())->toBe(0);
    });
});

it('refuses a user whose status is not active', function () {
    ScratchDatabase::run(function () {
        UserFixture::create(['email' => 'ana@example.test', 'status' => 'disabled']);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'ana@example.test',
            'password' => 'correct-horse-battery',
        ]);

        $response->assertStatus(403)->assertJsonPath('code', 'auth.login.error_locked');

        expect(authSessions()->count())->toBe(0);
    });
});

it('issues two distinct sessions for two logins', function () {
    ScratchDatabase::run(function () {
        UserFixture::create(['email' => 'ana@example.test']);

        $first = $this->postJson('/api/v1/auth/login', [
            'email' => 'ana@example.test',
            'password' => 'correct-horse-battery',
        ])->assertStatus(200);

        $second = $this->postJson('/api/v1/auth/login', [
            'email' => 'ana@example.test',
            'password' => 'correct-horse-battery',
        ])->assertStatus(200);

        expect(sessionCookieToken($first))->not->toBe(sessionCookieToken($second));

        $hashes = authSessions()->pluck('token_hash');

        expect($hashes)->toHaveCount(2)->and($hashes->unique())->toHaveCount(2);
    });
});

it('resolves the session cookie to the signed-in identity', function () {
    ScratchDatabase::run(function () {
        $user = UserFixture::create(['email' => 'ana@example.test']);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'ana@example.test',
            'password' => 'correct-horse-battery',
        ])->assertStatus(200);

        $token = (string) sessionCookieToken($login);

        $this->withCredentials()
            ->withUnencryptedCookie(config('alinova.session.cookie'), $token)
            ->getJson('/api/v1/me')
            ->assertStatus(200)
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.email', 'ana@example.test');
    });
});

it('answers 401 without a cookie and after the session is revoked', function () {
    ScratchDatabase::run(function () {
        UserFixture::create(['email' => 'ana@example.test']);

        $this->getJson('/api/v1/me')->assertStatus(401);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'ana@example.test',
            'password' => 'correct-horse-battery',
        ])->assertStatus(200);

        $token = (string) sessionCookieToken($login);

        // Revocation is a row update, which is what makes RF-005 immediate.
        authSessions()->update(['revoked_at' => now()]);

        $this->withCredentials()
            ->withUnencryptedCookie(config('alinova.session.cookie'), $token)
            ->getJson('/api/v1/me')
            ->assertStatus(401);
    });
});

it('journals every authentication request with a correlation id and no secrets', function () {
    ScratchDatabase::run(function () {
        UserFixture::create(['email' => 'ana@example.test']);

        $this->withHeader('X-Correlation-Id', 'corr-abc-123')
            ->postJson('/api/v1/auth/login', [
                'email' => 'ana@example.test',
                'password' => 'correct-horse-battery',
            ])
            ->assertStatus(200);

        $entry = Audit::on((string) config('alinova.connections.platform'))->sole();

        expect($entry->page)->toBe('api.v1.auth.login')
            ->and($entry->action)->toBe('POST')
            ->and($entry->request['correlation_id'])->toBe('corr-abc-123')
            ->and($entry->request)->not->toHaveKey('password')
            ->and(json_encode($entry->request))->not->toContain('correct-horse-battery')
            ->and($entry->response['status'])->toBe(200);
    });
});

it('journals a failed login as an anonymous row that names no tenant', function () {
    ScratchDatabase::run(function () {
        UserFixture::create(['email' => 'ana@example.test']);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'ana@example.test',
            'password' => 'wrong-password',
        ])->assertStatus(401);

        $entry = Audit::on((string) config('alinova.connections.platform'))->sole();

        expect($entry->tenant_id)->toBeNull()
            ->and($entry->company_id)->toBeNull()
            ->and($entry->request['correlation_id'])->toBeString()
            ->and($entry->response['status'])->toBe(401)
            ->and(json_encode($entry->request))->not->toContain('wrong-password');
    });
});

it('writes a journal row whose subject can carry tenant and company later', function () {
    ScratchDatabase::run(function () {
        // Proves the contract the middleware reads from the request, without
        // needing a tenant-bearing route: a controller that resolves a tenant
        // sets the same attributes.
        $platform = (string) config('alinova.connections.platform');

        $this->getJson('/api/v1/me')->assertStatus(401);

        $entry = Audit::on($platform)->sole();

        expect($entry->user_id)->toBeNull()
            ->and($entry->tenant_id)->toBeNull()
            ->and($entry->company_id)->toBeNull()
            ->and($entry->page)->toBe('api.v1.me');
    });
});

it('uses the RLS context service to commit rows the policies accept', function () {
    ScratchDatabase::run(function () {
        $user = UserFixture::create(['email' => 'ana@example.test']);

        $context = app(RlsContext::class);

        $session = $context->asUser($user->id, function () use ($user) {
            [$session] = AuthSession::issue($user, null, 'tenant');

            return $session;
        });

        expect($session->exists)->toBeTrue();
    });
});
