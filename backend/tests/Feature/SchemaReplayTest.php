<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * The schema is built from two artifacts: the original ERD export (0000) and
 * the hardening script (0001). These tests hold both honest.
 *
 * The live `alinova` database is no longer the baseline for a replay: the test
 * creates a throwaway database, redirects the platform connection at it, and
 * runs the migration chain from zero. What it asserts afterwards is the whole
 * point of the design — alinova_platform owns everything, every table is
 * bound by FORCE RLS, and the runtime role can create nothing.
 */

test('the original export is the pre-hardening shape and creates no hardened object', function () {
    $sql = file_get_contents(database_path('schema/0000_original_db.sql'));

    expect($sql)->toContain('CREATE TABLE IF NOT EXISTS public.assigments')
        ->toContain('CREATE TABLE IF NOT EXISTS public.users')
        ->not->toContain('CREATE TABLE IF NOT EXISTS public.auth_sessions')
        ->not->toContain('ROW LEVEL SECURITY')
        ->not->toContain('GRANT');

    // 20 tables in the export; hardening adds 4.
    expect(substr_count($sql, 'CREATE TABLE IF NOT EXISTS public.'))->toBe(20);
});

test('the hardening artifact provisions the runtime role and never moves database ownership', function () {
    $sql = file_get_contents(database_path('schema/0001_schema_hardening.sql'));

    expect($sql)->toContain('CREATE ROLE alinova')
        ->toContain(':alinova_password')
        ->toContain("ALTER TABLE assigments RENAME TO company_assignments");

    // Ownership comes from CREATE DATABASE ... OWNER alinova_platform. An
    // ALTER DATABASE statement would be a second, contradictory source of truth
    // and would also retarget the live database during a scratch replay.
    expect(preg_match('/^\s*ALTER\s+DATABASE\b/mi', $sql))->toBe(0);

    // The frozen planning copy is the historical record of what was applied on
    // 2026-11-08 — including the superuser-only steps the shipped copy drops.
    $frozen = file_get_contents(base_path('../.planning/migrations/0001_schema_hardening.sql'));

    expect($frozen)->toContain('ALTER DATABASE alinova OWNER TO alinova_platform')
        ->toContain('Run as: superuser (postgres)');
});

test('every public table has FORCE ROW LEVEL SECURITY', function () {
    $unforced = DB::connection('pgsql_platform')->select(
        "select c.relname
           from pg_class c
           join pg_namespace n on n.oid = c.relnamespace
          where n.nspname = 'public'
            and c.relkind = 'r'
            and not (c.relrowsecurity and c.relforcerowsecurity)
          order by c.relname"
    );

    expect($unforced)->toBe([]);
});

test('every public table is owned by the platform role, never the runtime role', function () {
    $foreign = DB::connection('pgsql_platform')->select(
        "select c.relname
           from pg_class c
           join pg_namespace n on n.oid = c.relnamespace
           join pg_roles r on r.oid = c.relowner
          where n.nspname = 'public'
            and c.relkind = 'r'
            and r.rolname <> 'alinova_platform'
          order by c.relname"
    );

    expect($foreign)->toBe([]);
});

test('the database itself is owned by the platform role', function () {
    $owner = DB::connection('pgsql_platform')->selectOne(
        'select pg_get_userbyid(datdba) as owner from pg_database where datname = current_database()'
    )->owner;

    expect($owner)->toBe('alinova_platform');
});

test('the runtime role holds no BYPASSRLS and cannot create in the public schema', function () {
    $platform = DB::connection('pgsql_platform');

    $role = $platform->selectOne(
        "select rolbypassrls, rolsuper, rolcreatedb, rolcreaterole
           from pg_roles where rolname = 'alinova'"
    );

    $canCreate = $platform->selectOne(
        "select has_schema_privilege('alinova', 'public', 'CREATE') as allowed"
    )->allowed;

    expect($role)->not->toBeNull()
        ->and($role->rolbypassrls)->toBeFalse()
        ->and($role->rolsuper)->toBeFalse()
        ->and($role->rolcreatedb)->toBeFalse()
        ->and($role->rolcreaterole)->toBeFalse()
        ->and($canCreate)->toBeFalse();
});

test('platform_admins is readable but not writable by the runtime role', function () {
    $privileges = DB::connection('pgsql_platform')->selectOne(
        "select has_table_privilege('alinova', 'platform_admins', 'SELECT') as can_select,
                has_table_privilege('alinova', 'platform_admins', 'INSERT') as can_insert,
                has_table_privilege('alinova', 'platform_admins', 'UPDATE') as can_update,
                has_table_privilege('alinova', 'platform_admins', 'DELETE') as can_delete"
    );

    expect($privileges->can_select)->toBeTrue()
        ->and($privileges->can_insert)->toBeFalse()
        ->and($privileges->can_update)->toBeFalse()
        ->and($privileges->can_delete)->toBeFalse();
});

