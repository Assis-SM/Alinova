<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Resolving a session cookie is the second chicken-and-egg of authentication.
 *
 * `auth_sessions_select` only exposes a row when `app.current_user_id()` or
 * `app.current_tenant_id()` already matches it — but the whole point of
 * resolving a cookie is to discover who the user is. Without a narrow door the
 * application can never answer "who am I?" after a restart.
 *
 * This mirrors `app.login_lookup`: one row, matched by the exact token hash the
 * caller already holds, returning only the columns the request path needs. It is
 * SECURITY DEFINER and owned by the platform role, so FORCE RLS still applies to
 * it exactly as it applies to everything else; there is no BYPASSRLS and no
 * superuser anywhere in the chain.
 *
 * The argument is the hash, not the token: the plaintext never leaves the client
 * cookie, so this cannot be used to enumerate tokens.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::connection('pgsql_platform')->unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION app.session_lookup(p_token_hash text)
            RETURNS TABLE (
                user_id       bigint,
                tenant_id     bigint,
                expires_at    timestamptz,
                revoked_at    timestamptz,
                mfa_satisfied boolean,
                scope         varchar
            )
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = pg_catalog, public
            AS $$
                SELECT s.user_id, s.tenant_id, s.expires_at, s.revoked_at,
                       s.mfa_satisfied, s.scope
                  FROM public.auth_sessions s
                 WHERE s.token_hash = p_token_hash
            $$;

            ALTER FUNCTION app.session_lookup(text) OWNER TO alinova_platform;

            REVOKE ALL ON FUNCTION app.session_lookup(text) FROM PUBLIC;
            GRANT EXECUTE ON FUNCTION app.session_lookup(text) TO alinova;

            COMMENT ON FUNCTION app.session_lookup(text) IS
                'Resolves a session cookie to its row before any user context exists. SECURITY DEFINER; one row, matched by token hash, and only the columns the request path needs.';
            SQL);
    }

    public function down(): void
    {
        DB::connection('pgsql_platform')->unprepared(
            'DROP FUNCTION IF EXISTS app.session_lookup(text);'
        );
    }
};
