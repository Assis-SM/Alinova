<?php

namespace App\Console\Commands;

use App\Models\Membership;
use App\Models\Role;
use App\Models\Style;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Provision the identities the tenancy end-to-end test needs: one person in a
 * single consultancy (the switcher must be absent) and one person in two (the
 * switcher must work).
 *
 * Development only. It refuses to run in production because it creates known
 * e-mail addresses with a shared password — which is exactly what a demo needs
 * and exactly what a deployed platform must never have.
 *
 * Everything is written on the platform connection: the runtime role cannot
 * create a tenant or a membership without a context that does not exist yet.
 */
final class TenancyDemoData extends Command
{
    protected $signature = 'tenancy:demo-data
                            {--password= : Shared password for the demo identities (minimum 8 characters)}';

    protected $description = 'Provision the tenancy demo identities and consultancies (development only)';

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('Refusing to create demo identities in production.');

            return self::FAILURE;
        }

        $password = (string) $this->option('password');

        if (mb_strlen($password) < 8) {
            $this->error('--password must be at least 8 characters.');

            return self::FAILURE;
        }

        $connection = (string) config('alinova.connections.platform');

        $role = Role::on($connection)->firstOrCreate(
            ['tenant_id' => null, 'code' => 'consultant'],
            [
                'name' => 'Consultor',
                'desc' => 'Acesso aos estabelecimentos atribuídos',
                'is_system' => true,
            ],
        );

        $alfa = $this->tenant($connection, 'Consultoria Alfa', 'consultoria-alfa');
        $zulu = $this->tenant($connection, 'Zulu Consultoria', 'zulu-consultoria');

        $single = $this->user($connection, 'uma@consultoria.test', 'Uma Consultoria', $password);
        $double = $this->user($connection, 'duas@consultoria.test', 'Duas Consultorias', $password);

        $this->membership($connection, $single, $alfa, $role);
        $this->membership($connection, $double, $alfa, $role);
        $this->membership($connection, $double, $zulu, $role);

        $this->info('Demo tenancy ready:');
        $this->line('  uma@consultoria.test  -> 1 membership (switcher must be absent)');
        $this->line('  duas@consultoria.test -> 2 memberships (switcher must work)');

        return self::SUCCESS;
    }

    private function tenant(string $connection, string $name, string $slug): Tenant
    {
        $style = Style::on($connection)->firstOrCreate(
            ['label' => $name],
            [
                'logo_uri' => '/logo.svg',
                'primary_color' => '#d2af37',
                'secondary_color' => '#30384d',
            ],
        );

        return Tenant::on($connection)->firstOrCreate(
            ['slug' => $slug],
            [
                'name' => $name,
                'style_id' => $style->getKey(),
                'status' => 'active',
            ],
        );
    }

    private function user(string $connection, string $email, string $name, string $password): User
    {
        $user = User::on($connection)->firstOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => $password,
                'status' => 'active',
            ],
        );

        // Keep the demo password current across runs without logging it.
        $user->forceFill(['password' => $password, 'status' => 'active'])->save();
        $user->forceFill(['invite_accepted_at' => now()])->save();

        return $user;
    }

    private function membership(string $connection, User $user, Tenant $tenant, Role $role): void
    {
        // updateOrCreate, not firstOrCreate: re-running this command must be
        // able to CORRECT an existing membership (the role changed from admin
        // to consultant when the second factor became mandatory for admins).
        Membership::on($connection)->updateOrCreate(
            ['user_id' => $user->getKey(), 'tenant_id' => $tenant->getKey()],
            [
                'role_id' => $role->getKey(),
                'technical_responsible' => false,
                'type' => 'consultant',
                'status' => 'active',
            ],
        );
    }
}
