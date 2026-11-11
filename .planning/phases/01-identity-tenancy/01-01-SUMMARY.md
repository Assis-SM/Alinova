---
phase: 01-identity-tenancy
plan: 01
subsystem: auth
tags: [laravel, sanctum, postgres, rls, pest, artisan, cookies]

requires: []
provides:
  - backend/ Laravel application on the two-role database contract (alinova runtime, alinova_platform owner)
  - a schema reproducible from zero as alinova_platform with no superuser in the loop
  - platform_admins (SELECT-only for the runtime role) and auth_sessions.scope
  - POST /api/v1/auth/login and GET /api/v1/me over an opaque httpOnly cookie
  - App\Models\AuthSession with issue() and hashToken()
  - AuditJournal middleware, the single writer into audits
  - user:create and platform:admin bootstrap commands
affects: [01-02, 01-03, 01-04, 01-05, 01-06, 01-07, phase-02-isolation-gate]

actuals:
  tokens: 32000
  tasks: 3
  commits: 3

tech-stack:
  added: [laravel/framework 13.40, laravel/sanctum 4, pestphp/pest 4]
  patterns: [two-role connection contract, replayable schema artifacts, RLS context per transaction, config-driven app-schema service]

key-files:
  created:
    - backend/database/schema/0000_original_db.sql
    - backend/database/schema/0001_schema_hardening.sql
    - backend/database/migrations/0000_01_01_000000_replay_original_schema.php
    - backend/database/migrations/0001_01_01_000000_replay_schema_hardening.php
    - backend/database/migrations/2026_11_11_000100_create_platform_admins_table.php
    - backend/database/migrations/2026_11_11_000200_add_scope_to_auth_sessions.php
    - backend/database/migrations/2026_11_11_000300_harden_framework_tables.php
    - backend/database/migrations/2026_11_11_000400_allow_preauth_audit_rows.php
    - backend/database/migrations/2026_11_11_000500_add_session_lookup_function.php
    - backend/app/Models/AuthSession.php
    - backend/app/Models/Audit.php
    - backend/app/Models/PlatformAdmin.php
    - backend/app/Http/Controllers/AuthController.php
    - backend/app/Http/Middleware/AuditJournal.php
    - backend/app/Console/Commands/CreateUser.php
    - backend/app/Console/Commands/PlatformAdminGrant.php
    - backend/app/Services/AppSchemaService.php
    - backend/app/Services/RlsContext.php
    - backend/app/Data/LoginSnapshot.php
    - backend/app/Data/SessionSnapshot.php
    - backend/config/alinova.php
    - backend/tests/Support/ScratchDatabase.php
    - backend/tests/Feature/Auth/LoginTest.php
    - backend/tests/Feature/Auth/BootstrapCommandsTest.php
    - backend/tests/Feature/SchemaReplayTest.php
  modified:
    - backend/bootstrap/app.php
    - backend/routes/api.php
    - backend/app/Models/User.php
    - backend/tests/Pest.php
    - backend/phpunit.xml
    - README.md

key-decisions:
  - "Laravel 13.40 instead of the ADR's Laravel 11 pin: every 11.x release carries packagist advisories including a TokenGuard authentication bypass. Owner-approved deviation."
  - "The schema is replayed from the original ERD export (0000) and then hardened (0001). 0001 only ALTERs the base tables, so a from-zero rebuild had nothing to act on without the baseline artifact."
  - "Ownership comes from CREATE DATABASE ... OWNER alinova_platform. No ALTER DATABASE statement exists anywhere, and the replay migration refuses to run if one reappears."
  - "The runtime role is created by alinova_platform inside the replay, with its password injected from DB_PASSWORD at run time — no secret in the repository, and the platform role holds ADMIN OPTION on the role it created (which is what makes COMMENT ON ROLE legal without superuser)."
  - "Laravel's `migrations` bookkeeping table is excluded from the hardening loops and hardened platform-only by 0003; the runtime role cannot even select from it, so a runtime migration fails on the first statement."
  - "audits.tenant_id/company_id/user_id are nullable so pre-authentication requests can be journaled; the anonymous branch of audits_insert is confined to a fully anonymous row."
  - "The journal writes with INSERT without RETURNING: RETURNING is checked against the SELECT policy, and the journal writer must not be able to read back what it appended."
  - "Controllers live flat in App\\Http\\Controllers as one AuthController with login()/me() (owner correction), and app.* database functions are reached only through AppSchemaService, configured from config/alinova.php."

