-- ============================================================================
-- Alinova — 0001_schema_hardening.sql
-- Revision 2 — incorporates owner review of revision 1.
--
-- STATUS: APPLIED to the `alinova` database on 2026-11-08, as postgres, in one
--         transaction after the non-transactional ALTER DATABASE step.
--         Verified after the run: 24 tables, 203 columns, 84 policies,
--         289 constraints, 81 indexes, 3 app.* functions; zero unvalidated
--         FKs; RLS enabled and forced on every table; every table owned by
--         alinova_platform; isolation smoke tests passed as alinova.
--
-- RELOCATION (tracked in .planning/STATE.md): this is a raw SQL artifact, not
--         a Laravel migration. As soon as the Laravel skeleton exists in
--         Phase 1, its content must be relocated into database/migrations/
--         so that a fresh database can be rebuilt from zero. It must be run
--         as `alinova_platform` (the owner of every table), never as
--         `alinova` — the runtime role has no DDL rights. An equivalent
--         migration file is therefore about REPLAYING this script, not about
--         re-deriving it.
--
-- Purpose : close the gaps in the first-pass schema before Phase 1 starts.
--           1. roles + ownership (alinova_platform owns, alinova runs)
--           2. structural columns, rename, missing spec columns
--           3. unique business keys (invoices per year/month)
--           4. validated foreign keys + composite tenant-safe FKs
--           5. supporting indexes
--           6. new tables: auth_sessions, tenant_domains, files, invoice_lines
--           7. schema app: RLS context accessors + narrow login lookup
--           8. RLS: ENABLE + FORCE + per-table policies
--           9. least-privilege GRANTs for the runtime role
--          10. verification queries
--
-- Conventions taken from the existing database (deliberately followed):
--   * plural snake_case table names
--   * bigint surrogate keys, FK columns <entity>_id, PK <table>_pkey,
--     FK <column>_fk
--   * varchar for enumerated states, jsonb for payloads, bigint minor units
--     for money, timestamptz for instants
--
-- Ownership / privilege model (owner decision, revision 2):
--   alinova_platform = owns database, schema and every table; creates modules,
--                      roles, plans and any catalogue row that must appear
--                      immutable to tenants. NOBYPASSRLS: its cross-tenant
--                      reach is an explicit policy, visible in pg_policies.
--   alinova          = website runtime role. Non-owner, NOBYPASSRLS.
--                      SELECT on every table; INSERT/UPDATE/DELETE granted per
--                      table and per verb, only where a real flow needs it.
--   Because alinova is not the owner, RLS applies to it with no FORCE needed.
--   FORCE is kept anyway so the policies also bind the owner (defence in
--   depth), and alinova can never DISABLE/NO FORCE the RLS that governs it.
--
-- No views, no stored procedures, no function-per-flow: plain SQL against
-- tables, with RLS + GRANTs doing the work. The only functions are the two
-- context accessors and one login lookup (which exists solely because
-- credentials must be resolved before a tenant exists).
--
-- Run as: alinova_platform (CREATEDB + CREATEROLE), never as postgres:
--          psql -d alinova -U alinova_platform -f this file
--          or `php artisan migrate --database=pgsql_platform`, which
--          substitutes :alinova_password before executing.
--
-- The database is created already owned by alinova_platform
-- (CREATE DATABASE alinova OWNER alinova_platform). There is deliberately no
-- ALTER DATABASE ... OWNER anywhere: ownership is correct from the first
-- statement, alinova never holds pg_database_owner, and no superuser is
-- involved at any point. Sections 1a onwards are one transaction, so any
-- failure rolls the whole structural change back.
-- ============================================================================

-- ============================================================================
-- 1a. RUNTIME ROLE PROVISIONING
--
-- alinova_platform is the only object provisioned by hand (it needs
-- CREATEDB/CREATEROLE, which it cannot grant itself). The runtime role is
-- created here, BY the platform role, so the platform automatically holds
-- ADMIN OPTION on it — which is what makes the COMMENT below legal without
-- superuser.
--
-- :alinova_password is substituted by the replaying migration from the
-- application's DB_PASSWORD. Never write a password into this file.
-- ============================================================================

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'alinova') THEN
        CREATE ROLE alinova
            LOGIN
            NOSUPERUSER
            NOCREATEDB
            NOCREATEROLE
            NOREPLICATION
            NOBYPASSRLS
            PASSWORD :alinova_password;
    ELSE
        -- Only the password may be reassigned here. Rewriting SUPERUSER (even
        -- to NOSUPERUSER) requires the SUPERUSER attribute itself, so the
        -- attribute set above is impossible from the platform role; a role
        -- that already exists was provisioned correctly and is re-asserted by
        -- the invariant check, not by this branch.
        ALTER ROLE alinova PASSWORD :alinova_password;
    END IF;
END $$;

BEGIN;

SET LOCAL client_min_messages = notice;

-- ============================================================================
-- 0. PREFLIGHT — refuse to run on non-empty tables
-- `migrations` is excluded: it is Laravel's bookkeeping table and already
-- holds this chain's own rows by the time hardening runs. It carries no
-- tenant data, and excluding it keeps the preflight an assertion about the
-- schema, not about the migrator.
-- ============================================================================
DO $$
DECLARE
    r      record;
    n      bigint;
    filled text := '';
BEGIN
    FOR r IN
        SELECT c.relname
        FROM pg_class c
        JOIN pg_namespace s ON s.oid = c.relnamespace
        WHERE s.nspname = 'public' AND c.relkind = 'r'
          AND c.relname <> 'migrations'
        ORDER BY 1
    LOOP
        EXECUTE format('SELECT count(*) FROM public.%I', r.relname) INTO n;
        IF n > 0 THEN
            filled := filled || format('%s(%s) ', r.relname, n);
        END IF;
    END LOOP;

    IF filled <> '' THEN
        RAISE EXCEPTION 'ABORT: tables are not empty: %', filled;
    END IF;

    RAISE NOTICE 'preflight ok: all public tables are empty';
END $$;

-- ============================================================================
-- 1b. ROLE AND SCHEMA OWNERSHIP (transactional part)
-- ============================================================================

-- Role comments are documentation, not schema. A non-superuser may only
-- comment on a role on which it holds ADMIN OPTION. True for alinova when this
-- run created it; false when replaying onto a cluster where the role already
-- existed, where the comment is skipped instead of aborting the rebuild.
DO $$
BEGIN
    IF EXISTS (
        SELECT 1
          FROM pg_auth_members m
         WHERE m.member = current_user::regrole
           AND m.roleid = 'alinova'::regrole
           AND m.admin_option
    ) THEN
        COMMENT ON ROLE alinova IS
            'Alinova website runtime role. Non-owner, NOBYPASSRLS, least-privilege grants; RLS policies filter every row it reads or writes.';
    ELSE
        RAISE NOTICE 'role comment skipped: % lacks ADMIN OPTION on alinova', current_user;
    END IF;
END $$;

-- Helper functions live in schema app, never in public (separation of
-- concerns). app is owned by the platform role so the runtime role cannot
-- redefine a SECURITY DEFINER function into a privilege escalation.
CREATE SCHEMA IF NOT EXISTS app;
ALTER SCHEMA app OWNER TO alinova_platform;
COMMENT ON SCHEMA app IS
    'Database-level helpers: RLS context accessors and narrow SECURITY DEFINER lookups. Never tenant data.';

GRANT USAGE ON SCHEMA app TO alinova;

-- Transfer ownership of the first-pass tables from postgres to alinova_platform.
DO $$
DECLARE r record;
BEGIN
    FOR r IN
        SELECT c.relname
        FROM pg_class c
        JOIN pg_namespace s ON s.oid = c.relnamespace
        WHERE s.nspname = 'public' AND c.relkind = 'r'
    LOOP
        EXECUTE format('ALTER TABLE public.%I OWNER TO alinova_platform', r.relname);
    END LOOP;
END $$;

-- ============================================================================
-- 2. STRUCTURAL CHANGES
-- ============================================================================

