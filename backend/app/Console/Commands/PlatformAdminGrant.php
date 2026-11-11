<?php

namespace App\Console\Commands;

use App\Models\PlatformAdmin;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * `php artisan platform:admin {email}`
 *
 * Grants platform authority. Idempotent by design: repeating it is a no-op
 * rather than an error (RF-001 adjacency), and a previously revoked grant is
 * reactivated in place rather than duplicated — `user_id` is the primary key,
 * and revocation is the only removal mechanism.
 *
 * The write runs on the platform connection because the runtime role holds
 * SELECT only on `platform_admins` (D-27).
 */
final class PlatformAdminGrant extends Command
{
    protected $signature = 'platform:admin {email : The user to grant platform authority}';

    protected $description = 'Grant platform administrator authority to an existing user';

    public function handle(): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $connection = (string) config('alinova.connections.platform');

        $user = User::on($connection)->where('email', 'ilike', $email)->first();

        if ($user === null) {
            $this->error("No user with e-mail {$email}. Create it first with `php artisan user:create`.");

            return self::FAILURE;
        }

        $admin = PlatformAdmin::on($connection)->firstOrNew(['user_id' => $user->id]);

        if ($admin->exists && $admin->revoked_at === null) {
            $this->info("User #{$user->id} <{$user->email}> is already a platform administrator. Nothing to do.");

            return self::SUCCESS;
        }

        $reactivating = $admin->exists;

        $admin->fill([
            'granted_by' => null,
            'granted_at' => now(),
            'revoked_at' => null,
        ])->save();

        $this->info($reactivating
            ? "Platform authority restored for user #{$user->id} <{$user->email}>."
            : "User #{$user->id} <{$user->email}> is now a platform administrator.");

        return self::SUCCESS;
    }
}
