<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A session is either a tenant session or a platform session.
 *
 * `/admin` is a separate authentication environment: it carries its own cookie,
 * its own session row and its own MFA step-up, and never trusts a tenant cookie.
 * The discriminator is what makes that separation expressible in one table
 * instead of two parallel ones.
 *
 * A user may hold at most one live platform session at a time; tenant sessions
 * are unaffected by the partial index.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::connection('pgsql_platform')->unprepared(<<<'SQL'
            ALTER TABLE auth_sessions
                ADD COLUMN scope varchar NOT NULL DEFAULT 'tenant';

            ALTER TABLE auth_sessions
                ADD CONSTRAINT auth_sessions_scope_check
                CHECK (scope IN ('tenant', 'platform'));

            CREATE UNIQUE INDEX auth_sessions_one_live_platform_idx
                ON auth_sessions (user_id)
                WHERE scope = 'platform' AND revoked_at IS NULL;
            SQL);
    }

    public function down(): void
    {
        DB::connection('pgsql_platform')->unprepared(<<<'SQL'
            DROP INDEX IF EXISTS auth_sessions_one_live_platform_idx;
            ALTER TABLE auth_sessions DROP CONSTRAINT IF EXISTS auth_sessions_scope_check;
            ALTER TABLE auth_sessions DROP COLUMN IF EXISTS scope;
            SQL);
    }
};
