# Alinova

## What This Is

Alinova is a multi-tenant, white-label SaaS platform for food-safety consultancies. Each consultancy manages its own portfolio of client establishments, technical visits, checklists, documents, reports and non-conformities, while each establishment gets a restricted portal — and no consultancy or establishment can ever see data belonging to another. The contracting customer is always the consultancy; establishments are served through it, never as independent tenants.

## Core Value

**Tenant and establishment isolation must be provably airtight.** If everything else fails, a user of consultancy A must never reach a single row, file, job or cache key belonging to consultancy B. Every operational module sits behind that gate.

## Business Context

- **Customer**: Food-safety, quality and process consultancies (and their technical leads); establishments are end users reached through the consultancy.
- **Revenue model**: Base subscription per consultancy + per-module / per-establishment billing, fully configuration-driven — never hardcoded in business logic.
- **Success metric**: ≥ 70% of new consultancies complete onboarding (≥ 1 establishment + ≥ 1 user) within 14 days; monthly consultancy retention ≥ 95%.
- **Strategy notes**: Source of truth is `alinova_especifications.pdf` (consolidated 16 Oct 2026): PRD, ARCHITECTURE, SECURITY, OPERATIONS, TESTING, 52 RF, 38 RNF, 14 ADRs, Fase-1 logical model + backlog + UX map.

## Requirements

### Validated

(None yet — ship to validate)

### Active

Delivery phases mirror the specification's own phases (Fase 0 already resolved — see Key Decisions). Requirement IDs (`RF-###`, `RNF-###`) are stable and traceable to the specification; plans and audits reference them.

- [ ] **P1 — Platform Foundation**: multi-tenant identity and tenancy, isolation and authorization gate, plans/subscriptions/module gating, basic white-label, private file infrastructure, append-only audit trail, transactional outbox, observability, CI/CD and environments. (RF-001…RF-009, RF-012, RF-036, RF-043; RNF-001…RNF-008, RNF-019, RNF-022…RNF-024, RNF-033…RNF-035)
- [ ] **P2 — Consulting Operations**: client portfolio, visit scheduling, versioned checklist templates, visit execution, report generation, corrective actions, document requirements/upload/approval, expiry control, notifications, establishment portal, resilient field draft. (RF-014…RF-022, RF-035, RF-037, RF-045)
- [ ] **P3 — Commercial Billing, Privacy & Upload Security**: payment gateway with idempotent webhooks, invoices, delinquency suspension, malware scanning with quarantine, LGPD anonymization/deletion, tenant export and portability, API auth for integrations. (RF-010, RF-011, RF-041, RF-042, RF-046, RF-047, RF-048)
- [ ] **P4 — Nutrition & Formulation**: ingredient library, nutritional sources, versioned formulations, reproducible nutrition calculation, technical sheets and labeling, rounding/front-of-package rules, regulatory library with curation, validity alerts and provenance/licensing. (RF-023…RF-026, RF-044, RF-049…RF-052)
- [ ] **P5 — Inventory & Production**: products and warehouses, lots and expiry, stock movements, purchase orders and receipts, production orders, real consumption, yield and losses, lot-to-lot traceability. (RF-027…RF-031)
- [ ] **P6 — Commercial & Financial Management**: sales, payables, receivables, payments and receipts, cash and bank, managerial categories, cash-flow reports. (RF-032…RF-034)
- [ ] **P7 — Evolution & Automation**: AI-assisted document extraction, checklist suggestions, semantic search over the regulatory library — always as suggestions, with human review and no bypass of authorization. (RF-038…RF-040)
- [ ] **Cross-cutting (all phases)**: LGPD/retention controls, structured logs and metrics with `tenant_id`/`correlation_id`, mandatory state handling in UI, pt-BR i18n scaffolding, OpenAPI documentation, versioned migrations and tested rollback. (RNF-009…RNF-038)

### Out of Scope

- **Fiscal integration (NF-e / NFS-e)** — v1 is managerial only; issuing fiscal documents brings legal obligations ahead of value (ADR-010). Revisit after commercial validation.
- **Full offline-first PWA** — needs service worker + bidirectional sync; the resilient local visit draft (RF-045) covers field needs.
- **Database or schema per tenant** — multiplies migration/backup/monitoring cost; keep for enterprise contracts only (ARCHITECTURE §2.11).
- **Microservices** — premature operational cost for a small team; modular monolith allows later extraction (ADR-001).
- **AI taking critical actions** (stock, financial settlement, document approval) — AI only suggests or drafts; every critical action passes the authorization rules.
- **Unrestricted, silent global-admin access to tenant content** — conflicts with least privilege; exceptional access must be justified, scoped and audited (PRD §3.1, RF-007).
- **Multi-language UI** — product ships pt-BR only; i18n structure only (RNF-031).

