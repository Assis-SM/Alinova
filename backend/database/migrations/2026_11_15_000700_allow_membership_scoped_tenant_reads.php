<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Reading "which consultancies do I belong to" is impossible under the first
 * pass of policies: `tenants_select` allows only the ACTIVE tenant, so the
 * switcher could see its own membership rows but none of the names it must
 * display (RF-005, D-23). The branding label lives on `styles`, which is
 * reachable only through the active tenant for the same reason.
 *
 * The fix is a policy, not a `SECURITY DEFINER` bypass: a user may read the
 * tenant row — and the branding row behind it — of a consultancy they hold a
 * membership in. Nothing else becomes visible. A consultancy the user does not
 * belong to stays invisible, which is the property Phase 2's isolation suite
 * must re-verify from the outside.
 *
 * Policies are permissive by default, so these are OR'd with the existing
 * active-tenant policies rather than replacing them.
 */
return new class extends Migration
{
    public function up(): void
    {
        $connection = DB::connection((string) config('alinova.connections.platform'));

        $connection->statement(
            <<<'SQL'
            CREATE POLICY tenants_select_member ON public.tenants
                FOR SELECT
                USING (
                    EXISTS (
                        SELECT 1
                        FROM public.memberships m
                        WHERE m.tenant_id = tenants.id
                          AND m.user_id = app.current_user_id()
                    )
                )
            SQL
        );

        $connection->statement(
            <<<'SQL'
            CREATE POLICY styles_select_member ON public.styles
                FOR SELECT
                USING (
                    EXISTS (
                        SELECT 1
                        FROM public.tenants t
                        JOIN public.memberships m ON m.tenant_id = t.id
                        WHERE t.style_id = styles.id
                          AND m.user_id = app.current_user_id()
                    )
                )
            SQL
        );
    }

    public function down(): void
    {
        $connection = DB::connection((string) config('alinova.connections.platform'));

        $connection->statement('DROP POLICY IF EXISTS styles_select_member ON public.styles');
        $connection->statement('DROP POLICY IF EXISTS tenants_select_member ON public.tenants');
    }
};
