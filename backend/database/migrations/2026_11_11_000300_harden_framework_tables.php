<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Framework-owned tables are not tenant data, but they live in the same schema.
 *
 * Keeping the project-wide invariant true — every public table has FORCE ROW
 * LEVEL SECURITY — means the Phase 2 isolation sweep needs no exception list,
 * and a future table added without RLS stands out immediately instead of hiding
 * among the "obviously infrastructure" ones.
 *
 * These tables carry no tenant_id, so the runtime policy is permissive by
 * necessity: the application must read and write cache and queue rows outside
 * any tenant context. Nothing here weakens a tenant-bearing table.
 */
return new class extends Migration
{
    /** @var list<string> */
    private array $tables = [
        'cache',
        'cache_locks',
        'jobs',
        'job_batches',
        'failed_jobs',
        'personal_access_tokens',
    ];

    public function up(): void
    {
        $connection = DB::connection('pgsql_platform');

        foreach ($this->tables as $table) {
            $exists = $connection->selectOne(
                "select to_regclass('public.{$table}') as present"
            );

            if ($exists?->present === null) {
                continue;
            }

            $connection->unprepared(<<<SQL
                ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY;
                ALTER TABLE {$table} FORCE ROW LEVEL SECURITY;

                DROP POLICY IF EXISTS {$table}_runtime_all ON {$table};
                CREATE POLICY {$table}_runtime_all ON {$table}
                    FOR ALL TO alinova USING (true) WITH CHECK (true);

                DROP POLICY IF EXISTS {$table}_platform_all ON {$table};
                CREATE POLICY {$table}_platform_all ON {$table}
                    FOR ALL TO alinova_platform USING (true) WITH CHECK (true);

                GRANT SELECT, INSERT, UPDATE, DELETE ON {$table} TO alinova;
                SQL);
        }

        // Laravel's migrator bookkeeping: hardened so the project-wide
        // invariant holds, but the runtime role never touches it.
        if ($connection->selectOne("select to_regclass('public.migrations') as present")?->present !== null) {
            $connection->unprepared(<<<'SQL'
                ALTER TABLE migrations ENABLE ROW LEVEL SECURITY;
                ALTER TABLE migrations FORCE ROW LEVEL SECURITY;

                DROP POLICY IF EXISTS migrations_platform_all ON migrations;
                CREATE POLICY migrations_platform_all ON migrations
                    FOR ALL TO alinova_platform USING (true) WITH CHECK (true);

                REVOKE ALL ON migrations FROM alinova;
                SQL);
        }
    }

    public function down(): void
    {
        $connection = DB::connection('pgsql_platform');

        foreach ($this->tables as $table) {
            $exists = $connection->selectOne(
                "select to_regclass('public.{$table}') as present"
            );

            if ($exists?->present === null) {
                continue;
            }

            $connection->unprepared(<<<SQL
                DROP POLICY IF EXISTS {$table}_runtime_all ON {$table};
                DROP POLICY IF EXISTS {$table}_platform_all ON {$table};
                ALTER TABLE {$table} NO FORCE ROW LEVEL SECURITY;
                ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY;
                SQL);
        }
    }
};