-- 2.0 Rename assigments -> company_assignments.
--     The first pass misspelled the table and dropped the "company" prefix.
--     The logical model names the entity company_assignments, and the contents
--     are exactly consultant <-> client establishment assignments.
ALTER TABLE assigments RENAME TO company_assignments;
ALTER TABLE company_assignments RENAME CONSTRAINT assigments_pkey TO company_assignments_pkey;
ALTER TABLE company_assignments RENAME CONSTRAINT assigments_id_not_null TO company_assignments_id_not_null;
ALTER TABLE company_assignments RENAME CONSTRAINT assigments_company_id_not_null TO company_assignments_company_id_not_null;
ALTER TABLE company_assignments RENAME CONSTRAINT assigments_membership_id_not_null TO company_assignments_membership_id_not_null;
ALTER TABLE company_assignments RENAME CONSTRAINT assigments_technical_responsible_not_null TO company_assignments_technical_responsible_not_null;
ALTER TABLE company_assignments RENAME CONSTRAINT company_id_fk TO company_assignments_company_id_fk;
ALTER TABLE company_assignments RENAME CONSTRAINT membership_id_fk TO company_assignments_membership_id_fk;

-- 2.1 Identity columns.
--     The first pass created bigint keys with no default and no sequence, so no
--     INSERT could ever succeed. GENERATED BY DEFAULT keeps explicit ids
--     possible for seeds and data migration.
DO $$
DECLARE r record;
BEGIN
    FOR r IN
        SELECT c.relname
        FROM pg_class c
        JOIN pg_namespace s ON s.oid = c.relnamespace
        WHERE s.nspname = 'public'
          AND c.relkind = 'r'
          AND c.relname <> 'migrations'   -- framework bookkeeping, owned by 0003
          AND EXISTS (SELECT 1 FROM pg_attribute a
                      WHERE a.attrelid = c.oid AND a.attname = 'id'
                        AND a.attidentity = '' AND a.attnotnull)
    LOOP
        EXECUTE format(
            'ALTER TABLE public.%I ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY',
            r.relname);
    END LOOP;
END $$;

-- 2.2 Laravel timestamps (standard column names, so no model override needed).
DO $$
DECLARE r record;
BEGIN
    FOR r IN
        SELECT c.relname
        FROM pg_class c
        JOIN pg_namespace s ON s.oid = c.relnamespace
        WHERE s.nspname = 'public' AND c.relkind = 'r'
          AND c.relname <> 'migrations'   -- framework bookkeeping, owned by 0003
    LOOP
        EXECUTE format(
            'ALTER TABLE public.%I
                 ADD COLUMN IF NOT EXISTS created_at timestamptz NOT NULL DEFAULT now(),
                 ADD COLUMN IF NOT EXISTS updated_at timestamptz NOT NULL DEFAULT now()',
            r.relname);
    END LOOP;
END $$;

-- 2.3 roles — align with the logical model (code, is_system, tenant_id).
ALTER TABLE roles ADD COLUMN tenant_id bigint NULL;
ALTER TABLE roles ADD COLUMN code varchar NULL;
ALTER TABLE roles ADD COLUMN is_system boolean NOT NULL DEFAULT false;

COMMENT ON COLUMN roles.tenant_id IS 'NULL = system role shared by every tenant; otherwise the owning tenant (Enterprise custom roles, ADR-003).';
COMMENT ON COLUMN roles.is_system IS 'true for roles shipped with the platform; custom roles exist only on the Enterprise plan.';

-- 2.4 users — invitation-based creation and step-up/second-factor state.
--     A row with status 'invite_pending' is a valid topology artifact: it holds
--     the invited e-mail (and therefore the future identity) while the invite
--     token is outstanding. It cannot authenticate until accepted. Never
--     accepted => removed by the scheduled cleanup timer.
ALTER TABLE users ADD COLUMN status varchar NOT NULL DEFAULT 'invite_pending';
ALTER TABLE users ADD COLUMN invite_token_hash varchar NULL;
ALTER TABLE users ADD COLUMN invite_expires_at timestamptz NULL;
ALTER TABLE users ADD COLUMN invite_accepted_at timestamptz NULL;
ALTER TABLE users ADD COLUMN mfa_enabled boolean NOT NULL DEFAULT false;
ALTER TABLE users ADD COLUMN mfa_secret text NULL;
ALTER TABLE users ADD COLUMN failed_attempts integer NOT NULL DEFAULT 0;
ALTER TABLE users ADD COLUMN locked_until timestamptz NULL;
ALTER TABLE users ADD COLUMN last_login_at timestamptz NULL;

ALTER TABLE users ADD CONSTRAINT users_status_chk
    CHECK (status IN ('invite_pending', 'active', 'disabled'));
-- An invite is usable only while a hash exists and the row is not yet active.
ALTER TABLE users ADD CONSTRAINT users_invite_state_chk
    CHECK (
        (status = 'invite_pending'
             AND invite_token_hash IS NOT NULL
             AND invite_expires_at IS NOT NULL)
        OR (status <> 'invite_pending')
    );

COMMENT ON COLUMN users.status IS 'invite_pending | active | disabled. Only active may authenticate.';
COMMENT ON COLUMN users.invite_token_hash IS 'Hash of the single-use invite token carried by the invitation link; never the token itself.';
COMMENT ON COLUMN users.invite_expires_at IS 'Invitation expiry. Expired invite_pending rows are deleted by the cleanup timer.';
COMMENT ON COLUMN users.mfa_secret IS 'Encrypted at rest by the application key; never returned by any API.';
COMMENT ON COLUMN users.password IS 'Password hash (Laravel default column name). Nullable semantics are handled by status: an invite_pending row has no usable password.';

-- Cleanup timer scans pending invitations that have expired.
CREATE INDEX users_invite_expires_at_idx
    ON users (invite_expires_at) WHERE status = 'invite_pending';

-- 2.5 tenants (the consultancy) — logical-model columns.
ALTER TABLE tenants ADD COLUMN document varchar NULL;
ALTER TABLE tenants ADD COLUMN status varchar NOT NULL DEFAULT 'active';
ALTER TABLE tenants ADD COLUMN contact jsonb NULL;

ALTER TABLE tenants ADD CONSTRAINT tenants_status_chk
    CHECK (status IN ('active', 'suspended', 'cancelled'));

COMMENT ON COLUMN tenants.document IS 'Consultancy registration document (CNPJ/CPF). Unique across the platform when present.';
COMMENT ON COLUMN tenants.status IS 'active | suspended | cancelled. Suspension blocks access and preserves every row (RF-007).';
COMMENT ON COLUMN tenants.contact IS 'Billing/administrative contact: {name, email, phone}.';

-- A registration document identifies one consultancy on the platform.
CREATE UNIQUE INDEX tenants_document_key
    ON tenants (lower(document)) WHERE document IS NOT NULL;

-- 2.6 memberships — logical-model columns.
ALTER TABLE memberships ADD COLUMN type varchar NOT NULL DEFAULT 'consultant';
ALTER TABLE memberships ADD COLUMN status varchar NOT NULL DEFAULT 'invited';
ALTER TABLE memberships ADD COLUMN registration_number varchar NULL;

ALTER TABLE memberships ADD CONSTRAINT memberships_type_chk
    CHECK (type IN ('admin', 'consultant', 'company_user'));
ALTER TABLE memberships ADD CONSTRAINT memberships_status_chk
    CHECK (status IN ('invited', 'active', 'disabled'));

COMMENT ON COLUMN memberships.type IS 'admin | consultant | company_user.';
COMMENT ON COLUMN memberships.status IS 'invited | active | disabled. Disabled invalidates the member''s sessions immediately (RF-005).';
COMMENT ON COLUMN memberships.registration_number IS 'Professional council registration (e.g. CRN) when the membership is the Technical Responsible.';
COMMENT ON COLUMN memberships.technical_responsible IS 'Legal designation (RT), not an RBAC role. Approvals must record who held it at that moment.';

