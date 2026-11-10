# Walking Skeleton — Alinova

**Phase:** 1
**Generated:** 2026-11-11

## Capability Proven End-to-End

> A person signs in with an e-mail and password, receives a real session, and sees their own name, e-mail and last sign-in on a dashboard served by the running stack — all chrome and dates in pt-BR.

That single sentence forces every layer to exist: a Next.js route, a Laravel endpoint, a Sanctum cookie session row in PostgreSQL, an RLS-scoped read as the `alinova` runtime role, and a pt-BR catalogue resolving strings on the server.

## Architectural Decisions

| Decision | Choice | Rationale |
|---|---|---|
| Backend framework | Laravel 11 / PHP 8.3, modular monolith under `backend/` | ADR-001; one deploy, local transactions, extractable modules later |
| Frontend framework | Next.js 14 App Router / Node 20, standalone under `frontend/` with its own lockfile and build | Next's runtime is Node, not the browser; keeping it out of `resources/` keeps the boundary honest (D-01, D-02) |
| Data layer | PostgreSQL 18 (live) with FORCE RLS on every tenant-bearing table; runtime role `alinova`, DDL role `alinova_platform` | ADR-008; two roles make "the app cannot change its own policies" structural |
| Auth | Sanctum stateful cookie sessions backed by the `auth_sessions` table; only the token hash is stored | D-07, D-09, D-10 |
| Platform administration | Separate table `platform_admins`, SELECT-only for the runtime role, writes as `alinova_platform` via an artisan command | D-26, D-27 — a boolean on `users` would be self-grantable |
| i18n | `next-intl` with `frontend/messages/pt-BR.json`, one namespace per screen; no `en` catalogue | RNF-031, D-42 |
| Local formats | Intl-based helpers for `dd/mm/aaaa`, decimal comma and `R$ 1.234,56` | RNF-032, D-43 |
| Styling | Tailwind v4 CSS-first tokens in `frontend/src/styles/tokens.css`, shadcn/ui (Radix) components | single token source for both themes (D-03, D-04) |
| Deployment target (dev) | `docker compose` at the repository root: postgres, redis, mailpit, plus backend and frontend dev services | RNF-033; Mailpit stands in for Mailgun locally (D-40) |

## Stack Touched in Phase 1

- [x] Project scaffold — `backend/` (Composer, Pest) and `frontend/` (npm, Next App Router, TypeScript strict, Vitest)
- [x] Routing — `/entrar` (login) and `/painel` (dashboard) in Next; `/api/v1/auth/login`, `/api/v1/me` in Laravel
- [x] Database — one real write (the `auth_sessions` row created at sign-in) and one real read (the signed-in user's row, under RLS as `alinova`)
- [x] UI — an interactive form that posts credentials and renders the returned user, with empty/loading/error states from the UI-SPEC
- [x] Deployment — `docker compose up` runs postgres, redis, mailpit, the API and the web app; documented in `README.md`

## Out of Scope (Deferred to Later Slices)

- Establishment CRUD, consultant assignments, the authorization engine and the 12 isolation scenarios (Phase 2, milestone M1)
- Plans, subscriptions, module gating (Phase 3)
- Hash-chained audit trail, files, outbox, per-tenant branded e-mail, custom domains (Phase 4)
- Passkeys/WebAuthn, breached-password (HIBP) checks, an `en` locale catalogue, physical deletion of business data
- Public API tokens — Bearer auth arrives with the Phase 7 integration API

## Subsequent Slice Plan

Each later plan adds one vertical slice on top of this skeleton without altering its architectural decisions:

- 01-02: the same sign-in, but with the frontend fully in place (tokens, both themes, UI states)
- 01-03: tenant context — a membership, the switcher, and the URL segment carrying the active consultancy
- 01-04: the second factor — TOTP enrolment, backup codes, step-up for administrators
- 01-05: `/admin` as a separate authentication environment, and the consultancy lifecycle it drives
- 01-06: invitations, roles and the RT designation
- 01-07: recovery, lockout and per-device session management
- Phase 2: the isolation gate — every one of the 12 scenarios made executable
