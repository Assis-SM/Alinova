<?php

use Illuminate\Support\Facades\DB;

/**
 * The `alinova` database is built by one raw SQL script. These tests hold the
 * replay honest: the script is the artifact, the migrations only run it, and
 * the invariants it establishes (ownership, FORCE RLS, no runtime DDL) are
 * asserted rather than assumed.
 */
test('the schema source is the planning artifact, byte for byte', function () {
    $shipped = database_path('schema/0001_schema_hardening.sql');
    $planning = base_path('../.planning/migrations/0001_schema_hardening.sql');

    expect(is_file($shipped))->toBeTrue()
        ->and(is_file($planning))->toBeTrue()
        ->and(hash_file('sha256', $shipped))->toBe(hash_file('sha256', $planning));
});

test('the schema source still declares the roles and ownership it must', function () {
    $sql = file_get_contents(database_path('schema/0001_schema_hardening.sql'));

    expect($sql)->toContain('ALTER DATABASE alinova OWNER TO alinova_platform')
        ->toContain('ENABLE ROW LEVEL SECURITY')
        ->toContain('FORCE ROW LEVEL SECURITY');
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

test('the runtime role holds no BYPASSRLS and cannot create in the public schema', function () {
    $platform = DB::connection('pgsql_platform');

    $role = $platform->selectOne(
        "select rolbypassrls, rolsuper, rolcreatedb from pg_roles where rolname = 'alinova'"
    );

    $canCreate = $platform->selectOne(
        "select has_schema_privilege('alinova', 'public', 'CREATE') as allowed"
    )->allowed;

    expect($role)->not->toBeNull()
        ->and($role->rolbypassrls)->toBeFalse()
        ->and($role->rolsuper)->toBeFalse()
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

test('the schema can be replayed from zero into an empty database', function () {
    $platform = DB::connection('pgsql_platform');

    $canCreate = $platform->selectOne(
        'select rolcreatedb from pg_roles where rolname = current_user'
    )->rolcreatedb;

    if (! $canCreate) {
        $this->markTestSkipped(
            'The platform role lacks CREATEDB, so a from-zero replay cannot be exercised. '
            .'Run `ALTER ROLE alinova_platform CREATEDB;` or provision a dedicated test database to enable this test.'
        );
    }

    $scratch = 'alinova_replay_test';
    $platform->unprepared("DROP DATABASE IF EXISTS {$scratch}");
    $platform->unprepared("CREATE DATABASE {$scratch} OWNER alinova_platform");

    try {
        config(['database.connections.replay_target' => array_merge(
            config('database.connections.pgsql_platform'),
            ['database' => $scratch]
        )]);

        $target = DB::connection('replay_target');
        $target->unprepared(file_get_contents(database_path('schema/0001_schema_hardening.sql')));

        $tables = (int) $target->selectOne(
            "select count(*) as c from information_schema.tables
              where table_schema = 'public' and table_type = 'BASE TABLE'"
        )->c;

        expect($tables)->toBeGreaterThanOrEqual(24);

        $unforced = (int) $target->selectOne(
            "select count(*) as c
               from pg_class c
               join pg_namespace n on n.oid = c.relnamespace
              where n.nspname = 'public' and c.relkind = 'r'
                and not (c.relrowsecurity and c.relforcerowsecurity)"
        )->c;

        expect($unforced)->toBe(0);

        DB::purge('replay_target');
    } finally {
        $platform->unprepared("DROP DATABASE IF EXISTS {$scratch}");
    }
});