-- 2.7 companies (client establishments) — logical-model columns.
ALTER TABLE companies ADD COLUMN legal_name varchar NULL;
ALTER TABLE companies ADD COLUMN trade_name varchar NULL;
ALTER TABLE companies ADD COLUMN document varchar NULL;
ALTER TABLE companies ADD COLUMN status varchar NOT NULL DEFAULT 'active';

ALTER TABLE companies ADD CONSTRAINT companies_status_chk
    CHECK (status IN ('active', 'inactive'));

COMMENT ON COLUMN companies.name IS 'Display name used by the consultancy in lists (kept from the first pass).';
COMMENT ON COLUMN companies.status IS 'active | inactive. Deactivation, never deletion.';

-- A document identifies one establishment inside one consultancy portfolio.
CREATE UNIQUE INDEX companies_tenant_id_document_key
    ON companies (tenant_id, lower(document)) WHERE document IS NOT NULL;

-- 2.8 Denormalised tenant_id on every table that belongs to a tenant.
--     Required by spec §2.10 ("Integridade referencial"): it is what makes a
--     uniform, indexable RLS policy possible and what allows the composite FKs
--     in §4.3 that forbid cross-tenant relationships.
ALTER TABLE invoices             ADD COLUMN tenant_id bigint NULL;
ALTER TABLE payments             ADD COLUMN tenant_id bigint NULL;
ALTER TABLE company_assignments  ADD COLUMN tenant_id bigint NULL;
ALTER TABLE company_modules      ADD COLUMN tenant_id bigint NULL;
ALTER TABLE subscription_modules ADD COLUMN tenant_id bigint NULL;

ALTER TABLE invoices             ALTER COLUMN tenant_id SET NOT NULL;
ALTER TABLE payments             ALTER COLUMN tenant_id SET NOT NULL;
ALTER TABLE company_assignments  ALTER COLUMN tenant_id SET NOT NULL;
ALTER TABLE company_modules      ALTER COLUMN tenant_id SET NOT NULL;
ALTER TABLE subscription_modules ALTER COLUMN tenant_id SET NOT NULL;

COMMENT ON COLUMN invoices.tenant_id             IS 'Denormalised from subscriptions; composite FK forbids another tenant''s subscription.';
COMMENT ON COLUMN payments.tenant_id             IS 'Denormalised from invoices; composite FK forbids another tenant''s invoice.';
COMMENT ON COLUMN company_assignments.tenant_id  IS 'Denormalised from memberships/companies; both composite FKs guarantee one tenant.';
COMMENT ON COLUMN company_modules.tenant_id      IS 'Denormalised from companies; composite FK.';
COMMENT ON COLUMN subscription_modules.tenant_id IS 'Denormalised from subscriptions; composite FK.';

-- 2.9 invoices — the billing month.
--     due_period and grace_period are offsets in days, identical on every
--     invoice of a given contract, so they cannot identify a billing cycle.
--     period_year + period_month are the cycle itself, which is what makes
--     "one invoice per consultancy per month" enforceable.
ALTER TABLE invoices ADD COLUMN period_year smallint NULL;
ALTER TABLE invoices ADD COLUMN period_month smallint NULL;

ALTER TABLE invoices ALTER COLUMN period_year  SET NOT NULL;
ALTER TABLE invoices ALTER COLUMN period_month SET NOT NULL;

ALTER TABLE invoices ADD CONSTRAINT invoices_period_month_chk
    CHECK (period_month BETWEEN 1 AND 12);
ALTER TABLE invoices ADD CONSTRAINT invoices_period_year_chk
    CHECK (period_year BETWEEN 2000 AND 2100);

COMMENT ON COLUMN invoices.period_year   IS 'Billing cycle year (e.g. 2026).';
COMMENT ON COLUMN invoices.period_month  IS 'Billing cycle month, 1..12. With period_year it identifies the cycle uniquely per tenant.';
COMMENT ON COLUMN invoices.due_period    IS 'Payment offset in days applied to every invoice of the contract (a constant, not a date).';
COMMENT ON COLUMN invoices.grace_period  IS 'Grace window offset in days before overdue handling (a constant, not a date).';

-- ============================================================================
-- 3. UNIQUE BUSINESS KEYS
-- ============================================================================

-- identity -------------------------------------------------------------------
-- Email is the login handle and must be unique regardless of case. An
-- expression index is used because varchar comparison is case-sensitive and no
-- citext extension is installed (deliberate: no extension dependency).
CREATE UNIQUE INDEX users_email_lower_key ON users (lower(email));

-- tenancy --------------------------------------------------------------------
ALTER TABLE memberships ADD CONSTRAINT memberships_user_id_tenant_id_key UNIQUE (user_id, tenant_id);
ALTER TABLE memberships ADD CONSTRAINT memberships_tenant_id_id_key     UNIQUE (tenant_id, id);

-- composite-FK anchor keys: a child proves "same tenant" by referencing
-- (tenant_id, parent_id) instead of parent_id alone.
ALTER TABLE companies     ADD CONSTRAINT companies_tenant_id_id_key     UNIQUE (tenant_id, id);
ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_tenant_id_id_key UNIQUE (tenant_id, id);
ALTER TABLE invoices      ADD CONSTRAINT invoices_tenant_id_id_key      UNIQUE (tenant_id, id);

-- one active subscription per tenant at a time (spec §3: suspension changes
-- status and never deletes; a tenant is billed by one active subscription)
CREATE UNIQUE INDEX subscriptions_one_active_per_tenant_key
    ON subscriptions (tenant_id) WHERE status = 'active';

-- rbac -----------------------------------------------------------------------
-- System roles (tenant_id IS NULL) collide on (NULL, code) under a plain
-- UNIQUE, so two partial indexes are used instead.
CREATE UNIQUE INDEX roles_system_code_key ON roles (code) WHERE tenant_id IS NULL;
CREATE UNIQUE INDEX roles_tenant_code_key ON roles (tenant_id, code) WHERE tenant_id IS NOT NULL;
CREATE UNIQUE INDEX roles_tenant_name_key ON roles (tenant_id, name) WHERE tenant_id IS NOT NULL;
ALTER TABLE role_permissions    ADD CONSTRAINT role_permissions_role_id_permission_id_key       UNIQUE (role_id, permission_id);
ALTER TABLE profile_permissions ADD CONSTRAINT profile_permissions_profile_id_permission_id_key UNIQUE (profile_id, permission_id);
ALTER TABLE permissions         ADD CONSTRAINT permissions_name_key                             UNIQUE (name);
ALTER TABLE profiles            ADD CONSTRAINT profiles_name_key                                UNIQUE (name);

-- catalogue ------------------------------------------------------------------
ALTER TABLE modules     ADD CONSTRAINT modules_name_key       UNIQUE (name);
ALTER TABLE plans       ADD CONSTRAINT plans_code_key         UNIQUE (code);
ALTER TABLE plan_limits ADD CONSTRAINT plan_limits_plan_id_key UNIQUE (plan_id);

-- establishments and portfolio -----------------------------------------------
ALTER TABLE company_assignments ADD CONSTRAINT company_assignments_membership_id_company_id_key
    UNIQUE (membership_id, company_id);
ALTER TABLE company_modules ADD CONSTRAINT company_modules_company_id_module_id_key
    UNIQUE (company_id, module_id);

-- billing --------------------------------------------------------------------
ALTER TABLE subscription_modules ADD CONSTRAINT subscription_modules_subscription_id_module_id_key
    UNIQUE (subscription_id, module_id);

-- One invoice per consultancy per billing month. period_year + period_month is
-- the cycle; due_period cannot express it because it is constant across
-- invoices. Deliberately keyed on the tenant, not the subscription: a plan
-- change mid-month still produces a single invoice for that month.
ALTER TABLE invoices ADD CONSTRAINT invoices_tenant_id_period_year_period_month_key
    UNIQUE (tenant_id, period_year, period_month);