patterns-established:
  - "Replayable artifact chain: 0000 original export -> 0001 hardening -> forward migrations, all as alinova_platform."
  - "RLS context per transaction via RlsContext::asUser()/as(); set_config(..., true) never outlives the transaction."
  - "Two chicken-and-egg lookups as narrow SECURITY DEFINER functions (app.login_lookup, app.session_lookup) behind one service, never inline SQL in controllers."
  - "Every table has a model; writes go through the ORM, and platform-connection writes are explicit via config."
  - "Writable integration tests run in a disposable database built by the migration chain, never against the development database."

requirements-completed: [RF-004, RNF-002]

coverage:
  - id: D1
    description: "The database is reproducible from zero, owned by alinova_platform, without a superuser"
    requirement: RF-004
    verification:
      - kind: integration
        ref: "backend/tests/Feature/SchemaReplayTest.php#the whole chain replays from zero into an empty database as alinova_platform"
        status: pass
    human_judgment: false
  - id: D2
    description: "The runtime role cannot create schema objects nor migrate"
    requirement: RNF-002
    verification:
      - kind: integration
        ref: "SchemaReplayTest#the runtime role holds no BYPASSRLS and cannot create in the public schema; `php artisan migrate --database=pgsql` exits 1"
        status: pass
    human_judgment: false
  - id: D3
    description: "platform_admins is readable but not writable by the runtime role"
    requirement: RNF-002
    verification:
      - kind: integration
        ref: "SchemaReplayTest#platform_admins is readable but not writable by the runtime role"
        status: pass
    human_judgment: false
  - id: D4
    description: "A valid sign-in returns 200, sets one opaque cookie, and stores only the token hash"
    requirement: RF-004
    verification:
      - kind: integration
        ref: "backend/tests/Feature/Auth/LoginTest.php#signs in with a valid password and stores only the hash"
        status: pass
    human_judgment: false
  - id: D5
    description: "Wrong password and unknown e-mail are indistinguishable, and create no session"
    requirement: RF-004
    verification:
      - kind: integration
        ref: "LoginTest#rejects a wrong password with a generic 401 and creates no session; #answers an unknown e-mail exactly like a wrong password"
        status: pass
    human_judgment: false
  - id: D6
    description: "A user whose status is not active cannot sign in (403, locked copy key)"
    requirement: RF-004
    verification:
      - kind: integration
        ref: "LoginTest#refuses a user whose status is not active"
        status: pass
    human_judgment: false
  - id: D7
    description: "Two logins produce two distinct sessions; revocation invalidates a cookie immediately"
    requirement: RF-004
    verification:
      - kind: integration
        ref: "LoginTest#issues two distinct sessions for two logins; #answers 401 without a cookie and after the session is revoked"
        status: pass
    human_judgment: false
  - id: D8
    description: "Every authentication request writes one audits row with a correlation id and no secrets"
    requirement: RNF-002
    verification:
      - kind: integration
        ref: "LoginTest#journals every authentication request with a correlation id and no secrets; #journals a failed login as an anonymous row that names no tenant"
        status: pass
    human_judgment: false
  - id: D9
    description: "Bootstrap commands create an identity and grant platform authority idempotently"
    requirement: RF-004
    verification:
      - kind: integration
        ref: "backend/tests/Feature/Auth/BootstrapCommandsTest.php (4 tests)"
        status: pass
    human_judgment: false
  - id: D10
    description: "The login error copy and envelope match what the frontend consumes (code + correlation_id, no field named)"
    requirement: RF-004
    verification: []
    human_judgment: true
    rationale: "The backend can only guarantee the envelope; whether the pt-BR copy is the approved string is a product judgement made in plan 01-02."