## Context

- **Repository state (at init)**: greenfield. Only the specification PDF, a hand-crafted `AGENTS.md`, and a first-pass database schema exist; no application code, no `package.json`, no `.planning/`.
- **Specification as ground truth**: the PDF consolidates PRD, architecture, security, operations, testing strategy, requirements, ADRs and the Fase-1 logical data model/backlog/UX map. It is the single authority; GSD artifacts trace back to it.
- **Fase 0 already resolved**: the user has taken the primary decisions — ADR-001…ADR-014 are treated as locked (modular monolith, three plans + configuration-driven pricing, RBAC + resource policies, storage limits per plan, RPO/RTO per plan, retention/anonymization policy, first-year sizing 50 consultancies / 2.000 establishments / 5.000 users, mandatory RLS with session pooling, concurrency/idempotency strategy, no fiscal scope, ClamAV + quarantine, hash-chained audit, LGPD controller/processor roles, tenant-per-domain resolution). Details are re-opened only when their implementation phase arrives.
- **Domain modules**: Tenancy, Identity, Billing, WhiteLabel, Consulting, Visits, Documents, Regulations, Nutrition, Inventory, Production, Purchasing, Sales, Finance, Notifications, Audit, Reporting. `Production → Inventory, Nutrition`; `Sales → Inventory, Finance`; `Purchasing → Inventory, Finance`; `Reporting → all operational`; `Audit` receives events from every module.
- **Identity model**: `users` hold no tenant; tenancy lives in `memberships`. Technical responsible (RT) is a legal designation on the membership, not an RBAC role — approvals record who the RT was at that moment.
- **Tenant authority**: the client-supplied `tenant_id` is input data, never proof of authorization. Authority is the tenant resolved from the session, complemented by derivation from the parent resource and revalidation inside jobs (ARCHITECTURE §2.4–§2.6).
- **Known spec typos (resolved, not dropped)**: the document map says "RF-001 a RF-048" but 52 RF exist — RF-049…RF-052 are real requirements. The ADR index stops at ADR-011 — ADR-012…ADR-014 are real. `US-F1-08` cites RF-021 for RT designation — the RT requirement stays as the architectural attribute (ARCHITECTURE §2.3), while RF-021 ("Upload and analysis of documents", P2) keeps its own scope.
- **Specification artefacts referenced by the PDF** (`ARCHITECTURE.md`, `SECURITY.md`, `OPERATIONS.md`, `TESTING.md`, `requirements/RF.md`, `decisions/ADR-0xx.md`, `planning/*`) are sections of the same consolidated document, not separate files yet.

### Data model — first revision (`alinova` database)

The schema in the `alinova` PostgreSQL database is the first modelling pass, created before this init. It is an input to P1, not a frozen contract; the specification's logical model remains the reference. 20 tables, all empty, no comments, no seed data:

`users`, `tenants`, `styles`, `memberships`, `assigments`, `companies`, `roles`, `permissions`, `role_permissions`, `profiles`, `profile_permissions`, `modules`, `plans`, `plan_limits`, `subscriptions`, `subscription_modules`, `company_modules`, `invoices`, `payments`, `audits`.

**Deliberate design intents (stated by the owner, not recoverable from the schema):**

- **`profiles` is a permission template catalogue, deliberately separate from `roles`.** A profile is never assigned to a user; it exists so that a role can be created by selecting an existing profile and copying its RBAC permissions into itself. This is the mechanism behind ADR-003's "custom roles only on Enterprise": the tenant copies a curated profile instead of starting from a blank permission grid.
- **`period`-style columns are `bigint` Unix timestamps** (`subscriptions.period`, `invoices.due_period`, `invoices.grace_period`). A month is stored as the integer instant that represents its period, so billing windows can be compared and ordered with plain integer arithmetic — no date casting, no month-length or leap-day edge cases.
- **Module availability is modelled in two tables on purpose**: `subscription_modules` is what the subscription contracts; `company_modules` (with its own `status`) is what is actually enabled for one establishment. That split is what makes "activating a module for one establishment is independent of activating it for the others" enforceable.
- **`assigments` carries the per-establishment RT flag**, separate from `memberships.technical_responsible`, mirroring "RT is a designation, and may differ per establishment".
- **`permissions.module_id`** binds every permission to a module, so the module-gate step of the authorization tree can be resolved from the same row that grants the permission.