-- RF-041 idempotency of gateway confirmations: external_payment_key is the
-- idempotency key and is the only uniqueness that matters here. The provider's
-- own transaction id is stored for traceability, not as a key.
ALTER TABLE payments ADD CONSTRAINT payments_external_payment_key_key UNIQUE (external_payment_key);

COMMENT ON COLUMN payments.external_payment_key IS 'Idempotency key of the gateway confirmation (RF-041). Unique across the platform.';
COMMENT ON COLUMN payments.external_payment_id  IS 'Gateway transaction identifier, kept for reconciliation only; not a uniqueness key.';

-- ============================================================================
-- 4. FOREIGN KEYS
-- ============================================================================

-- 4.1 Validate every FK left NOT VALID by the first pass. The tables are empty,
--     so validation is immediate; from here on any violation blocks the write.
ALTER TABLE tenants             VALIDATE CONSTRAINT style_id_fk;
ALTER TABLE memberships         VALIDATE CONSTRAINT role_id_fk;
ALTER TABLE memberships         VALIDATE CONSTRAINT tenant_id_fk;
ALTER TABLE memberships         VALIDATE CONSTRAINT user_id_fk;
ALTER TABLE permissions         VALIDATE CONSTRAINT module_id_fk;
ALTER TABLE role_permissions    VALIDATE CONSTRAINT permission_id_fk;
ALTER TABLE role_permissions    VALIDATE CONSTRAINT role_id_fk;
ALTER TABLE profile_permissions VALIDATE CONSTRAINT permission_id_fk;
ALTER TABLE profile_permissions VALIDATE CONSTRAINT profile_id_fk;
ALTER TABLE audits              VALIDATE CONSTRAINT company_id_fk;
ALTER TABLE audits              VALIDATE CONSTRAINT tenant_id_fk;
ALTER TABLE audits              VALIDATE CONSTRAINT user_id_fk;
ALTER TABLE companies           VALIDATE CONSTRAINT tenant_id_fk;
ALTER TABLE company_assignments VALIDATE CONSTRAINT company_assignments_company_id_fk;
ALTER TABLE company_assignments VALIDATE CONSTRAINT company_assignments_membership_id_fk;
ALTER TABLE plan_limits         VALIDATE CONSTRAINT plan_id_fk;
ALTER TABLE subscriptions       VALIDATE CONSTRAINT plan_id_fk;
ALTER TABLE subscriptions       VALIDATE CONSTRAINT tenant_id_fk;
ALTER TABLE subscription_modules VALIDATE CONSTRAINT module_id_fk;
ALTER TABLE subscription_modules VALIDATE CONSTRAINT subscription_id_fk;
ALTER TABLE invoices            VALIDATE CONSTRAINT subscription_id_fk;
ALTER TABLE payments            VALIDATE CONSTRAINT invoice_id_fk;
ALTER TABLE company_modules     VALIDATE CONSTRAINT company_id_fk;
ALTER TABLE company_modules     VALIDATE CONSTRAINT module_id_fk;

-- 4.2 New tenant links (the denormalised tenant_id must point at a real tenant).
ALTER TABLE invoices             ADD CONSTRAINT invoices_tenant_id_fk             FOREIGN KEY (tenant_id) REFERENCES tenants (id);
ALTER TABLE payments             ADD CONSTRAINT payments_tenant_id_fk             FOREIGN KEY (tenant_id) REFERENCES tenants (id);
ALTER TABLE company_assignments  ADD CONSTRAINT company_assignments_tenant_id_fk  FOREIGN KEY (tenant_id) REFERENCES tenants (id);
ALTER TABLE company_modules      ADD CONSTRAINT company_modules_tenant_id_fk      FOREIGN KEY (tenant_id) REFERENCES tenants (id);
ALTER TABLE subscription_modules ADD CONSTRAINT subscription_modules_tenant_id_fk FOREIGN KEY (tenant_id) REFERENCES tenants (id);
ALTER TABLE roles                ADD CONSTRAINT roles_tenant_id_fk                FOREIGN KEY (tenant_id) REFERENCES tenants (id);

-- 4.3 Composite, tenant-safe FKs (spec §2.10). These make a cross-tenant
--     relationship impossible, not merely discouraged.
ALTER TABLE company_assignments ADD CONSTRAINT company_assignments_tenant_id_membership_id_fk
    FOREIGN KEY (tenant_id, membership_id) REFERENCES memberships (tenant_id, id);
ALTER TABLE company_assignments ADD CONSTRAINT company_assignments_tenant_id_company_id_fk
    FOREIGN KEY (tenant_id, company_id) REFERENCES companies (tenant_id, id);
ALTER TABLE company_modules ADD CONSTRAINT company_modules_tenant_id_company_id_fk
    FOREIGN KEY (tenant_id, company_id) REFERENCES companies (tenant_id, id);
ALTER TABLE subscription_modules ADD CONSTRAINT subscription_modules_tenant_id_subscription_id_fk
    FOREIGN KEY (tenant_id, subscription_id) REFERENCES subscriptions (tenant_id, id);
ALTER TABLE invoices ADD CONSTRAINT invoices_tenant_id_subscription_id_fk
    FOREIGN KEY (tenant_id, subscription_id) REFERENCES subscriptions (tenant_id, id);
ALTER TABLE payments ADD CONSTRAINT payments_tenant_id_invoice_id_fk
    FOREIGN KEY (tenant_id, invoice_id) REFERENCES invoices (tenant_id, id);
ALTER TABLE audits ADD CONSTRAINT audits_tenant_id_company_id_fk
    FOREIGN KEY (tenant_id, company_id) REFERENCES companies (tenant_id, id);

-- ============================================================================
-- 5. INDEXES
--    The specification's "Índices previstos" list against the real column names.
-- ============================================================================

CREATE INDEX memberships_user_id_status_idx   ON memberships (user_id, status);
CREATE INDEX memberships_tenant_id_status_idx ON memberships (tenant_id, status);

CREATE INDEX companies_tenant_id_status_idx   ON companies (tenant_id, status);

CREATE INDEX company_assignments_membership_id_idx ON company_assignments (membership_id);
CREATE INDEX company_assignments_company_id_idx    ON company_assignments (company_id);
CREATE INDEX company_assignments_tenant_id_idx     ON company_assignments (tenant_id);

CREATE INDEX invoices_tenant_id_status_period_idx ON invoices (tenant_id, status, period_year, period_month);
CREATE INDEX invoices_tenant_id_subscription_id_idx ON invoices (tenant_id, subscription_id);

CREATE INDEX payments_tenant_id_invoice_id_idx ON payments (tenant_id, invoice_id);

CREATE INDEX audits_tenant_id_created_at_idx  ON audits (tenant_id, created_at);
CREATE INDEX audits_company_id_created_at_idx ON audits (company_id, created_at);

CREATE INDEX roles_tenant_id_idx                    ON roles (tenant_id);
CREATE INDEX permissions_module_id_idx              ON permissions (module_id);
CREATE INDEX role_permissions_permission_id_idx     ON role_permissions (permission_id);
CREATE INDEX profile_permissions_permission_id_idx  ON profile_permissions (permission_id);
CREATE INDEX profile_permissions_profile_id_idx     ON profile_permissions (profile_id);
CREATE INDEX subscriptions_tenant_id_status_idx     ON subscriptions (tenant_id, status);
CREATE INDEX subscriptions_plan_id_idx              ON subscriptions (plan_id);
CREATE INDEX company_modules_tenant_id_module_id_idx      ON company_modules (tenant_id, module_id);
CREATE INDEX subscription_modules_tenant_id_module_id_idx ON subscription_modules (tenant_id, module_id);

-- ============================================================================
-- 6. NEW TABLES
--    Names follow the database convention (plural snake_case); types follow the
--    database (bigint keys, varchar states, bigint money).
-- ============================================================================

