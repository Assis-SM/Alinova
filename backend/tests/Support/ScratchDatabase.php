<?php

namespace Tests\Support;

use Closure;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * A disposable database for tests that write.
 *
 * Everything is provisioned by `alinova_platform`, which holds CREATEDB and
 * CREATEROLE — no test ever needs the postgres superuser. The full migration
 * chain is replayed, so a test never runs against a schema that drifted from
 * `database/schema/`.
 *
 * Both application connections are redirected, because a write through the
 * runtime role and an assertion made as the platform role must see the same
 * database. The original configuration is restored and the scratch database
 * dropped even when the test fails.
 */
final class ScratchDatabase
{
    public static function run(Closure $callback): void
    {
        $platformConnection = (string) config('alinova.connections.platform');
        $runtimeConnection = (string) config('alinova.connections.runtime');

        $admin = DB::connection($platformConnection);
        $name = 'alinova_test_'.bin2hex(random_bytes(5));

        $admin->unprepared("CREATE DATABASE {$name} OWNER alinova_platform");

        $originals = [
            $platformConnection => config("database.connections.{$platformConnection}.database"),
            $runtimeConnection => config("database.connections.{$runtimeConnection}.database"),
        ];

        try {
            foreach (array_keys($originals) as $connection) {
                config(["database.connections.{$connection}.database" => $name]);
                DB::purge($connection);
            }

            Artisan::call('migrate', [
                '--database' => $platformConnection,
                '--force' => true,
            ]);

            $callback($name);
        } finally {
            foreach ($originals as $connection => $database) {
                config(["database.connections.{$connection}.database" => $database]);
                DB::purge($connection);
            }

            // Resolve the connection again: DB::purge() disconnects the
            // instance captured above, so it cannot be reused for cleanup.
            $cleanup = DB::connection($platformConnection);

            // A database cannot be dropped while a session still holds it.
            // Termination is retried because a pooled connection may reconnect
            // between the signal and the DROP.
            for ($attempt = 1; $attempt <= 3; $attempt++) {
                try {
                    $cleanup->select(
                        'select pg_terminate_backend(pid)
                           from pg_stat_activity
                          where datname = ? and pid <> pg_backend_pid()',
                        [$name]
                    );

                    $cleanup->unprepared("DROP DATABASE IF EXISTS {$name}");

                    break;
                } catch (\Throwable $cleanupFailure) {
                    if ($attempt === 3) {
                        throw $cleanupFailure;
                    }

                    usleep(50_000);
                }
            }
        }
    }
}
