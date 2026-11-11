<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/**
 * `php artisan user:create {email}`
 *
 * Creates an identity that can actually authenticate. It writes on the platform
 * connection because the `users_insert` policy requires a tenant context, and
 * bootstrapping the first platform administrator happens before any tenant
 * exists. That is the same reasoning that put platform authority in its own
 * table (D-27, D-28).
 */
final class CreateUser extends Command
{
    protected $signature = 'user:create
                            {email : The login handle}
                            {--name= : Display name; defaults to the local part of the e-mail}
                            {--password= : Password; prompted for when omitted}';

    protected $description = 'Create an active user identity on the platform connection';

    public function handle(): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->error("Not a valid e-mail address: {$email}");

            return self::FAILURE;
        }

        $connection = (string) config('alinova.connections.platform');

        if (User::on($connection)->where('email', 'ilike', $email)->exists()) {
            $this->error("A user with e-mail {$email} already exists.");

            return self::FAILURE;
        }

        $password = (string) ($this->option('password') ?: $this->secret('Password (minimum 8 characters)'));

        if (mb_strlen($password) < 8) {
            $this->error('The password must be at least 8 characters.');

            return self::FAILURE;
        }

        $name = (string) ($this->option('name') ?: str($email)->before('@'));

        $user = User::on($connection)->create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'status' => 'active',
        ]);

        // Invites carry their own state; an explicitly created identity is
        // active from the first moment so it can sign in immediately.
        $user->forceFill(['invite_accepted_at' => now()])->save();

        $this->info("User #{$user->id} <{$user->email}> created.");

        return self::SUCCESS;
    }
}