-- 6.1 auth_sessions — session inventory and server-side revocation. Sanctum
--     tokens are hashed; the row is what makes "deactivation invalidates that
--     member's sessions immediately" possible (RF-005).
CREATE TABLE auth_sessions (
    id            bigint GENERATED BY DEFAULT AS IDENTITY,
    user_id       bigint      NOT NULL,
    tenant_id     bigint      NULL,
    token_hash    varchar     NOT NULL,
    ip            inet        NULL,
    user_agent    text        NULL,
    expires_at    timestamptz NOT NULL,
    revoked_at    timestamptz NULL,
    mfa_satisfied boolean     NOT NULL DEFAULT false,
    created_at    timestamptz NOT NULL DEFAULT now(),
    updated_at    timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT auth_sessions_pkey           PRIMARY KEY (id),
    CONSTRAINT auth_sessions_token_hash_key UNIQUE (token_hash),
    CONSTRAINT auth_sessions_user_id_fk     FOREIGN KEY (user_id)   REFERENCES users (id),
    CONSTRAINT auth_sessions_tenant_id_fk   FOREIGN KEY (tenant_id) REFERENCES tenants (id)
);

COMMENT ON TABLE  auth_sessions IS 'One row per issued session/token. Revoking or deleting a row terminates that session from any device (RF-005).';
COMMENT ON COLUMN auth_sessions.tenant_id IS 'Tenant active for the session; NULL between password success and tenant selection.';
COMMENT ON COLUMN auth_sessions.token_hash IS 'Hash of the bearer token; the plaintext token is never stored.';

CREATE INDEX auth_sessions_user_id_expires_at_idx ON auth_sessions (user_id, expires_at);
CREATE INDEX auth_sessions_tenant_id_idx          ON auth_sessions (tenant_id);

-- 6.2 tenant_domains — custom domain -> tenant resolution (ADR-014, RF-013).
--     Resolves branding and login routing ONLY; never an authorization input.
CREATE TABLE tenant_domains (
    id                 bigint GENERATED BY DEFAULT AS IDENTITY,
    tenant_id          bigint      NOT NULL,
    domain             varchar     NOT NULL,
    verification_token varchar     NOT NULL,
    verified_at        timestamptz NULL,
    tls_status         varchar     NOT NULL DEFAULT 'pending',
    status             varchar     NOT NULL DEFAULT 'inactive',
    created_at         timestamptz NOT NULL DEFAULT now(),
    updated_at         timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT tenant_domains_pkey         PRIMARY KEY (id),
    CONSTRAINT tenant_domains_domain_key   UNIQUE (domain),
    CONSTRAINT tenant_domains_tenant_id_fk FOREIGN KEY (tenant_id) REFERENCES tenants (id),
    CONSTRAINT tenant_domains_domain_lower_chk CHECK (domain = lower(domain)),
    CONSTRAINT tenant_domains_tls_status_chk   CHECK (tls_status IN ('pending', 'issued', 'failed')),
    CONSTRAINT tenant_domains_status_chk       CHECK (status IN ('active', 'inactive'))
);

COMMENT ON TABLE tenant_domains IS 'Custom domain -> tenant mapping (ADR-014). Used for branding and login routing, never for authorization.';

CREATE INDEX tenant_domains_tenant_id_status_idx ON tenant_domains (tenant_id, status);

-- 6.3 files — private object storage metadata and malware scan state (RF-042).
CREATE TABLE files (
    id            bigint GENERATED BY DEFAULT AS IDENTITY,
    tenant_id     bigint      NOT NULL,
    owner_type    varchar     NOT NULL,
    owner_id      bigint      NOT NULL,
    storage_key   varchar     NOT NULL,
    original_name varchar     NOT NULL,
    mime          varchar     NOT NULL,
    size_bytes    bigint      NOT NULL,
    checksum      varchar     NOT NULL,
    scan_status   varchar     NOT NULL DEFAULT 'pending',
    status        varchar     NOT NULL DEFAULT 'quarantined',
    uploaded_by   bigint      NULL,
    created_at    timestamptz NOT NULL DEFAULT now(),
    updated_at    timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT files_pkey                      PRIMARY KEY (id),
    CONSTRAINT files_tenant_id_storage_key_key UNIQUE (tenant_id, storage_key),
    CONSTRAINT files_tenant_id_id_key          UNIQUE (tenant_id, id),
    CONSTRAINT files_tenant_id_fk              FOREIGN KEY (tenant_id)   REFERENCES tenants (id),
    CONSTRAINT files_uploaded_by_fk            FOREIGN KEY (uploaded_by) REFERENCES users (id),
    CONSTRAINT files_scan_status_chk           CHECK (scan_status IN ('pending', 'clean', 'infected', 'error')),
    CONSTRAINT files_status_chk                CHECK (status IN ('quarantined', 'available', 'rejected')),
    CONSTRAINT files_size_bytes_chk            CHECK (size_bytes >= 0)
);

COMMENT ON TABLE  files IS 'Private S3 object metadata. A row is usable only when status = available; anything else is quarantined and served to nobody (ADR-011, RF-042).';
COMMENT ON COLUMN files.owner_type IS 'Polymorphic owner discriminator: company | document | visit | report.';
COMMENT ON COLUMN files.storage_key IS 'Object key inside the private bucket; never a public URL.';

CREATE INDEX files_tenant_id_status_idx ON files (tenant_id, status);
CREATE INDEX files_tenant_id_owner_type_owner_id_idx ON files (tenant_id, owner_type, owner_id);

-- 6.4 invoice_lines — auditable composition of an invoice (spec §3).
CREATE TABLE invoice_lines (
    id          bigint GENERATED BY DEFAULT AS IDENTITY,
    tenant_id   bigint        NOT NULL,
    invoice_id  bigint        NOT NULL,
    line_number smallint      NOT NULL,
    description varchar       NOT NULL,
    quantity    numeric(12,4) NOT NULL DEFAULT 1,
    unit_price  bigint        NOT NULL,
    amount      bigint        NOT NULL,
    created_at  timestamptz   NOT NULL DEFAULT now(),
    updated_at  timestamptz   NOT NULL DEFAULT now(),
    CONSTRAINT invoice_lines_pkey                       PRIMARY KEY (id),
    CONSTRAINT invoice_lines_invoice_id_line_number_key UNIQUE (invoice_id, line_number),
    CONSTRAINT invoice_lines_tenant_id_id_key           UNIQUE (tenant_id, id),
    CONSTRAINT invoice_lines_tenant_id_fk               FOREIGN KEY (tenant_id)  REFERENCES tenants (id),
    CONSTRAINT invoice_lines_tenant_id_invoice_id_fk    FOREIGN KEY (tenant_id, invoice_id) REFERENCES invoices (tenant_id, id),
    CONSTRAINT invoice_lines_quantity_chk               CHECK (quantity > 0),
    CONSTRAINT invoice_lines_amount_chk                 CHECK (amount >= 0)
);

COMMENT ON TABLE  invoice_lines IS 'Line-by-line composition of an invoice, kept for audit and re-presentation.';
COMMENT ON COLUMN invoice_lines.unit_price IS 'Minor currency units (cents), matching invoices.amount.';
COMMENT ON COLUMN invoice_lines.amount IS 'Minor currency units; expected to equal quantity * unit_price and validated by the application.';

CREATE INDEX invoice_lines_tenant_id_invoice_id_idx ON invoice_lines (tenant_id, invoice_id);

-- Ownership of every new table follows the rule in §1.
ALTER TABLE auth_sessions  OWNER TO alinova_platform;
ALTER TABLE tenant_domains OWNER TO alinova_platform;
ALTER TABLE files          OWNER TO alinova_platform;
ALTER TABLE invoice_lines  OWNER TO alinova_platform;

-- ============================================================================
-- 7. SCHEMA app
-- ============================================================================

-- 7.1 Context accessors. current_setting(name, true) returns NULL when unset, so
--     a session that never received a context sees zero rows instead of
--     everything: the policies fail closed. A malformed value also yields NULL
--     rather than erroring at the policy site.
CREATE OR REPLACE FUNCTION app.current_tenant_id() RETURNS bigint
LANGUAGE sql STABLE
AS $$
    SELECT CASE
             WHEN current_setting('app.tenant_id', true) ~ '^[0-9]{1,18}$'
             THEN current_setting('app.tenant_id', true)::bigint
           END
