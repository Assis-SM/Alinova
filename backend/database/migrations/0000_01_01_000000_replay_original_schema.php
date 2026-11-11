<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Replays the original first-pass schema: the 20 tables that predate hardening.
 *
 * Why this exists: 0001_schema_hardening.sql does not create `users`, `tenants`
 * or any other base table — it only ALTERs them. Without this step a from-zero
 * rebuild has nothing to harden. .tmp/original_db.sql is the ERD export that
 * seeded the live database on 2026-11-08, so it is the only ground truth for
 * that shape; it is replayed verbatim rather than re-derived.
 *
 * Everything the export lacks (identity columns, created_at/updated_at, real
 * keys, RLS, grants, ownership) is 0001's job. This migration must therefore
 * stay a dumb replay: no normalisation, no fixups, no ownership statements.
 *
 * The database is already owned by alinova_platform and every object created
 * here inherits that, so no ALTER ... OWNER appears anywhere in the chain.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    /** The 20 tables the export is expected to produce. */
    private array $expected = [
        'users', 'tenants', 'memberships', 'roles', 'permissions', 'modules',
        'role_permissions', 'profiles', 'profile_permissions', 'audits',
        'companies', 'styles', 'assigments', 'plans', 'plan_limits',
        'subscriptions', 'subscription_modules', 'invoices', 'payments',
        'company_modules',
    ];

    public function up(): void
    {
        $connection = DB::connection('pgsql_platform');

        if ($this->schemaAlreadyPresent($connection)) {
            return;
        }

        $path = database_path('schema/0000_original_db.sql');

        if (! is_file($path)) {
            throw new RuntimeException("Original schema source not found at {$path}.");
        }

        $sql = file_get_contents($path);

        if (! str_contains($sql, 'CREATE TABLE IF NOT EXISTS public.users')) {
            throw new RuntimeException(
                'Refusing to replay: the original schema source does not create public.users.'
            );
        }

        // unprepared() sends the whole export in one round trip; it is wrapped
        // in BEGIN/COMMIT by the ERD tool and contains no dollar-quoted bodies.
        $connection->unprepared($sql);

        $this->assertOriginalSchema($connection);
    }

    public function down(): void
    {
        throw new LogicException(
            'The original schema is not reversible. Drop and rebuild the database from zero instead.'
        );
    }

    private function schemaAlreadyPresent($connection): bool
    {
        return $connection->selectOne("select to_regclass('public.users') as present")?->present !== null;
    }

    private function assertOriginalSchema($connection): void
    {
        foreach ($this->expected as $table) {
            $present = $connection->selectOne(
                "select to_regclass('public.{$table}') as present"
            )?->present;

            if ($present === null) {
                throw new RuntimeException("Original schema replay did not create public.{$table}.");
            }
        }

        // The pre-hardening spelling is the fingerprint of THIS file. If it is
        // missing, something else created the baseline and 0001's rename would
        // fail later with a confusing error.
        if ($connection->selectOne("select to_regclass('public.assigments') as present")?->present === null) {
            throw new RuntimeException(
                'Refusing to continue: public.assigments is absent, so the baseline is not the pre-hardening shape.'
            );
        }

        $owner = $connection->selectOne(
            'select pg_get_userbyid(datdba) as owner from pg_database where datname = current_database()'
        )?->owner;

        if ($owner !== 'alinova_platform') {
            throw new RuntimeException(
                "The database must be owned by alinova_platform before replaying, found {$owner}."
            );
        }
    }
};
