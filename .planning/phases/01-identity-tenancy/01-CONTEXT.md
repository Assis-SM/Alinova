# Phase 1: Identity & Tenancy - Context

**Gathered:** 2026-11-08
**Status:** Ready for planning

<domain>
## Phase Boundary

A consultancy can be registered by the platform, its team invited, and every user authenticated with the right second factor — with the session, tenant-context and membership mechanics that make "who is this, for which consultancy, right now" answerable on every request.

Delivers: RF-001 (platform admin registers/edits/suspends/reactivates consultancies, audited), RF-004 (login, logout, password recovery, session expiry and invalidation), RF-005 (invite users, manage memberships and roles), RNF-002 (MFA mandatory for platform and consultancy admins), RNF-031/RNF-032 (pt-BR surface, externalized strings, BR formats).

It also delivers the **platform console at `/admin`, which is its own authentication environment** — separate session record, separate cookie, separate MFA step-up (D-31/D-32). Entering it must feel like entering a different product, not a privileged tab of the tenant app.

Does **not** deliver: establishment CRUD and consultant↔establishment assignment (Phase 2, RF-002/RF-006), the authorization decision engine and the 12 isolation scenarios (Phase 2, RF-003/RF-007, milestone M1), plans/subscriptions/module gating (Phase 3), the hash-chained audit trail, files, outbox and platform ops (Phase 4).

</domain>

<decisions>
## Implementation Decisions

### Repository & runtime layout
- **D-01:** Two top-level apps in one repository — `backend/` (Laravel 11, PHP 8.3) and `frontend/` (Next.js 14 App Router, Node 20+), each with its own `package.json`/`composer.json`, lockfile and build. Laravel serves `/api`; `/admin` is a Next route group on the same origin behind the reverse proxy. **Reversibility:** one-way — relocating either app later rewrites every import path, the Docker/CI pipeline and the deploy topology.
- **D-02:** Next.js is **not** placed inside `resources/` and is **not** a static export. Its runtime is Node, not the browser: a static export would kill server components, route handlers and per-request cookie reads, which the approved UI contract needs for server-rendered theme and cookie-session gating. **Reversibility:** one-way — undoing it costs the SSR features the UI contract already relies on.
- **D-03:** Frontend tooling: **npm**, TypeScript `strict: true` with `noUncheckedIndexedAccess`, **Tailwind v4** CSS-first tokens, scaffolding by `create-next-app` with the App Router and a `src/` directory.
- **D-04:** Design tokens are defined **once** in `frontend/src/styles/tokens.css` and consumed by both themes — no per-theme duplication of the palette.
- **D-05:** Backend tests are Pest/PHPUnit; authorization and isolation assertions run against the real PostgreSQL with RLS active, never a mocked tenant scope.
- **D-06:** Reserve the migration slot: `.planning/migrations/0001_schema_hardening.sql` must be relocated into `backend/database/migrations/` and replayable from zero **as `alinova_platform`**, and Phase 1 provisions the two credentials (runtime `alinova`, DDL/catalogue `alinova_platform`).

### Authentication & sessions
- **D-07:** Sanctum **stateful cookie SPA** sessions for the web app (same-origin, CSRF-protected). Bearer tokens are out of scope until the Phase 7 integration API. **Reversibility:** costly — every client call site and the CSRF/proxy setup assume cookies.
- **D-08:** Session lifetime **8 h absolute / 30 min idle**; silent re-auth permitted only while the tab holds an unsaved draft, matching the approved copy *"Sua sessão expirou. Entramos novamente com você e o que estava digitado continua aqui."*
- **D-09:** Sessions are stored in the existing **`auth_sessions`** table (columns already present: `token_hash`, `user_id`, `tenant_id`, `ip`, `user_agent`, `expires_at`, `revoked_at`, `mfa_satisfied`). Deactivation and permission-critical changes delete/revoke the rows **immediately** — no waiting for expiry, no Redis-only store to flush or lose. **Reversibility:** costly — moving to a cache store changes the invalidation guarantee.
- **D-10:** Only a **hash** of the session token is persisted (unique constraint already exists); the plaintext lives in the client cookie alone.
- **D-11:** Password recovery links are **single-use**, hashed at rest, TTL **60 minutes**, invalidated by any successful password change.
- **D-12:** Sign-out terminates the current session; "sessions from any device" is listable and terminable per device (RF-004), with the terminate action audited.