$$;

CREATE OR REPLACE FUNCTION app.current_user_id() RETURNS bigint
LANGUAGE sql STABLE
AS $$
    SELECT CASE
             WHEN current_setting('app.user_id', true) ~ '^[0-9]{1,18}$'
             THEN current_setting('app.user_id', true)::bigint
           END
$$;

COMMENT ON FUNCTION app.current_tenant_id() IS
    'Active tenant for the transaction (SET LOCAL app.tenant_id). NULL when unset, empty or malformed — policies then match no rows.';
COMMENT ON FUNCTION app.current_user_id() IS
    'Authenticated user for the transaction (SET LOCAL app.user_id). NULL when unset, empty or malformed.';

-- 7.2 Login lookup.
--     Chicken-and-egg: credentials are resolved before a tenant exists, but the
--     users policy only exposes rows of the current user or current tenant.
--     This is the single narrow hole: one row, matched by exact e-mail, used by
--     the login path only. It runs as the table owner, which is bound by RLS
--     (FORCE) but reaches every row through its explicit platform policy.
CREATE OR REPLACE FUNCTION app.login_lookup(p_email text)
RETURNS TABLE (id bigint, email varchar, password varchar, status varchar,
               failed_attempts integer, locked_until timestamptz, mfa_enabled boolean)
LANGUAGE sql STABLE SECURITY DEFINER
SET search_path = pg_catalog, public
AS $$
    SELECT u.id, u.email, u.password, u.status,
           u.failed_attempts, u.locked_until, u.mfa_enabled
    FROM public.users u
    WHERE lower(u.email) = lower(p_email)
$$;

ALTER FUNCTION app.login_lookup(text) OWNER TO alinova_platform;

COMMENT ON FUNCTION app.login_lookup(text) IS
    'Resolves a user by e-mail before any tenant context exists. SECURITY DEFINER; exactly one row and only the columns the login path needs.';

REVOKE ALL ON FUNCTION app.current_tenant_id() FROM PUBLIC;
REVOKE ALL ON FUNCTION app.current_user_id()   FROM PUBLIC;
REVOKE ALL ON FUNCTION app.login_lookup(text)  FROM PUBLIC;

GRANT EXECUTE ON FUNCTION app.current_tenant_id() TO alinova;
GRANT EXECUTE ON FUNCTION app.current_user_id()   TO alinova;
GRANT EXECUTE ON FUNCTION app.login_lookup(text)  TO alinova;

-- ============================================================================
-- 8. ROW LEVEL SECURITY
--
--    Shape of the policy set, per table class:
--
--    (a) TENANT TABLES — one policy per verb, keyed on
--        tenant_id = app.current_tenant_id(). INSERT/UPDATE also carry
--        WITH CHECK so a row cannot be written into another tenant.
--    (b) LINK TABLES — same, plus DELETE: removing a link is a relationship
--        change, not the deletion of business data.
--    (c) CATALOGUE TABLES (modules, plans, plan_limits, permissions, profiles,
--        profile_permissions) — SELECT only for alinova. No write policy means
--        the rows are immutable to the runtime role and only alinova_platform
--        can change them.
--    (d) APPEND-ONLY (audits) — SELECT and INSERT only.
--
--    No business table carries a DELETE policy: physical deletion of business
--    rows is impossible through the runtime role, which is the data-integrity
--    constraint expressed at the database level. Real deletion is the LGPD flow
--    (Phase 7), executed by the platform role.
--
--    FORCE ROW LEVEL SECURITY is on so the policies also bind the owner
--    (defence in depth). The runtime role is not the owner, so it is bound
--    regardless.
-- ============================================================================

DO $$
DECLARE r record;
BEGIN
    FOR r IN
        SELECT c.relname
        FROM pg_class c
        JOIN pg_namespace s ON s.oid = c.relnamespace
        WHERE s.nspname = 'public' AND c.relkind = 'r'
          AND c.relname <> 'migrations'   -- framework bookkeeping, owned by 0003
    LOOP
        EXECUTE format('ALTER TABLE public.%I ENABLE ROW LEVEL SECURITY', r.relname);
        EXECUTE format('ALTER TABLE public.%I FORCE  ROW LEVEL SECURITY', r.relname);
    END LOOP;
END $$;

-- 8.0 Platform policy: the ONLY path that crosses tenants, written as a named
--     policy on every table instead of an invisible BYPASSRLS attribute, so
--     "who can see everything" is auditable in pg_policies.
DO $$
DECLARE r record;
BEGIN
    FOR r IN
        SELECT c.relname
        FROM pg_class c
        JOIN pg_namespace s ON s.oid = c.relnamespace
        WHERE s.nspname = 'public' AND c.relkind = 'r'
          AND c.relname <> 'migrations'   -- framework bookkeeping, owned by 0003
    LOOP
        EXECUTE format('DROP POLICY IF EXISTS %I ON public.%I',
                       r.relname || '_platform_all', r.relname);
        EXECUTE format('CREATE POLICY %I ON public.%I TO alinova_platform USING (true) WITH CHECK (true)',
                       r.relname || '_platform_all', r.relname);
    END LOOP;
END $$;

-- 8.1 (a) TENANT TABLES -------------------------------------------------------

-- tenants: a tenant reads and edits its own row. Creation is a platform
-- operation (success criterion 1: platform admin creates the consultancy).
CREATE POLICY tenants_select ON tenants FOR SELECT TO alinova
    USING (id = app.current_tenant_id());
CREATE POLICY tenants_update ON tenants FOR UPDATE TO alinova
    USING (id = app.current_tenant_id())
    WITH CHECK (id = app.current_tenant_id());

-- users: global identity, no tenant. Invitation creates a row inside the
-- inviting admin's tenant context; the row is then visible to itself and to
-- members of its tenant(s). Login uses app.login_lookup.
CREATE POLICY users_select ON users FOR SELECT TO alinova
    USING (
        id = app.current_user_id()
        OR EXISTS (
               SELECT 1 FROM memberships m
               WHERE m.user_id = users.id
                 AND m.tenant_id = app.current_tenant_id()
           )
    );
-- An invitation always happens inside a tenant context, so no orphan identity
-- can be created by the runtime role outside a consultancy.
CREATE POLICY users_insert ON users FOR INSERT TO alinova
    WITH CHECK (app.current_tenant_id() IS NOT NULL);
CREATE POLICY users_update ON users FOR UPDATE TO alinova
    USING (id = app.current_user_id()
           OR EXISTS (SELECT 1 FROM memberships m
                      WHERE m.user_id = users.id
                        AND m.tenant_id = app.current_tenant_id()))
    WITH CHECK (id = app.current_user_id()
                OR EXISTS (SELECT 1 FROM memberships m
                           WHERE m.user_id = users.id
                             AND m.tenant_id = app.current_tenant_id()));

-- memberships: invitations create rows, acceptance and deactivation update
-- status.
CREATE POLICY memberships_select ON memberships FOR SELECT TO alinova
    USING (tenant_id = app.current_tenant_id() OR user_id = app.current_user_id());
CREATE POLICY memberships_insert ON memberships FOR INSERT TO alinova
    WITH CHECK (tenant_id = app.current_tenant_id());
CREATE POLICY memberships_update ON memberships FOR UPDATE TO alinova
    USING (tenant_id = app.current_tenant_id() OR user_id = app.current_user_id())
    WITH CHECK (tenant_id = app.current_tenant_id() OR user_id = app.current_user_id());

-- styles: reached through the tenant that points at it (tenants.style_id).
CREATE POLICY styles_select ON styles FOR SELECT TO alinova
    USING (EXISTS (SELECT 1 FROM tenants t
                   WHERE t.style_id = styles.id
                     AND t.id = app.current_tenant_id()));
CREATE POLICY styles_update ON styles FOR UPDATE TO alinova
    USING (EXISTS (SELECT 1 FROM tenants t
                   WHERE t.style_id = styles.id
                     AND t.id = app.current_tenant_id()))
    WITH CHECK (EXISTS (SELECT 1 FROM tenants t
                        WHERE t.style_id = styles.id
                          AND t.id = app.current_tenant_id()));