metrics:
  duration: 2 sessions
  completed: 2026-11-11
  status: complete
---

# Phase 1: Identity & Tenancy — Plan 01 Summary

**A backend that can be rebuilt from an empty database by one non-superuser role, and that signs a user in with a cookie whose plaintext never reaches PostgreSQL.**

## Performance

- **Duration:** two sessions (Task 1–2 on 2026-11-10, replay repair and Task 3 on 2026-11-11)
- **Tasks:** 3 of 3
- **Commits:** `9a39371`, `373e4a3`, `55a7824`, `3313ce2`, plus the Task 3 commit

## Accomplishments

- Rebuilt the schema chain from zero: `0000_original_db.sql` (the pgAdmin ERD export, 20 tables) is replayed first, then `0001_schema_hardening.sql`, then the forward migrations. Verified on the live database: 32 tables, all owned by `alinova_platform`, FORCE RLS on every one, database owner `alinova_platform`, `alinova` with no superuser/createdb/createrole/bypassrls and no `CREATE` on `public`.
- Removed the last superuser dependency from the chain. `ALTER DATABASE ... OWNER` no longer exists anywhere; the runtime role is created by the platform role with its password injected from `DB_PASSWORD` at replay time.
- Delivered cookie sign-in: opaque 64-char token, SHA-256 persisted, 8-hour lifetime, `httpOnly`/`SameSite=Lax`/`Secure` outside local, generic 401 for unknown e-mail and wrong password alike.
- Delivered `/me` through `app.session_lookup()`, the second narrow `SECURITY DEFINER` door, behind `AppSchemaService`.
- Delivered the request journal: one `audits` row per authentication request, correlation id from `X-Correlation-Id` or a UUID, credentials stripped, written blind (no `RETURNING`).
- Delivered the bootstrap commands, idempotent by design.

## Deviations from the plan (all deliberate)

1. **Laravel 13.40, not Laravel 11** — every 11.x release is blocked by 30 packagist advisories including a TokenGuard bypass. Owner-approved; `composer.json` does not contain `"laravel/framework": "^11.0"` as the plan's acceptance criterion assumed.
2. **`platform:admin` writes through `config('alinova.connections.platform')`** rather than the literal `->connection('pgsql_platform')` the plan's acceptance criterion greps for. Same connection, but the name comes from `config/alinova.php` per the owner's convention — the acceptance check should be read as "writes on the platform connection".
3. **Controllers are flat**: `app/Http/Controllers/AuthController.php` with `login()`/`me()`, not `Api/V1/Auth/LoginController` + `MeController`. Owner correction; the plan's file list is stale on this point.
4. **`app.session_lookup()` migration was not in the plan.** `/me` cannot resolve a cookie under `auth_sessions_select` before a user context exists; the function mirrors `app.login_lookup`.
5. **`audits` identity columns are nullable** (migration `0004`), which the plan's must have "every authentication request writes one audits row" requires and the first-pass schema made impossible.

## Verification

- `cd backend && php artisan test` → **27 passed, 131 assertions**, twice in a row.
- `php artisan migrate --database=pgsql` → exit 1, `permission denied for table migrations`.
- `php artisan route:list --path=api/v1` → `POST api/v1/auth/login`, `GET|HEAD api/v1/me`.
- Live runtime check as `alinova`: `has_schema_privilege(public, CREATE)` false, `CREATE TABLE` rejected with 42501, `has_table_privilege(platform_admins, INSERT)` false.

## Known limits handed to the next plans

- `/me` returns `memberships: []` until plan 01-03 fills it; the shell's "switcher only above one membership" rule therefore renders nothing.
- The journal records `tenant_id`/`company_id` from `audit_tenant_id`/`audit_company_id` request attributes that no controller sets yet — 01-03 and 01-05 populate them.
- `LoginTest` covers the lockout *window* being honoured, but nothing sets `locked_until` yet; plan 01-07 owns the counter and the backoff.
- The suite still points at the live `alinova` database outside `ScratchDatabase`; Phase 2's isolation suite needs a standing test database decision.
