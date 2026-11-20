---
phase: 01-identity-tenancy
plan: 03
subsystem: tenancy
tags: [rls, set-local, middleware, session-rotation, postgres, nextjs, playwright]

requires:
  - the session store and RLS context from plan 01-01
  - the authenticated shell and API client from plan 01-02
provides:
  - App\Support\TenantContext (one place a request learns which tenant it is in)
  - App\Http\Middleware\ResolveTenant (the only place a request acquires a context)
  - App\Models\{Membership,Tenant,Role,Style}
  - GET /api/v1/memberships and POST /api/v1/tenancy/switch
  - tenants.slug (persisted, unique) and two membership-scoped SELECT policies
  - /pt-BR/c/{tenantSlug}/painel, shareable, and the switcher component
affects: [01-04, 01-05, 01-06, 01-07, phase-02-isolation-gate]

actuals:
  tokens: 96000
  tasks: 3
  commits: 2

tech-stack:
  added: []
  patterns: [one GUC owner, policy-instead-of-bypass, rotate-on-switch, tenant slug as selector not grant]

key-files:
  created:
    - backend/app/Support/TenantContext.php
    - backend/app/Support/MembershipList.php
    - backend/app/Support/SessionCookie.php
    - backend/app/Http/Middleware/ResolveTenant.php
    - backend/app/Http/Controllers/MembershipController.php
    - backend/app/Http/Controllers/SwitchTenantController.php
    - backend/app/Models/Membership.php
    - backend/app/Models/Tenant.php
    - backend/app/Models/Role.php
    - backend/app/Models/Style.php
    - backend/app/Console/Commands/TenancyDemoData.php
    - backend/database/migrations/2026_11_15_000600_add_slug_to_tenants.php
    - backend/database/migrations/2026_11_15_000700_allow_membership_scoped_tenant_reads.php
    - backend/tests/Support/TenantFixture.php
    - backend/tests/Feature/Tenancy/TenantContextTest.php
    - backend/tests/Feature/Tenancy/SwitchTenantTest.php
    - frontend/src/components/shell/app-shell.tsx
    - frontend/src/components/shell/tenant-switcher.tsx
    - frontend/src/components/dashboard/account-card.tsx
    - frontend/src/app/[locale]/(app)/layout.tsx
    - frontend/src/app/[locale]/(app)/painel/page.tsx
    - frontend/src/app/[locale]/(app)/c/[tenantSlug]/painel/page.tsx
    - frontend/e2e/tenant-switcher.spec.ts
  modified:
    - backend/app/Http/Controllers/AuthController.php
    - backend/routes/api.php
    - frontend/src/lib/session.ts
    - frontend/src/lib/api.ts
    - frontend/messages/pt-BR.json

key-decisions:
  - "TenantContext delegates to RlsContext instead of writing set_config itself. RlsContext already owned the transaction-local GUC; a second writer would be two definitions of the same invariant."
  - "ResolveTenant is applied to the authenticated routes explicitly, not to the whole api group: login has no session yet and must stay outside."
  - "The switcher's data forced two new policies rather than a SECURITY DEFINER bypass: a user may read the tenant row (and its branding row) of a consultancy they hold a membership in. A policy is the enforcement layer; a function would have been a hole in it."
  - "tenants.slug is persisted and unique, not derived per request: D-22 makes the URL shareable, and a name with spaces, accents and no uniqueness cannot be a stable identifier."
  - "Only an ACTIVE membership counts. An invitation is a pending offer; it must not appear in the switcher or authorise a switch (plan 01-06 owns the transition)."
  - "Switching to the active tenant is a no-op: rotating on every click would log the user out of the screen they are already on."
  - "A slug naming a membership other than the session's active tenant redirects to /painel rather than rendering it: the session wins over the URL, so the URL can never widen access."
  - "Controllers stay flat (App\\Http\\Controllers), following the owner's correction in 01-01, not the plan's Api/V1/Tenancy paths."

patterns-established:
  - "One middleware acquires the tenant context; no controller reads the cookie to decide a tenant and none writes a GUC."
  - "Coarse-grained visibility problems are solved with a scoped policy, not with a privileged function."
  - "A URL segment is a selector among what the session already holds, never an authorisation input."
  - "Demo/test data provisioning is a command that refuses to run in production (tenancy:demo-data)."

requirements-completed: []

coverage:
  - id: D1
    description: "The tenant GUC is transaction-local and nothing survives on the connection"
    requirement: RNF-002
    verification:
      - kind: integration
        ref: "TenantContextTest#scopes the tenant guc to the transaction and leaves nothing behind"
        status: pass
    human_judgment: false
  - id: D2
    description: "A cross-tenant read returns zero rows because of RLS, not application filtering"
    requirement: RNF-002
    verification:
      - kind: integration
        ref: "TenantContextTest#cannot read another tenant rows even when asked for them directly"
        status: pass
    human_judgment: false
  - id: D3
    description: "A tenant row is invisible to a user who holds no membership in it"
    requirement: RNF-002
    verification:
      - kind: integration
        ref: "TenantContextTest#hides a tenant row the user holds no membership in"
        status: pass
    human_judgment: false
  - id: D4
    description: "Switching rotates the session; the previous token stops resolving"
    requirement: RF-005
    verification:
      - kind: integration
        ref: "SwitchTenantTest#rotates the session on switch so the previous token no longer resolves"
        status: pass
      - kind: e2e
        ref: "tenant-switcher.spec.ts#a user with two consultancies can switch and the URL follows"
        status: pass
    human_judgment: false
  - id: D5
    description: "A foreign tenant is refused before any rotation; a same-tenant switch is idempotent"
    requirement: RF-005
    verification:
      - kind: integration
        ref: "SwitchTenantTest#refuses a tenant the user holds no membership in and leaves the session alone; #is idempotent when switching to the tenant already active"
        status: pass
    human_judgment: false
  - id: D6
    description: "The switcher is absent for one membership and present for two"
    requirement: RF-005
    verification:
      - kind: e2e
        ref: "tenant-switcher.spec.ts#a user with one consultancy sees no switcher at all; #a user with two consultancies can switch and the URL follows"
        status: pass
    human_judgment: false
  - id: D7
    description: "The tenant URL is shareable, and an unknown slug is a 404 rather than a peek"
    requirement: RF-005
    verification:
      - kind: e2e
        ref: "tenant-switcher.spec.ts#a tenant URL is shareable and resolves directly; #an unknown tenant slug is a 404, never a peek"
        status: pass
    human_judgment: false
  - id: D8
    description: "Whether the switcher reads as the approved design and whether switching feels immediate"
    requirement: RF-005
    verification: []
    human_judgment: true
    rationale: "Tests prove behaviour; whether the popover feels right, and whether the page transition after a switch is fast enough to feel like a switch rather than a reload, is the owner's judgement."