-- roles: system roles (tenant_id IS NULL) are readable by everyone and writable
-- by nobody at runtime; custom roles are tenant-scoped.
CREATE POLICY roles_select ON roles FOR SELECT TO alinova
    USING (tenant_id IS NULL OR tenant_id = app.current_tenant_id());
CREATE POLICY roles_insert ON roles FOR INSERT TO alinova
    WITH CHECK (tenant_id = app.current_tenant_id());
CREATE POLICY roles_update ON roles FOR UPDATE TO alinova
    USING (tenant_id = app.current_tenant_id())
    WITH CHECK (tenant_id = app.current_tenant_id());

-- role_permissions: a grant belongs to a role, which may be system-wide.
CREATE POLICY role_permissions_select ON role_permissions FOR SELECT TO alinova
    USING (EXISTS (SELECT 1 FROM roles r
                   WHERE r.id = role_permissions.role_id
                     AND (r.tenant_id IS NULL OR r.tenant_id = app.current_tenant_id())));
CREATE POLICY role_permissions_insert ON role_permissions FOR INSERT TO alinova
    WITH CHECK (EXISTS (SELECT 1 FROM roles r
                        WHERE r.id = role_permissions.role_id
                          AND r.tenant_id = app.current_tenant_id()));
CREATE POLICY role_permissions_delete ON role_permissions FOR DELETE TO alinova
    USING (EXISTS (SELECT 1 FROM roles r
                   WHERE r.id = role_permissions.role_id
                     AND r.tenant_id = app.current_tenant_id()));

-- companies (client establishments)
CREATE POLICY companies_select ON companies FOR SELECT TO alinova
    USING (tenant_id = app.current_tenant_id());
CREATE POLICY companies_insert ON companies FOR INSERT TO alinova
    WITH CHECK (tenant_id = app.current_tenant_id());
CREATE POLICY companies_update ON companies FOR UPDATE TO alinova
    USING (tenant_id = app.current_tenant_id())
    WITH CHECK (tenant_id = app.current_tenant_id());

-- company_assignments (consultant <-> establishment): link table.
CREATE POLICY company_assignments_select ON company_assignments FOR SELECT TO alinova
    USING (tenant_id = app.current_tenant_id());
CREATE POLICY company_assignments_insert ON company_assignments FOR INSERT TO alinova
    WITH CHECK (tenant_id = app.current_tenant_id());
CREATE POLICY company_assignments_update ON company_assignments FOR UPDATE TO alinova
    USING (tenant_id = app.current_tenant_id())
    WITH CHECK (tenant_id = app.current_tenant_id());
CREATE POLICY company_assignments_delete ON company_assignments FOR DELETE TO alinova
    USING (tenant_id = app.current_tenant_id());

-- subscriptions: created by the platform on signup; the tenant's billing flow
-- reads it and changes status only.
CREATE POLICY subscriptions_select ON subscriptions FOR SELECT TO alinova
    USING (tenant_id = app.current_tenant_id());
CREATE POLICY subscriptions_update ON subscriptions FOR UPDATE TO alinova
    USING (tenant_id = app.current_tenant_id())
    WITH CHECK (tenant_id = app.current_tenant_id());

-- subscription_modules / company_modules: what is contracted and what is
-- enabled per establishment. Link tables.
CREATE POLICY subscription_modules_select ON subscription_modules FOR SELECT TO alinova
    USING (tenant_id = app.current_tenant_id());
CREATE POLICY subscription_modules_insert ON subscription_modules FOR INSERT TO alinova
    WITH CHECK (tenant_id = app.current_tenant_id());
CREATE POLICY subscription_modules_update ON subscription_modules FOR UPDATE TO alinova
    USING (tenant_id = app.current_tenant_id())
    WITH CHECK (tenant_id = app.current_tenant_id());
CREATE POLICY subscription_modules_delete ON subscription_modules FOR DELETE TO alinova
    USING (tenant_id = app.current_tenant_id());

CREATE POLICY company_modules_select ON company_modules FOR SELECT TO alinova
    USING (tenant_id = app.current_tenant_id());
CREATE POLICY company_modules_insert ON company_modules FOR INSERT TO alinova
    WITH CHECK (tenant_id = app.current_tenant_id());
CREATE POLICY company_modules_update ON company_modules FOR UPDATE TO alinova
    USING (tenant_id = app.current_tenant_id())
    WITH CHECK (tenant_id = app.current_tenant_id());
CREATE POLICY company_modules_delete ON company_modules FOR DELETE TO alinova
    USING (tenant_id = app.current_tenant_id());

-- invoices / invoice_lines / payments: written by billing with the tenant
-- context; never deleted, corrections are status changes.
CREATE POLICY invoices_select ON invoices FOR SELECT TO alinova
    USING (tenant_id = app.current_tenant_id());
CREATE POLICY invoices_insert ON invoices FOR INSERT TO alinova
    WITH CHECK (tenant_id = app.current_tenant_id());
CREATE POLICY invoices_update ON invoices FOR UPDATE TO alinova
    USING (tenant_id = app.current_tenant_id())
    WITH CHECK (tenant_id = app.current_tenant_id());

CREATE POLICY invoice_lines_select ON invoice_lines FOR SELECT TO alinova
    USING (tenant_id = app.current_tenant_id());
CREATE POLICY invoice_lines_insert ON invoice_lines FOR INSERT TO alinova
    WITH CHECK (tenant_id = app.current_tenant_id());

CREATE POLICY payments_select ON payments FOR SELECT TO alinova
    USING (tenant_id = app.current_tenant_id());
CREATE POLICY payments_insert ON payments FOR INSERT TO alinova
    WITH CHECK (tenant_id = app.current_tenant_id());
CREATE POLICY payments_update ON payments FOR UPDATE TO alinova
    USING (tenant_id = app.current_tenant_id())
    WITH CHECK (tenant_id = app.current_tenant_id());

-- files: metadata only; object access is granted by the API, never by key.
CREATE POLICY files_select ON files FOR SELECT TO alinova
    USING (tenant_id = app.current_tenant_id());
CREATE POLICY files_insert ON files FOR INSERT TO alinova
    WITH CHECK (tenant_id = app.current_tenant_id());
CREATE POLICY files_update ON files FOR UPDATE TO alinova
    USING (tenant_id = app.current_tenant_id())
    WITH CHECK (tenant_id = app.current_tenant_id());

-- tenant_domains: branding configuration of the current tenant.
CREATE POLICY tenant_domains_select ON tenant_domains FOR SELECT TO alinova
    USING (tenant_id = app.current_tenant_id());
CREATE POLICY tenant_domains_insert ON tenant_domains FOR INSERT TO alinova
    WITH CHECK (tenant_id = app.current_tenant_id());
CREATE POLICY tenant_domains_update ON tenant_domains FOR UPDATE TO alinova
    USING (tenant_id = app.current_tenant_id())
    WITH CHECK (tenant_id = app.current_tenant_id());
CREATE POLICY tenant_domains_delete ON tenant_domains FOR DELETE TO alinova
    USING (tenant_id = app.current_tenant_id());