### MFA
- **D-13:** **TOTP authenticator app only** — no e-mail OTP (an e-mail mailbox is the same channel that resets the password, so it cannot be a second factor).
- **D-14:** **10 single-use backup codes**, displayed once in-app and downloadable; never e-mailed. A TOTP secret is never e-mailed either.
- **D-15:** Enrolment is **forced on first admin login** (platform and consultancy admin), before any tenant data renders. MFA is mandatory for administrators (RNF-002) and optional for consultants. **Reversibility:** costly — once administrators hold enrolments, changing the factor forces every one of them to re-enrol.
- **D-16:** Lost-device recovery is by backup code; after that, a platform-admin reset only through the **justified and audited** exceptional-access path — never an unlogged reset.

### Invitations & memberships
- **D-17:** The inviter sets **e-mail + role (+ RT flag)**; the invitee sets **name and password** on acceptance. Role and RT are decided by the inviter, not self-selected.
- **D-18:** Invitation tokens are **single-use, 7-day, revocable**; resending invalidates the previous token. Stored hashed (`users.invite_token_hash` + `invite_expires_at` already exist with a CHECK making a token-less invite impossible).
- **D-19:** A **pending invitation counts against the seat limit**; seat accounting is enforced when the invite is created, not on acceptance.
- **D-20:** When the invitee already has an account, acceptance **adds a membership** and keeps their existing password — no duplicate user row, no forced password reset.
- **D-21:** Acceptance moves `users.status` from `invite_pending` to active, sets `invite_accepted_at`, and creates the `memberships` row with the assigned `role_id` and `technical_responsible` flag in one transaction.

### Tenant context & routing
- **D-22:** The active tenant lives in the **session** and is echoed in a **URL segment** so links are shareable; the session ID is **rotated on switch**.
- **D-23:** Login restores the **last-used tenant**; a user with exactly one membership never sees a switcher (the UI contract hides it, not disables it).
- **D-24:** The platform console lives at **`/admin`**, with its own guard and its own MFA-enrolled admin identity — not `/plataforma` as first drafted. **Reversibility:** one-way — it is a published URL surface that bookmarks share.
- **D-25:** Custom-domain resolution is **not** part of Phase 1 (ADR-014, Phase 4); `/admin` is never reachable through a tenant domain.

### Platform administration
- **D-26:** Platform authority lives in its own table, **`platform_admins`** — the third level of the same table family: `memberships` is **user ↔ tenant**, `company_assignments` is **user ↔ tenant ↔ company**, `platform_admins` is **user ↔ platform**. One row per platform admin: `user_id` (PK, FK → `users`), `granted_by`, `granted_at`, `revoked_at`. Revocation is `revoked_at`, never a physical delete. **Reversibility:** costly — the table is the sole authority source for `/admin`.
- **D-27:** `alinova` gets **SELECT only** on `platform_admins`; every INSERT/UPDATE runs as `alinova_platform` behind the artisan command. This is precisely why the flag is **not** a boolean column on `users`: `alinova` holds `UPDATE` on `users` and the `users_update` policy is `(id = app.current_user_id()) OR EXISTS (membership for current tenant)`, so a boolean there would be **self-grantable** by any signed-in user — and RLS is row-level, so no policy can forbid a single column. **Reversibility:** costly — moving the authority back onto `users` would reopen that escalation path.
- **D-28:** The **first** platform admin is created by an **artisan console command** — no self-registration path, no seeded password in the repository, no migration-seeded account.
- **D-29:** Later platform admins are granted by an existing platform admin; grant and revocation are recorded on the row (`granted_by`, `revoked_at`) **and** journaled.
- **D-30:** A person may be a platform admin **and** hold memberships. The two levels are independent, and neither is inferred from the other: "is a platform admin" is never derived from "has no membership".
- **D-31:** `/admin` is a **separate authentication environment**, not a route group inside the tenant app: it carries its own session record (`auth_sessions.scope = 'platform'`), its own path-scoped cookie, and it neither reads nor trusts the tenant cookie. Entering `/admin` drops the cookies that came before and nothing non-admin is carried in; leaving revokes the platform session and drops that cookie. A borrowed, stale or replayed tenant cookie is therefore worthless there. **Reversibility:** costly — the cookie scoping and the `scope` column are what make the separation real rather than cosmetic.
- **D-32:** Entering `/admin` requires a **fresh MFA step-up challenge**; the tenant session's prior `mfa_satisfied` is never accepted as evidence.
- **D-33:** Platform admins reaching tenant data do so only through the justified, scoped, audited exceptional-access path (RF-007) — never as a side effect of holding a platform row.