metrics:
  duration: 1 session
  completed: 2026-11-15
  status: complete
---

# Phase 1 Plan 03: Tenant Context Summary

A request knows which consultancy it belongs to, the database enforces it, and
a person who serves two consultancies can switch between them — with the
previous session dying at the switch and the tenant visible in a URL that can
be shared without granting anything.

## Accomplishments

- **One owner of the tenant context.** `ResolveTenant` resolves the cookie
  through `app.session_lookup()` and opens the transaction; `TenantContext`
  delegates the GUC to the existing `RlsContext`. No controller writes a GUC.
- **Transaction-local, proven.** A test asserts `current_setting('app.tenant_id')`
  is empty after the request — the property Phase 2's pooled-connection scenario
  will attack.
- **RLS does the work.** A query explicitly asking for another tenant's
  memberships returns zero rows, and a tenant row is invisible to a non-member.
- **Switching is real.** Membership is checked before rotation (403 leaves the
  session intact), the same-tenant case is a no-op, and revoke + issue happen in
  one transaction, so a replayed pre-switch token is dead.
- **The switcher appears only when it means something.** `null` for one or zero
  memberships; searchable popover for two or more, active row marked with the
  brass bar and check.
- **The URL is shareable and cannot grant.** `/pt-BR/c/{slug}/painel` selects
  among the session's own memberships; an unknown slug is a 404; a mismatched
  slug redirects to the default entry.

## Deviations from the plan (all deliberate)

1. **`TenantContext` delegates rather than duplicating `SET LOCAL`.** The plan
   asked for a new class owning `SET LOCAL app.tenant_id`; `RlsContext` already
   owned it, and two owners would be two definitions of the same invariant.
2. **Routes carry `ResolveTenant` explicitly** instead of the api group carrying
   it: login has no session yet.
3. **Two new RLS policies** (membership-scoped reads on `tenants` and `styles`)
   instead of a `SECURITY DEFINER` view for the switcher's names.
4. **`tenants.slug` is persisted**, with a backfill and a unique index.
5. **`/me` returns `memberships` and `active_tenant_id`** — the server-rendered
   shell needs both, and the plan's separate memberships endpoint exists too.
6. **The authenticated routes live in an `(app)` route group.** The first
   attempt put the shell at `painel/layout.tsx` and the tenant URL rendered with
   no sidebar at all; the group fixes it for both trees.
7. **Only `status = 'active'` memberships count** (the plan did not say).
8. **`tenancy:demo-data` command added** so the tenancy e2e is reproducible and
   refuses to run in production.

## Issues Encountered

- **The `(app)` group bug above** — caught by the e2e, not by the build: the
  page compiled, served 200, and simply had no shell.
- **`roles_system_code_key`** broke the test fixture on the second membership;
  the fixture now reuses the system role.
- **Playwright's browser binary** disappeared between runs (revision mismatch
  after a dependency install); `npx playwright install chromium` fixed it.
- **Port 3000 is occupied** on this machine by another application, so the e2e
  runs on 3100 with `FRONTEND_URL` / `SANCTUM_STATEFUL_DOMAINS` pointing there.
  Configured default remains 3000.
- **`SESSION_DRIVER` is still `array` in `backend/.env`** (owner action carried
  from 01-02). The verification used `SESSION_DRIVER=file` in the process
  environment; without it every browser login is a 419.

## Verification

- `php artisan test` → 35 passed, 171 assertions (8 new)
- `npx vitest run` → 8 passed
- `npm run build` → green; routes `/[locale]`, `/[locale]/entrar`,
  `/[locale]/painel`, `/[locale]/c/[tenantSlug]/painel`
- `npx playwright test` → 6 passed against the live API
- Migrations applied as `alinova_platform`: `2026_11_15_000600`, `…000700`

## Known limits handed to the next plans

- `roles_select` still exposes only system roles plus the active tenant's, so a
  custom role on a *non-active* membership renders as `null` in the switcher.
  Custom roles are Enterprise and arrive in Phase 3.
- The switcher does not yet announce a successful switch (no toast); the URL and
  the sidebar label are the feedback.
- No keyboard shortcut for the switcher beyond the command palette's own.
- The tenant label falls back to `tenant_name` when a tenant has no branding
  label; branding editing is Phase 4.
- `tenancy:demo-data` writes known e-mail addresses; it is development-only and
  refuses to run in production.
