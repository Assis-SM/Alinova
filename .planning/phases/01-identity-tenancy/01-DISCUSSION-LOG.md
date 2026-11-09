# Phase 1: Identity & Tenancy - Discussion Log

> **Audit trail only.** Do not use as input to planning, research, or execution agents.
> Decisions are captured in CONTEXT.md — this log preserves the alternatives considered.

**Date:** 2026-11-08
**Phase:** 1-Identity & Tenancy
**Areas discussed:** Authentication & session model, MFA strategy & rollout, Invitation & membership lifecycle, Tenant context & switching, Phase 1 auditing, Bootstrap & repo shape, Password policy & account lockout, First platform admin, E-mail delivery

---

## Authentication & session model

| Option | Description | Selected |
|--------|-------------|----------|
| Stateful cookie SPA session | Sanctum session cookies, same-site, CSRF-protected; Bearer reserved for later integration API | ✓ |
| Bearer token + refresh | Token in storage, refresh rotation | |

**User's choice:** Approved as recommended.
**Notes:** 8 h absolute / 30 min idle accepted. Silent re-auth accepted *only* while an unsaved draft exists, matching the UI contract's expired-session copy.

---

## MFA strategy & rollout

| Option | Description | Selected |
|--------|-------------|----------|
| TOTP only + backup codes | Authenticator app as the only second factor; 10 single-use backup codes | ✓ |
| TOTP + e-mail OTP fallback | E-mail OTP as an alternative channel | |

**User's choice:** Approved as recommended.
**Notes:** Rejected e-mail OTP reasoning accepted (the mailbox is the password-reset channel, so it cannot be a second factor). Enrolment forced at first admin login; reset only through the justified, audited path.

---

## Invitation & membership lifecycle

| Option | Description | Selected |
|--------|-------------|----------|
| Inviter sets e-mail + role (+ RT), 7-day single-use token, pending invite holds a seat | Invitee supplies name/password on acceptance | ✓ |
| Other splits (invitee picks role / token duration variants) | — | |

**User's choice:** Approved as recommended.
**Notes:** Existing user acceptance adds a membership and keeps the current password. Seat limit enforced when the invite is created.

---

## Tenant context & switching

| Option | Description | Selected |
|--------|-------------|----------|
| Session + URL segment, console at `/plataforma` | Active tenant in session, echoed in URL, session ID rotated on switch | ✓ (with change) |
| Session-only | No tenant segment in URLs | |
| Subdomain per tenant | Tenant identified by host | |

**User's choice:** Approved **with one change** — the platform console route is **`/admin`**, not `/plataforma`.
**Notes:** Last-used tenant restored at login; platform console has its own guard and its own MFA-enrolled identity.

---

## Phase 1 auditing

| Option | Description | Selected |
|--------|-------------|----------|
| `audits` request journal + `correlation_id` | Use the existing table; chained trail stays Phase 4 | ✓ (with change) |
| Build the chained trail early | Pull RF-036 forward into Phase 1 | |
| Minimal dedicated table | Stopgap table superseded in Phase 4 | |

**User's choice:** Approved **with a change** — use the existing audit tables for this phase as a request journal, with special options depending on the route, jsonb sections and other conditionals.
**Notes:** The journal is deliberately extensible per route rather than a flat log.

---

## Bootstrap & repo shape

| Option | Description | Selected |
|--------|-------------|----------|
| A — `backend/` + `frontend/` | Two top-level apps, clean runtime split, own builds and containers | ✓ |
| B — Laravel at root, `frontend/` beside `resources/` | Flatter, same runtime split | |
| C — Next inside `resources/app/` | Emulate the Vue-in-resources layout | |
| D — Static export into `public/` | Single Laravel deploy, no Node in production | |

**User's choice:** A, with the note *"If Next.js is not as compatible with Laravel as Vue.js, let's neatly separate them."*
**Notes:** Established that Next cannot live in `resources/` the way Vue does because its runtime is Node, and that a static export would break server-rendered theme and cookie-session gating. Tooling answers: npm; TS strict + `noUncheckedIndexedAccess`; Tailwind v4 CSS-first; `create-next-app` App Router + `src/`; single `tokens.css`.

---

## Password policy & account lockout

| Option | Description | Selected |
|--------|-------------|----------|
| Owner-specified numbers | 10-char minimum; 6 consecutive failures inside 10 minutes; 30-minute backoff | ✓ |
| (no alternative proposed) | — | |

**User's choice:** Minimum 10 characters; lockout after 6 consecutive tries within 10 minutes; backoff after 30 minutes.
**Notes:** No composition rules layered on top of length.

---

## First platform admin

| Option | Description | Selected |
|--------|-------------|----------|
| Artisan console command | Creates admin #1 manually; no self-registration, no seeded password | ✓ |
| Migration-seeded admin | Row created by migration | |
| Self-registration behind a one-time token | Public path with a bootstrap token | |

**User's choice:** Console command, created manually.
**Notes:** Initially left to Claude's discretion, then reopened by the owner after discussion: platform authority is stored in a `platform_admins` table — the third level of the `memberships` (user↔tenant) / `company_assignments` (user↔tenant↔company) family — not a boolean on `users`. The rejected alternative was proven self-grantable: `alinova` holds `UPDATE` on `users` and `users_update` lets a user update their own row, so a boolean column there could be flipped without any privilege.

---

## E-mail delivery

| Option | Description | Selected |
|--------|-------------|----------|
| Mailgun (EU) + Mailpit locally + `MAIL_*` in vault | Verified domain with SPF/DKIM/DMARC | ✓ |
| Postmark / SES / Resend | Alternatives raised for comparison | |

**User's choice:** Mailgun, contingent on the question *"can mailgun provide for all those tasks for prod?"* — answered yes (invitations, recovery links, security notices, webhooks), with the EU region chosen at account creation and a verified sending domain required.
**Notes:** Never e-mail TOTP secrets or backup codes. Product-domain sender in Phase 1; per-tenant branded sender is Phase 4.

---

## Claude's Discretion

- Storage location of platform-admin identity → **resolved by the owner** after discussion: `platform_admins` table, third level of the `memberships` / `company_assignments` family (CONTEXT.md D-26…D-32).
- Sequence/index naming and the exact JSONB key layout of the audit detail sections.
- Session rotation mechanics (regenerate vs new row + revoke old).

## Deferred Ideas

- Per-tenant branded e-mail sender — Phase 4.
- Custom-domain branding/login routing — Phase 4.
- HIBP breached-password check — Phase 7.
- Passkeys / WebAuthn — not in v1.
- Establishment CRUD and consultant assignments — Phase 2.
- Isolation scenarios and the authorization engine (M1) — Phase 2.
- Hash-chained audit trail — Phase 4.
- Multi-language UI — out of scope; structure only.