-- auth_sessions: a session is visible to its own user and to the active tenant
-- (so "terminate all sessions of this member" works for that tenant's admin).
CREATE POLICY auth_sessions_select ON auth_sessions FOR SELECT TO alinova
    USING (user_id = app.current_user_id()
           OR (tenant_id IS NOT NULL AND tenant_id = app.current_tenant_id()));
CREATE POLICY auth_sessions_insert ON auth_sessions FOR INSERT TO alinova
    WITH CHECK (user_id = app.current_user_id()
                OR (tenant_id IS NOT NULL AND tenant_id = app.current_tenant_id()));
CREATE POLICY auth_sessions_update ON auth_sessions FOR UPDATE TO alinova
    USING (user_id = app.current_user_id()
           OR (tenant_id IS NOT NULL AND tenant_id = app.current_tenant_id()))
    WITH CHECK (user_id = app.current_user_id()
                OR (tenant_id IS NOT NULL AND tenant_id = app.current_tenant_id()));
CREATE POLICY auth_sessions_delete ON auth_sessions FOR DELETE TO alinova
    USING (user_id = app.current_user_id()
           OR (tenant_id IS NOT NULL AND tenant_id = app.current_tenant_id()));

-- 8.2 (d) APPEND-ONLY ---------------------------------------------------------

-- audits: request/response journal, insert-only for the runtime role (ADR-012
-- sets the same rule for the hash-chained trail, which this table is not).
CREATE POLICY audits_select ON audits FOR SELECT TO alinova
    USING (tenant_id = app.current_tenant_id());
CREATE POLICY audits_insert ON audits FOR INSERT TO alinova
    WITH CHECK (tenant_id = app.current_tenant_id());

-- 8.3 (c) CATALOGUE TABLES — read-only for the runtime role -------------------
-- Deliberately no INSERT/UPDATE/DELETE policy: rows only change through
-- alinova_platform. Read access is what license/module gating and RBAC need.

CREATE POLICY modules_select ON modules FOR SELECT TO alinova USING (true);
CREATE POLICY plans_select ON plans FOR SELECT TO alinova USING (true);
CREATE POLICY plan_limits_select ON plan_limits FOR SELECT TO alinova USING (true);
CREATE POLICY permissions_select ON permissions FOR SELECT TO alinova USING (true);
CREATE POLICY profiles_select ON profiles FOR SELECT TO alinova USING (true);
CREATE POLICY profile_permissions_select ON profile_permissions FOR SELECT TO alinova USING (true);

-- ============================================================================
-- 9. LEAST-PRIVILEGE GRANTS FOR THE RUNTIME ROLE
--
--    RLS filters rows; GRANTs decide whether the statement may run at all.
--    Both are required, and neither is implied by the other.
--    alinova_platform owns the objects, so it needs no grant here.
--
--    Notation below is the per-table capability matrix, written out so it can
--    be audited against the application flows.
-- ============================================================================

-- 9.1 Read: every table.
GRANT SELECT ON
    users, tenants, styles, memberships, roles, role_permissions,
    permissions, modules, plans, plan_limits, profiles, profile_permissions,
    companies, company_assignments, subscriptions, subscription_modules,
    company_modules, invoices, invoice_lines, payments, audits,
    auth_sessions, files, tenant_domains
TO alinova;

-- 9.2 Identity and tenancy.
--     users     : INSERT (create the invite_pending row), UPDATE (accept invite,
--                 set last_login_at, failed_attempts, lock, profile fields).
--     tenants   : UPDATE (branding, contact). Creation is platform-only.
--     styles    : INSERT + UPDATE (a consultancy configures its own branding).
--     memberships: INSERT (invite), UPDATE (accept, deactivate).
GRANT INSERT, UPDATE         ON users       TO alinova;
GRANT UPDATE                 ON tenants     TO alinova;
GRANT INSERT, UPDATE         ON styles      TO alinova;
GRANT INSERT, UPDATE         ON memberships TO alinova;

-- 9.3 RBAC. Custom roles are tenant-created on Enterprise; the catalogue tables
--     are immutable to the runtime role (SELECT only, granted in 9.1).
GRANT INSERT, UPDATE         ON roles            TO alinova;
GRANT INSERT, DELETE         ON role_permissions TO alinova;

-- 9.4 Establishments and assignments.
GRANT INSERT, UPDATE         ON companies             TO alinova;
GRANT INSERT, UPDATE, DELETE ON company_assignments   TO alinova;

-- 9.5 Billing. Subscriptions are created by the platform; the tenant path only
--     changes status. Payments are recorded by the webhook handler.
GRANT UPDATE                 ON subscriptions        TO alinova;
GRANT INSERT, UPDATE, DELETE ON subscription_modules TO alinova;
GRANT INSERT, UPDATE, DELETE ON company_modules      TO alinova;
GRANT INSERT, UPDATE         ON invoices             TO alinova;
GRANT INSERT                 ON invoice_lines        TO alinova;
GRANT INSERT, UPDATE         ON payments             TO alinova;

-- 9.6 Journal and sessions. audits is append-only: no UPDATE, no DELETE.
GRANT INSERT                 ON audits        TO alinova;
GRANT INSERT, UPDATE, DELETE ON auth_sessions TO alinova;

-- 9.7 Files and domains.
GRANT INSERT, UPDATE         ON files          TO alinova;
GRANT INSERT, UPDATE, DELETE ON tenant_domains TO alinova;

-- 9.8 Sequences: the runtime role must advance identities, nothing more.
GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO alinova;

-- 9.9 Objects created later by the platform role are readable by the runtime
--     role by default; write verbs stay a deliberate, per-table decision.
ALTER DEFAULT PRIVILEGES FOR ROLE alinova_platform IN SCHEMA public
    GRANT SELECT ON TABLES TO alinova;
ALTER DEFAULT PRIVILEGES FOR ROLE alinova_platform IN SCHEMA public
    GRANT USAGE, SELECT ON SEQUENCES TO alinova;

COMMIT;

-- ============================================================================
-- 10. VERIFICATION (read-only; run after COMMIT)
-- ============================================================================

-- 10.1 Every table must have RLS enabled AND forced. Expect zero rows.
-- SELECT c.relname
-- FROM pg_class c JOIN pg_namespace s ON s.oid = c.relnamespace
-- WHERE s.nspname = 'public' AND c.relkind = 'r'
--   AND (NOT c.relrowsecurity OR NOT c.relforcerowsecurity);

-- 10.2 Every FK must be validated. Expect zero rows.
-- SELECT conrelid::regclass AS tbl, conname
-- FROM pg_constraint
-- WHERE connamespace = 'public'::regnamespace
--   AND contype = 'f' AND NOT convalidated;

-- 10.3 Tables without any policy would deny everything. Expect zero rows.
-- SELECT c.relname
-- FROM pg_class c JOIN pg_namespace s ON s.oid = c.relnamespace
-- WHERE s.nspname = 'public' AND c.relkind = 'r'
--   AND NOT EXISTS (SELECT 1 FROM pg_policies p
--                   WHERE p.schemaname = 'public' AND p.tablename = c.relname);

-- 10.4 Ownership: every table owned by alinova_platform, none by alinova.
-- SELECT pg_get_userbyid(c.relowner) AS owner, count(*)
-- FROM pg_class c JOIN pg_namespace s ON s.oid = c.relnamespace
-- WHERE s.nspname = 'public' AND c.relkind = 'r' GROUP BY 1;

-- 10.5 Runtime-role capability matrix, as the database sees it.
-- SELECT table_name, string_agg(privilege_type, ',' ORDER BY privilege_type) AS privs
-- FROM information_schema.table_privileges
-- WHERE table_schema = 'public' AND grantee = 'alinova'
-- GROUP BY table_name ORDER BY table_name;

-- 10.6 Policies per table (verbs), to confirm catalogue tables are SELECT-only
--      for alinova and platform tables carry the *_platform_all policy.
-- SELECT tablename,
--        string_agg(rolname || ':' || cmd, ' ' ORDER BY rolname, cmd) AS grants
-- FROM pg_policies p
-- JOIN pg_roles r ON r.oid = ANY (p.roles)
-- WHERE p.schemaname = 'public'
-- GROUP BY tablename ORDER BY tablename;

-- 10.7 Smoke test of the isolation contract (run as alinova, inside a
--      transaction that is rolled back):
--   BEGIN;
--   SET LOCAL app.tenant_id = '<tenant A>';
--   SELECT count(*) FROM companies;   -- only tenant A rows
--   SET LOCAL app.tenant_id = '<tenant B>';
--   SELECT count(*) FROM companies;   -- only tenant B rows
--   SET LOCAL app.tenant_id = '';
--   SELECT count(*) FROM companies;   -- 0: fail closed
--   ROLLBACK;