### Auditing (Phase 1 scope)
- **D-34:** Phase 1 writes to the **existing `audits` tables** as a request journal (`tenant_id`, `company_id`, `user_id`, `page`, `action`, `request`/`response` JSONB, `error`), extended per route with conditional JSONB detail sections rather than a new stopgap table. **Reversibility:** costly — rows accumulate, and Phase 4 must migrate or co-exist with them.
- **D-35:** The hash-chained, tamper-evident trail (RF-036 / ADR-012) remains **Phase 4** work; Phase 1 must not pretend the journal is that trail.
- **D-36:** Tenant suspension/reactivation, invitation sent/accepted/revoked, membership deactivation, role and RT changes, MFA enrolment/reset, session termination and every platform-admin action are **all** journaled with a `correlation_id` — silence is a defect, not an omission.

### Password & account policy
- **D-37:** Minimum password length **10 characters**; no composition rules imposed on top (length beats character classes).
- **D-38:** Lockout after **6 consecutive failures within a 10-minute window**; the lockout backoff is **30 minutes** and resets on the next successful sign-in. `users.failed_attempts` / `locked_until` already exist for this.
- **D-39:** A breached-password (HIBP k-anonymity) check is **deferred to Phase 7**; the 10-character floor plus lockout covers the Phase 1 threat model and avoids an outbound call on the registration path.

### E-mail delivery
- **D-40:** **Mailgun** (EU region, verified sending domain with SPF/DKIM/DMARC) for staging and production; **Mailpit** locally; `MAIL_*` secrets live in the vault. **Reversibility:** costly — DNS records, a vault entry and template bindings all move with a provider change.
- **D-41:** Phase 1 sends from the **product domain**. Per-tenant branded sender identity is Phase 4 white-label work and must not be improvised here.
- **D-42:** E-mail carries invitation and recovery **links and notices only** — never a password, a TOTP secret or backup codes.

### Localization & formats
- **D-42:** Every string externalized to `frontend/messages/pt-BR.json` namespaces via `next-intl`; no literal in a component, including `aria-label`, toast and validation text. No `en` catalogue until a second language is genuinely required (RNF-031).
- **D-43:** Dates `dd/mm/aaaa`, decimal comma, `R$ 1.234,56` via BR locale formatting for both UI and API-presented values (RNF-032).

### Claude's Discretion
- **Sequence/identity details, index names, and the exact JSONB key layout of the audit detail sections** — planner's call, constrained by D-34/D-36.
- **Session rotation implementation** (regenerate vs new row + revoke old) — either satisfies D-22/D-09.
- **Cookie naming and exact `Path`/`SameSite` values** that realise D-31 — the separation is required, the exact attribute spelling is not.

</decisions>

<canonical_refs>
## Canonical References

**Downstream agents MUST read these before planning or implementing.**

### Project frame (read first)
- `.planning/PROJECT.md` — core value, constraints (stack, security, coverage floors), out-of-scope list
- `.planning/ROADMAP.md` § "Phase 1: Identity & Tenancy" — goal, requirement ids and the four success criteria this phase is verified against
- `.planning/REQUIREMENTS.md` — RF-001, RF-004, RF-005, RNF-002, RNF-031, RNF-032 verbatim, plus the Traceability table mapping each to this phase
- `.planning/STATE.md` — current position, accumulated schema-hardening decisions, pending todos

### Design contract (prescriptive)
- `.planning/phases/01-identity-tenancy/01-UI-SPEC.md` — tokens, dark/light palettes with computed contrast pairs, spacing and density matrix, component inventory, pt-BR copywriting (every string this phase renders), UI state coverage and the `element ids` the plans must carry

### Database and security ground truth
- `.planning/migrations/0001_schema_hardening.sql` — the only record of how the live `alinova` database was built: roles, ownership, FORCE RLS on 24 tables, composite tenant-safe FKs, `app.*` helpers. Must be relocated and replayable as `alinova_platform`
- `alinova_especifications.pdf` — the owner's specification; ADR-001…ADR-014 are locked, TESTING §3.2 defines the isolation gate that Phase 2 verifies and Phase 1 must not undermine

### House rules
- `AGENTS.md` — hand-crafted by the owner; GSD sections append, never remove. Carries the commit-attribution rule (`(AI Assisted)` via env vars, never by mutating git config)

</canonical_refs>

<code_context>
## Existing Code Insights

