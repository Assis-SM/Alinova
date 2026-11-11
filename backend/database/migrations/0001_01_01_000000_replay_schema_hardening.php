<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Replays the schema-handling script that built the `alinova` database.
 *
 * The script is the only record of how that database was made, so it is
 * replayed rather than re-derived. It must run as `alinova_platform` (owner of
 * every table); the runtime role holds no DDL rights and is in fact created by
 * the script's section 1a.
 *
 * Ownership of the database itself is never touched: `CREATE DATABASE alinova
 * OWNER alinova_platform` already made the platform role the owner, so there is
 * no ALTER DATABASE statement anywhere in the chain and no superuser is
 * involved at any point. $withinTransaction stays false because the script
 * issues its own BEGIN/COMMIT.
 *
 * :alinova_password is substituted from the application's DB_PASSWORD, so the
 * runtime role can be created without a secret ever entering the repository.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        $connection = DB::connection('pgsql_platform');

        if ($this->schemaAlreadyPresent($connection)) {
            // The database this migration is running against was built by the
            // very script below. Replaying it would fail on existing objects,
            // so assert that the invariants it establishes still hold.
            $this->assertHardeningInvariants($connection);

            return;
        }

        $path = database_path('schema/0001_schema_hardening.sql');

        if (! is_file($path)) {
            throw new RuntimeException("Schema source not found at {$path}.");
        }

        $sql = $this->withRuntimePassword(file_get_contents($path));

        if (! str_contains($sql, 'CREATE ROLE alinova')) {
            throw new RuntimeException(
                'Refusing to replay: the schema source does not provision the runtime role.'
            );
        }

        if (preg_match('/^\s*ALTER\s+DATABASE\b/mi', $sql) === 1) {
            throw new RuntimeException(
                'Refusing to replay: ownership must come from CREATE DATABASE, never an ALTER DATABASE statement.'
            );
        }

        // unprepared() sends the whole script in one round trip, so dollar-quoted
        // function bodies are not split apart by naive statement splitting.
        $connection->unprepared($sql);

        $this->assertHardeningInvariants($connection);
    }

    /**
     * Injects the runtime role's password without writing it to disk.
     *
     * The placeholder sits inside a dollar-quoted DO body, where bind
     * parameters are illegal, so the literal is escaped by hand and spliced in.
     */
    private function withRuntimePassword(string $sql): string
    {
        $password = (string) config('database.connections.pgsql.password');

        if ($password === '') {
            throw new RuntimeException(
                'DB_PASSWORD is empty: the runtime role cannot be created without a password.'
            );
        }

        return str_replace(
            ':alinova_password',
            "'".str_replace("'", "''", $password)."'",
            $sql
        );
    }

    public function down(): void
    {
        throw new LogicException(
            'Schema hardening is not reversible. Rebuild the database from zero instead of rolling back.'
        );
    }

    private function schemaAlreadyPresent($connection): bool
    {
        // The baseline (0000) already created `tenants`, so table presence
        // cannot mean "hardened". The fingerprint of hardening is the `app`
        // schema helper plus the auth_sessions table it introduces: neither
        // exists in the original export.
        $hardened = $connection->selectOne(
            "select to_regclass('public.auth_sessions') as sessions,
                    to_regproc('app.current_tenant_id') as tenant_accessor"
        );

        return $hardened?->sessions !== null && $hardened?->tenant_accessor !== null;
    }

    private function assertHardeningInvariants($connection): void
    {
        $tables = (int) $connection->selectOne(
            "select count(*) as c from information_schema.tables
             where table_schema = 'public' and table_type = 'BASE TABLE'"
        )->c;

        if ($tables < 24) {
            throw new RuntimeException("Expected at least 24 public tables after hardening, found {$tables}.");
        }

        // `migrations` is Laravel's own bookkeeping table, created by the
        // migrator immediately before this statement runs. It holds no tenant
        // data and is hardened — platform-only — by a later migration.
        $unforced = (int) $connection->selectOne(
            "select count(*) as c
               from pg_class c
               join pg_namespace n on n.oid = c.relnamespace
              where n.nspname = 'public'
                and c.relkind = 'r'
                and c.relname <> 'migrations'
                and not (c.relrowsecurity and c.relforcerowsecurity)"
        )->c;

        if ($unforced > 0) {
            throw new RuntimeException("{$unforced} public table(s) do not have FORCE ROW LEVEL SECURITY.");
        }

        $owner = $connection->selectOne(
            "select count(*) as c
               from pg_class c
               join pg_namespace n on n.oid = c.relnamespace
               join pg_roles r on r.oid = c.relowner
              where n.nspname = 'public' and c.relkind = 'r' and r.rolname <> 'alinova_platform'"
        );

        if ((int) $owner->c > 0) {
            throw new RuntimeException('Some public tables are not owned by alinova_platform.');
        }

        $dbOwner = $connection->selectOne(
            'select pg_get_userbyid(datdba) as owner from pg_database where datname = current_database()'
        )?->owner;

        if ($dbOwner !== 'alinova_platform') {
            throw new RuntimeException("The database must be owned by alinova_platform, found {$dbOwner}.");
        }

        $bypass = $connection->selectOne(
            "select rolbypassrls from pg_roles where rolname = 'alinova'"
        );

        if ($bypass === null || $bypass->rolbypassrls) {
            throw new RuntimeException('The runtime role alinova is missing or holds BYPASSRLS.');
        }
    }
};
