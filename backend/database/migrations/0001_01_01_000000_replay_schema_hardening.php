<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Replays the schema-handling script that built the `alinova` database.
 *
 * The script is the only record of how that database was made, so it is
 * replayed verbatim rather than re-derived. It must run as `alinova_platform`
 * (owner of every table); the runtime role holds no DDL rights.
 *
 * The script contains `ALTER DATABASE ... OWNER TO`, which PostgreSQL rejects
 * inside a transaction block — hence $withinTransaction = false. Everything
 * else in the file is a single atomic body, so a failure mid-file leaves an
 * operator able to inspect and rerun; it is a from-zero rebuild, not a patch.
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

        $sql = file_get_contents($path);

        if (! str_contains($sql, 'ALTER DATABASE alinova OWNER TO alinova_platform')) {
            throw new RuntimeException(
                'Refusing to replay: the schema source is not the file that owns the database to alinova_platform.'
            );
        }

        // unprepared() sends the whole script in one round trip, so dollar-quoted
        // function bodies are not split apart by naive statement splitting.
        $connection->unprepared($sql);

        $this->assertHardeningInvariants($connection);
    }

    public function down(): void
    {
        throw new LogicException(
            'Schema hardening is not reversible. Rebuild the database from zero instead of rolling back.'
        );
    }

    private function schemaAlreadyPresent($connection): bool
    {
        $row = $connection->selectOne("select to_regclass('public.tenants') as present");

        return $row?->present !== null;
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

        $bypass = $connection->selectOne(
            "select rolbypassrls from pg_roles where rolname = 'alinova'"
        );

        if ($bypass === null || $bypass->rolbypassrls) {
            throw new RuntimeException('The runtime role alinova is missing or holds BYPASSRLS.');
        }
    }
};
