<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A request journal has to record requests that have no tenant yet.
 *
 * `audits` was exported with tenant_id, company_id and user_id all NOT NULL,
 * which is right for the tenant-facing half of the journal and impossible for
 * the other half: a login attempt happens before a tenant exists, before a user
 * is resolved, and long before an establishment is in scope. Under the original
 * shape the row simply cannot be written, so every pre-authentication event —
 * the ones an attacker generates — would be invisible.
 *
 * Three changes:
 *   1. the three identity columns become nullable;
 *   2. a CHECK keeps the relationship honest: an establishment is never
 *      recorded without the consultancy that owns it;
 *   3. the runtime INSERT policy gains an explicitly anonymous branch, and it
 *      is confined to fully anonymous rows so a session cannot park a row under
 *      somebody else's tenant by leaving user_id null.
 *
 * The SELECT policy is untouched: an anonymous row (tenant_id NULL) is invisible
 * to every tenant, which is the same fail-closed behaviour the rest of the
 * schema has.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::connection('pgsql_platform')->unprepared(<<<'SQL'
            ALTER TABLE audits ALTER COLUMN tenant_id DROP NOT NULL;
            ALTER TABLE audits ALTER COLUMN company_id DROP NOT NULL;
            ALTER TABLE audits ALTER COLUMN user_id DROP NOT NULL;

            ALTER TABLE audits ADD CONSTRAINT audits_company_requires_tenant_chk
                CHECK (tenant_id IS NOT NULL OR company_id IS NULL);

            DROP POLICY IF EXISTS audits_insert ON audits;

            CREATE POLICY audits_insert ON audits FOR INSERT TO alinova
                WITH CHECK (
                    tenant_id = app.current_tenant_id()
                    OR user_id = app.current_user_id()
                    OR (tenant_id IS NULL AND company_id IS NULL AND user_id IS NULL)
                );

            CREATE INDEX audits_user_id_created_at_idx ON audits (user_id, created_at);
            SQL);
    }

    public function down(): void
    {
        $connection = DB::connection('pgsql_platform');

        // Rolling back is only safe when no pre-authentication row exists:
        // restoring NOT NULL on a column that holds NULLs would fail halfway
        // and leave the policy dropped.
        $anonymous = (int) $connection->selectOne(
            'select count(*) as c from audits where tenant_id is null or user_id is null'
        )->c;

        if ($anonymous > 0) {
            throw new LogicException(
                "Cannot restore the NOT NULL columns: {$anonymous} journal row(s) are pre-authentication rows."
            );
        }

        $connection->unprepared(<<<'SQL'
            DROP INDEX IF EXISTS audits_user_id_created_at_idx;
            DROP POLICY IF EXISTS audits_insert ON audits;

            CREATE POLICY audits_insert ON audits FOR INSERT TO alinova
                WITH CHECK (tenant_id = app.current_tenant_id());

            ALTER TABLE audits DROP CONSTRAINT IF EXISTS audits_company_requires_tenant_chk;
            ALTER TABLE audits ALTER COLUMN user_id SET NOT NULL;
            ALTER TABLE audits ALTER COLUMN company_id SET NOT NULL;
            ALTER TABLE audits ALTER COLUMN tenant_id SET NOT NULL;
            SQL);
    }
};