**Conventions already applied**: surrogate `bigint` identifiers on every table, `status` as `varchar` with the domain values held in application code, `jsonb` for payloads (`payments.payload`, `audits.request`/`response`), FKs declared on every relationship.

**Conventions from the specification not yet applied** (work owned by P1, not silently dropped):

- No `created_at` / `updated_at` anywhere; the specification requires `timestamptz` timestamps on every table.
- No `UNIQUE (tenant_id, id)` composite keys, therefore no composite FKs — the specification's structural defence against cross-tenant relationships is absent.
- No uniqueness beyond primary keys: `users.email`, `tenants.name`, `profiles`/`roles` names, `assigments (membership_id, company_id)`, `company_modules (company_id, module_id)` and `payments` idempotency key are all unconstrained today.
- No secondary indexes (the specification already lists the ones it expects).
- RLS is not enabled on any table and there are no policies; the specification makes it mandatory (ADR-008).
- `audits` is request/response journaling (`page`, `request`, `response`, `error`), not the hash-chained append-only trail of RF-036/ADR-012: no `prev_hash`/`record_hash`, no `correlation_id`, no insert-only enforcement. Both are needed, and they are different things.
- Every FK is declared `NOT VALID`, and no `id` column is an identity/generated column (no sequence exists) — inserts currently depend on the application supplying the key.
- Tables the specification requires that do not exist yet: `auth_sessions`, `platform_admins`, `tenant_domains`, `files`, `outbox_events`, `invoice_lines`.
- Columns the specification requires that are missing: `tenants.status`/`document`/`contact`, `users.status`/`mfa_*`/`failed_attempts`/`locked_until`/`last_login_at`, `memberships.status`/`registration_number`, `tenant_id` on `roles` (custom roles must be tenant-scoped), `storage_bytes` on `plan_limits`, `state`/quantity/unit price on `subscription_modules`.
- Type divergences worth a decision rather than a guess: money is `bigint` minor units (specification says `numeric(14,2)` + `currency`), `plans.code` is `bigint` (it should be a text code such as `essencial`), `profiles.tenant_id` is `varchar` (every other tenant reference is `bigint`), and `desc` is used as a column name on `roles`/`profiles` although it is a reserved word. `assigments` is misspelled relative to `company_assignments`.
- `audits.tenant_id`, `audits.company_id` and `audits.user_id` are `NOT NULL`, which makes platform-global and anonymous audit events impossible — directly at odds with "global admin actions are audited" (RF-007, ADR-012).

## Constraints

- **Tech stack**: Laravel 11+ / PHP 8.3+, Next.js 14+ / Node 20+ / TypeScript, PostgreSQL 16+ (running instance is 18.6), Redis 7+, S3-compatible private storage, Laravel Sanctum, REST with OpenAPI 3.1, Pest/PHPUnit, Vitest + Playwright, OpenTelemetry + Sentry, Docker + CI/CD. Stack is fixed; versions are validated before implementation.
- **Security**: RLS mandatory on every multi-tenant table with an application DB user lacking `BYPASSRLS`; session pooling (PgBouncer `session`) with `SET LOCAL app.tenant_id` per transaction and `DISCARD ALL` on connection return; RLS complements, never replaces, Laravel authorization. TLS 1.2+ in transit, encryption at rest, vault-managed secrets, MFA mandatory for platform and consultancy admins.
- **Security gate**: the 12 tenant-isolation scenarios in TESTING §3.2 (HTTP, jobs, cache, pooled connections, files) must pass before any operational module starts. This is milestone M1.
- **Test coverage floors**: critical business rules 90%, authorization/isolation 95%, calculations 90%, public APIs 80%, frontend critical components 70%, E2E 100% of mapped flows.
- **Delivery model**: 2-week sprints, weekly refinement, mandatory Definition of Ready; Definition of Done per PRD §7. Indicative Fase 1 = 201 points / ~9 sprints with 2 backend + 1 frontend + 1 DevOps + 1 QA.
- **Data integrity**: no physical deletion of business data (status-based deactivation); real deletion only through the LGPD flow. Audit and outbox rows are insert-only for the application.
- **Backward compatibility**: destructive changes require explicit planning; migrations versioned and rehearsed against representative volume; rollback must cover database compatibility, not just code.
- **Language**: product UI is pt-BR (dates, numbers, currency in BR formats); engineering artifacts and instruction files are English.

