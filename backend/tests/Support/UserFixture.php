<?php

namespace Tests\Support;

use App\Models\User;

/**
 * Fixtures for the few rows the auth tests need, written on the platform
 * connection: the `users_insert` policy demands a tenant context, and a fixture
 * has none.
 */
final class UserFixture
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public static function create(array $attributes = []): User
    {
        $connection = (string) config('alinova.connections.platform');

        $user = User::on($connection)->create(array_merge([
            'name' => 'Ana Silva',
            'email' => 'ana@example.test',
            'password' => 'correct-horse-battery',
            'status' => 'active',
        ], $attributes));

        $user->forceFill(['invite_accepted_at' => now()])->save();

        return $user;
    }
}
