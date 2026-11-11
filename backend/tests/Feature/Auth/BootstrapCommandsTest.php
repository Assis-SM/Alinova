<?php

use App\Models\PlatformAdmin;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Tests\Support\ScratchDatabase;

/*
 * The bootstrap commands are the only way to create the first identity and the
 * first platform administrator (D-28): no seeded password in the repository, no
 * self-registration path. They are exercised against a real, disposable
 * database so the platform-connection writes and the RLS policies are proven,
 * not assumed.
 */

it('creates an active identity that can authenticate', function () {
    ScratchDatabase::run(function () {
        $exit = Artisan::call('user:create', [
            'email' => 'ana@example.test',
            '--name' => 'Ana Silva',
            '--password' => 'correct-horse-battery',
        ]);

        expect($exit)->toBe(0);

        $user = User::on((string) config('alinova.connections.platform'))
            ->where('email', 'ana@example.test')
            ->sole();

        expect($user->name)->toBe('Ana Silva')
            ->and($user->status)->toBe('active')
            ->and(Hash::check('correct-horse-battery', $user->password))->toBeTrue()
            ->and($user->invite_accepted_at)->not->toBeNull();
    });
});

it('refuses a duplicate e-mail and refuses a short password', function () {
    ScratchDatabase::run(function () {
        Artisan::call('user:create', [
            'email' => 'ana@example.test',
            '--password' => 'correct-horse-battery',
        ]);

        expect(Artisan::call('user:create', [
            'email' => 'ANA@example.test',
            '--password' => 'correct-horse-battery',
        ]))->not->toBe(0);

        expect(Artisan::call('user:create', [
            'email' => 'short@example.test',
            '--password' => 'short',
        ]))->not->toBe(0);

        expect(User::on((string) config('alinova.connections.platform'))->count())->toBe(1);
    });
});

it('grants platform authority idempotently and can restore it', function () {
    ScratchDatabase::run(function () {
        Artisan::call('user:create', [
            'email' => 'ana@example.test',
            '--password' => 'correct-horse-battery',
        ]);

        $platform = (string) config('alinova.connections.platform');
        $user = User::on($platform)->where('email', 'ana@example.test')->sole();

        expect(Artisan::call('platform:admin', ['email' => 'ana@example.test']))->toBe(0);

        // Repeating it is a no-op, not an error, and not a second row.
        expect(Artisan::call('platform:admin', ['email' => 'ana@example.test']))->toBe(0);

        expect(PlatformAdmin::on($platform)->count())->toBe(1);

        // Revocation is the only removal mechanism; a later grant restores it
        // in place because user_id is the primary key.
        PlatformAdmin::on($platform)->where('user_id', $user->id)->update(['revoked_at' => now()]);

        expect(Artisan::call('platform:admin', ['email' => 'ana@example.test']))->toBe(0);

        $admin = PlatformAdmin::on($platform)->where('user_id', $user->id)->sole();

        expect($admin->revoked_at)->toBeNull()
            ->and($admin->granted_at)->not->toBeNull()
            ->and(PlatformAdmin::on($platform)->count())->toBe(1);
    });
});

it('refuses to grant platform authority to an unknown e-mail', function () {
    ScratchDatabase::run(function () {
        expect(Artisan::call('platform:admin', ['email' => 'nobody@example.test']))->not->toBe(0);

        expect(PlatformAdmin::on((string) config('alinova.connections.platform'))->count())->toBe(0);
    });
});
