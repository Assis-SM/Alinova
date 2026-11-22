<?php

namespace Tests\Support;

use App\Models\Membership;
use App\Models\Role;
use App\Models\Style;
use App\Models\Tenant;
use App\Models\User;

/**
 * Fixtures for the tenancy tests.
 *
 * Written on the platform connection: creating a tenant or a membership through
 * the runtime role would need a context that does not exist yet, which is the
 * whole point of the policies being tested.
 */
final class TenantFixture
{
    private static int $sequence = 0;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public static function tenant(array $attributes = []): Tenant
    {
        $connection = (string) config('alinova.connections.platform');
        self::$sequence++;

        $style = Style::on($connection)->create([
            'logo_uri' => '/logo.svg',
            'primary_color' => '#d2af37',
            'secondary_color' => '#30384d',
            'label' => $attributes['label'] ?? 'Consultoria '.self::$sequence,
        ]);

        return Tenant::on($connection)->create(array_merge([
            'name' => 'Consultoria '.self::$sequence,
            'slug' => 'consultoria-'.self::$sequence,
            'style_id' => $style->getKey(),
            'status' => 'active',
        ], array_diff_key($attributes, ['label' => null])));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    /**
     * Defaults to a CONSULTANT: since plan 01-04 an administrator without a
     * solved second factor is refused on privileged routes (RNF-002), and a
     * tenancy test that accidentally created an administrator would be testing
     * the MFA gate instead of the tenant context. Tests that need an
     * administrator ask for one explicitly.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function role(array $attributes = []): Role
    {
        $connection = (string) config('alinova.connections.platform');
        $code = (string) ($attributes['code'] ?? 'consultant');
        $tenantId = $attributes['tenant_id'] ?? null;

        // System roles are unique per code (roles_system_code_key), so the
        // fixture reuses the one this database already has rather than trying
        // to create a second one on the next membership.
        return Role::on($connection)->firstOrCreate(
            ['tenant_id' => $tenantId, 'code' => $code],
            array_merge([
                'name' => 'Consultor',
                'desc' => 'Acesso aos estabelecimentos atribuídos',
                'is_system' => $tenantId === null,
            ], $attributes),
        );
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public static function membership(User|int $user, Tenant|int $tenant, ?Role $role = null, array $attributes = []): Membership
    {
        $connection = (string) config('alinova.connections.platform');
        $role ??= self::role();

        return Membership::on($connection)->create(array_merge([
            'user_id' => $user instanceof User ? $user->getKey() : $user,
            'tenant_id' => $tenant instanceof Tenant ? $tenant->getKey() : $tenant,
            'role_id' => $role->getKey(),
            'technical_responsible' => false,
            'type' => 'consultant',
            'status' => 'active',
        ], $attributes));
    }
}