## Key Decisions

| Decision | Rationale | Outcome |
|----------|-----------|---------|
| Modular monolith on Laravel with shared PostgreSQL and `tenant_id` scoping (ADR-001) | Small team, single deploy, local transactions; module boundaries allow future extraction | — Pending |
| Three plans (Essencial / Profissional / Enterprise) with base + per-establishment + per-module pricing held in configuration (ADR-002) | Commercial flexibility, versionable pricing rules, no logic changes to reprice | — Pending |
| RBAC + per-resource policies with granular `module.action` permissions; custom roles only on Enterprise (ADR-003) | Supports per-establishment scope without ABAC complexity | — Pending |
| Storage limits per plan (5 / 25 / 100 GB, overage billed) in private S3 with temporary links (ADR-004) | Predictable cost, measurable per tenant | — Pending |
| RPO ≤ 1 h / RTO ≤ 4 h standard; Enterprise RPO ≤ 15 min / RTO ≤ 1 h (ADR-005) | Aligns infra cost with contracted SLA | — Pending |
| Retention: fiscal/audit 5–10 y, operational 2–5 y, backups 30–90 d; anonymization ≠ deletion, both audited (ADR-006) | Satisfies LGPD without destroying audit value | — Pending |
| First-year sizing: 50 consultancies / 2.000 establishments / 5.000 users, stateless + horizontal scale (ADR-007) | Adequate infra without over-provisioning | — Pending |
| Mandatory RLS + session pooling with per-transaction context (ADR-008) | Defence in depth against scope bugs; trade-off accepted in connection density and GUC hygiene | — Pending |
| `SELECT … FOR UPDATE` / conditional updates + idempotency keys for repeatable operations (ADR-009) | Consistency under concurrency for stock and finance | — Pending |
| Fiscal integration out of v1 (ADR-010) | Legal obligations ahead of value | — Pending |
| ClamAV asynchronous scan + S3 quarantine, fail-closed (ADR-011) | File uploads are the largest attack surface in a multi-tenant app | — Pending |
| Append-only audit table, hash-chained per tenant, periodically anchored, PII minimized (ADR-012) | Tamper evidence without turning audit into a PII copy | — Pending |
| ALINOVA is processor for establishment data and controller for its own data; consultancy is controller; DPAs for all subprocessors (ADR-013) | Matches the real commercial relationship and LGPD roles | — Pending |
| Custom domain resolves only branding and login routing, never authorization; multi-membership users get a tenant switcher (ADR-014) | White-label without weakening the session-based authority model | — Pending |
| Fase 0 treated as resolved at initialization | The user holds the primary decisions; specifics are re-opened as each implementation phase starts | — Pending |
| All 52 RF + 38 RNF in v1 scope, distributed across delivery phases | Product scope is Fases 1–6; phases sequence delivery, they do not exclude scope | — Pending |
| `profiles` kept as a permission-template catalogue distinct from `roles` | Lets a tenant create an Enterprise custom role by copying a curated permission set instead of hand-picking grants | — Pending |
| Billing periods stored as `bigint` Unix timestamps | Integer comparison of monthly windows without date casting or month-length edge cases | — Pending |
| Modules modelled at two levels (`subscription_modules`, `company_modules`) | Required for per-establishment module independence | — Pending |
| First-pass schema adopted as the P1 starting point, reconciled against the specification's logical model | Preserves the owner's modelled intents while closing the gaps E1 lists | — Pending |

## Evolution

This document evolves at phase transitions and milestone boundaries.

**After each phase transition** (via `/gsd-transition`):
1. Requirements invalidated? → Move to Out of Scope with reason
2. Requirements validated? → Move to Validated with phase reference
3. New requirements emerged? → Add to Active
4. Decisions to log? → Add to Key Decisions
5. "What This Is" still accurate? → Update if drifted

**After each milestone** (via `/gsd:complete-milestone`):
1. Full review of all sections
2. Core Value check — still the right priority?
3. Business Context check — customer, revenue model, success metric still accurate?
4. Audit Out of Scope — reasons still valid?
5. Update Context with current state (users, feedback, metrics)

---
*Last updated: 2026-11-08 after initialization*