### Reusable Assets
- **No application code exists yet** — no `composer.json`, no `package.json`, no Laravel skeleton, no Next app. This phase creates both. Everything below is what the phase inherits from the database and the planning artifacts.
- **Live database (verified 2026-11-08):** 24 tables, RLS forced everywhere, all FKs validated, `created_at`/`updated_at` and identity keys on every table.
- **`auth_sessions`** — already shaped for D-09: `user_id`, `tenant_id`, `token_hash` (UNIQUE), `ip inet`, `user_agent`, `expires_at`, `revoked_at`, `mfa_satisfied`. Nothing to add for the session store.
- **`users`** — already carries the whole Phase 1 identity lifecycle: `status`, `invite_token_hash`, `invite_expires_at`, `invite_accepted_at`, `mfa_enabled`, `mfa_secret`, `failed_attempts`, `locked_until`, `last_login_at`.
- **`memberships`** — `user_id`, `tenant_id`, `role_id`, `technical_responsible`, `type`, `status`, `registration_number`: the RT designation is a column, not a role (matches the locked identity model).
- **`tenants`** — `name`, `document`, `status`, `contact jsonb`, `style_id` (→ `styles` for the white-label columns).
- **`roles`** (`tenant_id`, `code`, `is_system`) + `permissions` (`group`, `module_id`) + `role_permissions`, and `profiles`/`profile_permissions` as the permission **template** catalogue (never assigned to users).
- **`audits`** — `tenant_id`, `company_id`, `user_id`, `page`, `action`, `request jsonb`, `response jsonb`, `error`: the journal D-34 extends, not replaces.
- **No `platform_admins` table exists yet** — D-26 creates it as the third level of the `memberships` / `company_assignments` family, and it is the only one of the three the runtime role cannot write.
- **`app.*` schema functions**: `app.current_tenant_id()`, `app.current_user_id()`, `app.login_lookup()` (narrow SECURITY DEFINER for the bootstrap gap).

### Established Patterns
- **Runtime role `alinova` is non-owner and `NOBYPASSRLS`**; `alinova_platform` owns everything and reaches across tenants only through an explicit `<table>_platform_all` policy. Any query the phase writes runs as `alinova` with `SET LOCAL app.tenant_id` per transaction.
- **No data flows are wrapped in database functions or views** — plain SQL under RLS + GRANTs; a function only when an operation genuinely repeats.
- **Composite `(tenant_id, parent_id)` FKs** make cross-tenant relationships impossible at the constraint level; new child tables must follow that shape.
- **Physical types follow the database, not the spec:** bigint identity keys, varchar enumerated states, bigint minor units for money, `timestamptz` instants, `inet` IPs, `jsonb` payloads.
- **Nothing production-ready is written outside its final path** — pre-production artifacts live in `.tmp/` and get deleted there.

### Integration Points
- Laravel API ↔ Next frontend over the reverse proxy (same origin, cookie sessions, CSRF token bootstrap).
- Session context → RLS: `auth_sessions.tenant_id` supplies the value passed as `SET LOCAL app.tenant_id`; the two must never disagree.
- `audits` insert path is shared with every later phase, so its JSONB detail shape set in Phase 1 outlives this phase.
- Mailgun webhooks (delivery/bounce/complaint) attach to the same auditing/journal path — a bounced invitation is a support fact, not silence.

</code_context>

<specifics>
## Specific Ideas

- Owner's words on layout: *"If Next.js is not as compatible with Laravel as Vue.js, let's neatly separate them."* The separation is deliberate, not incidental.
- Route the platform console at `/admin` — explicitly chosen over `/plataforma`.
- The audit journal may grow **"special options depending on the route"** with **jsonb sections and other conditionals** — the journal is expected to be shaped per route, not a flat log.
- MFA copy is already written in the UI contract; the enrolment screen must render *"Ative a verificação em duas etapas"* and the backup-code warning *"Guarde os códigos de backup"* verbatim.
- The suspended-tenant banner is the dedicated `alert-suspended-tenant` element (never a toast) and must block mutating controls while leaving readable data visible.

</specifics>

<deferred>
## Deferred Ideas

- **Per-tenant branded e-mail sender** (logo, From name, reply-to per consultancy) — Phase 4 white-label.
- **Custom domain branding and login routing** (ADR-014) — Phase 4; `/admin` must never resolve through a tenant domain.
- **Breached-password check via HIBP** — Phase 7 with the rest of the upload/privacy hardening.
- **Passkeys / WebAuthn as a second factor** — not in v1; TOTP + backup codes is the locked factor set.
- **Establishment CRUD, consultant↔establishment assignment (RF-002/RF-006)** — Phase 2, deliberately excluded here.
- **The 12 isolation scenarios and the authorization decision engine (RF-003/RF-007, milestone M1)** — Phase 2.
- **Hash-chained tamper-evident audit trail (RF-036/ADR-012)** — Phase 4; Phase 1's journal is explicitly not a substitute (D-30).
- **Multi-language UI** — out of scope; only the i18n structure and the pt-BR catalogue exist.

</deferred>

---

*Phase: 1-Identity & Tenancy*
*Context gathered: 2026-11-08*
