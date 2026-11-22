<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Membership-scoped reads must only ever surface an ACCEPTED membership.
 *
 * The first version checked that a membership row existed for the caller and
 * said nothing about its status, so a row still in `invited` — a pending offer,
 * not access — made a consultancy appear in the switcher and pass the switch
 * check. That is the hole this closes (owner decision, 2026-11-20).
 *
 * The predicate is about the MEMBERSHIP only. Tenant status is a separate axis:
 * suspension is enforced by the consultancy lifecycle (plan 01-05 creates the
 * admin action, Phase 3 owns grace → suspension → reactivation), and folding it
 * in here would make a suspended consultancy invisible to the very people who
 * need to be told it is suspended.
 */
return new class extends Migration
{
    public function up(): void
    {
        $connection = DB::connection((string) config('alinova.connections.platform'));

        $connection->unprepared(<<<'SQL'
            DROP POLICY IF EXISTS tenants_select_member ON public.tenants;
            CREATE POLICY tenants_select_member ON public.tenants
                FOR SELECT
                USING (
                    EXISTS (
                        SELECT 1
                        FROM public.memberships m
                        WHERE m.tenant_id = tenants.id
                          AND m.user_id = app.current_user_id()
                          AND m.status = 'active'
                    )
                )
            SQL);

        $connection->unprepared(<<<'SQL'
            DROP POLICY IF EXISTS styles_select_member ON public.styles;
            CREATE POLICY styles_select_member ON public.styles
                FOR SELECT
                USING (
                    EXISTS (
                        SELECT 1
                        FROM public.tenants t
                        JOIN public.memberships m ON m.tenant_id = t.id
                        WHERE t.style_id = styles.id
                          AND m.user_id = app.current_user_id()
                          AND m.status = 'active'
                    )
                )
            SQL);
    }

    public function down(): void
    {
        $connection = DB::connection((string) config('alinova.connections.platform'));

        $connection->unprepared(<<<'SQL'
            DROP POLICY IF EXISTS styles_select_member ON public.styles;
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
            SQL);

        $connection->unprepared(<<<'SQL'
            DROP POLICY IF EXISTS tenants_select_member ON public.tenants;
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
            SQL);
    }
};
