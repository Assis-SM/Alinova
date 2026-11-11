<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Platform authority: the third level of the memberships / company_assignments
 * family.
 *
 *   memberships          user <-> tenant
 *   company_assignments  user <-> tenant <-> company
 *   platform_admins      user <-> platform
 *
 * It is a table and not a boolean on `users` on purpose: the runtime role holds
 * UPDATE on `users` and the `users_update` policy allows a user to update their
 * own row, so a boolean there would be self-grantable. RLS is row-level and
 * cannot forbid a single column. Here the runtime role gets SELECT only, and
 * every write happens as `alinova_platform` behind an artisan command.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::connection('pgsql_platform')->unprepared(<<<'SQL'
            CREATE TABLE platform_admins (
                user_id     bigint      NOT NULL,
                granted_by  bigint      NULL,
                granted_at  timestamptz NOT NULL DEFAULT now(),
                revoked_at  timestamptz NULL,
                created_at  timestamptz NOT NULL DEFAULT now(),
                updated_at  timestamptz NOT NULL DEFAULT now(),
                CONSTRAINT platform_admins_pkey PRIMARY KEY (user_id),
                CONSTRAINT platform_admins_user_id_fk FOREIGN KEY (user_id) REFERENCES users (id),
                CONSTRAINT platform_admins_granted_by_fk FOREIGN KEY (granted_by) REFERENCES users (id)
            );

            CREATE INDEX platform_admins_live_idx
                ON platform_admins (user_id)
                WHERE revoked_at IS NULL;

            ALTER TABLE platform_admins ENABLE ROW LEVEL SECURITY;
            ALTER TABLE platform_admins FORCE ROW LEVEL SECURITY;

            CREATE POLICY platform_admins_select ON platform_admins
                FOR SELECT TO alinova USING (true);

            CREATE POLICY platform_admins_platform_all ON platform_admins
                FOR ALL TO alinova_platform USING (true) WITH CHECK (true);

            REVOKE ALL ON platform_admins FROM alinova;
            GRANT SELECT ON platform_admins TO alinova;
            SQL);
    }

    public function down(): void
    {
        DB::connection('pgsql_platform')->unprepared('DROP TABLE IF EXISTS platform_admins;');
    }
};