test('auth_sessions distinguishes tenant and platform scopes', function () {
    $platform = DB::connection('pgsql_platform');

    $constraint = $platform->selectOne(
        "select pg_get_constraintdef(oid) as def
           from pg_constraint
          where conname = 'auth_sessions_scope_check'"
    );

    expect($constraint)->not->toBeNull()
        ->and($constraint->def)->toContain("'tenant'")
        ->and($constraint->def)->toContain("'platform'");

    $index = $platform->selectOne(
        "select indexdef from pg_indexes where indexname = 'auth_sessions_one_live_platform_idx'"
    );

    expect($index)->not->toBeNull()
        ->and($index->indexdef)->toContain('UNIQUE');
});

test('the audit journal can record a request that has no tenant yet', function () {
    $platform = DB::connection('pgsql_platform');

    foreach (['tenant_id', 'company_id', 'user_id'] as $column) {
        $nullable = $platform->selectOne(
            "select is_nullable from information_schema.columns
              where table_name = 'audits' and column_name = ?",
            [$column]
        )->is_nullable;

        expect($nullable)->toBe('YES', "audits.{$column} must accept NULL for pre-authentication rows");
    }

    // An establishment never belongs to no consultancy.
    $check = $platform->selectOne(
        "select pg_get_constraintdef(oid) as def from pg_constraint
          where conname = 'audits_company_requires_tenant_chk'"
    );

    expect($check)->not->toBeNull()
        ->and($check->def)->toContain('company_id IS NULL');

    // The anonymous branch must be confined to fully anonymous rows: a session
    // must not be able to park a row under somebody else's tenant by leaving
    // user_id null.
    $policy = $platform->selectOne(
        "select with_check from pg_policies
          where tablename = 'audits' and policyname = 'audits_insert'"
    );

    expect($policy)->not->toBeNull()
        ->and($policy->with_check)->toContain('tenant_id IS NULL')
        ->and($policy->with_check)->toContain('company_id IS NULL')
        ->and($policy->with_check)->toContain('user_id IS NULL');
});

test('the whole chain replays from zero into an empty database as alinova_platform', function () {
    $platform = DB::connection('pgsql_platform');

    $canCreate = $platform->selectOne(
        'select rolcreatedb from pg_roles where rolname = current_user'
    )->rolcreatedb;

    if (! $canCreate) {
        $this->markTestSkipped(
            'The platform role lacks CREATEDB, so a from-zero replay cannot be exercised. '
            .'Run `ALTER ROLE alinova_platform CREATEDB;` to enable this test.'
        );
    }

    $scratch = 'alinova_replay_test';
    $original = config('database.connections.pgsql_platform.database');

    $platform->unprepared("DROP DATABASE IF EXISTS {$scratch}");
    $platform->unprepared("CREATE DATABASE {$scratch} OWNER alinova_platform");

    try {
        config(['database.connections.pgsql_platform.database' => $scratch]);
        DB::purge('pgsql_platform');

        $exit = Artisan::call('migrate', [
            '--database' => 'pgsql_platform',
            '--force' => true,
        ]);

        expect($exit)->toBe(0, Artisan::output());

        $target = DB::connection('pgsql_platform');

        // 20 original + auth_sessions, tenant_domains, files, invoice_lines
        // + platform_admins + the framework tables.
        $names = array_map(
            fn ($row) => $row->name,
            $target->select(
                "select table_name as name from information_schema.tables
                  where table_schema = 'public' and table_type = 'BASE TABLE'"
            )
        );

        expect($names)->toContain('users')
            ->toContain('tenants')
            ->toContain('audits')
            ->toContain('company_assignments')
            ->toContain('auth_sessions')
            ->toContain('platform_admins')
            ->not->toContain('assigments');

        expect(count($names))->toBeGreaterThanOrEqual(30);

        $unforced = (int) $target->selectOne(
            "select count(*) as c
               from pg_class c
               join pg_namespace n on n.oid = c.relnamespace
              where n.nspname = 'public' and c.relkind = 'r'
                and not (c.relrowsecurity and c.relforcerowsecurity)"
        )->c;

        expect($unforced)->toBe(0);

        $foreignOwners = (int) $target->selectOne(
            "select count(*) as c
               from pg_class c
               join pg_namespace n on n.oid = c.relnamespace
               join pg_roles r on r.oid = c.relowner
              where n.nspname = 'public' and c.relkind = 'r'
                and r.rolname <> 'alinova_platform'"
        )->c;

        expect($foreignOwners)->toBe(0);

        $dbOwner = $target->selectOne(
            'select pg_get_userbyid(datdba) as owner from pg_database where datname = current_database()'
        )->owner;

        expect($dbOwner)->toBe('alinova_platform');
    } finally {
        config(['database.connections.pgsql_platform.database' => $original]);
        DB::purge('pgsql_platform');

        // A database cannot be dropped while a session still holds it:
        // purge the pool first, then terminate anything left over.
        DB::purge('pgsql_platform');

        $platform->select(
            'select pg_terminate_backend(pid) as terminated
               from pg_stat_activity
              where datname = ? and pid <> pg_backend_pid()',
            [$scratch]
        );

        $platform->unprepared("DROP DATABASE IF EXISTS {$scratch}");
    }
});
