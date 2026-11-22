---
phase: 01-identity-tenancy
plan: 04
subsystem: auth
tags: [totp, mfa, backup-codes, rls, middleware, nextjs, qrcode]

requires:
  - the session store, tenant context and ResolveTenant from plans 01-01 and 01-03
provides:
  - App\Support\Totp (one RFC 6238 implementation, ±1 step)
  - App\Support\BackupCodes (ten single-use codes, hashed)
  - App\Http\Middleware\RequireMfa (409 mfa_required, session-scoped)
  - POST /api/v1/mfa/{enrol,confirm,challenge,backup-codes/regenerate}
  - /pt-BR/mfa with enrolment and challenge states
  - per-session replay protection and lockout on auth_sessions
affects: [01-05, 01-06, 01-07]

actuals:
  tokens: 74000
  tasks: 3
  commits: 2

tech-stack:
  added: [qrcode.react 4]
  patterns: [one TOTP implementation, session-scoped gate, spend-before-respond, hash of the normalised code]

key-files:
  created:
    - backend/app/Support/Totp.php
    - backend/app/Support/BackupCodes.php
    - backend/app/Http/Controllers/MfaController.php
    - backend/app/Http/Controllers/MfaChallengeController.php
    - backend/app/Http/Middleware/RequireMfa.php
    - backend/app/Models/BackupCode.php
    - backend/database/migrations/2026_11_20_001000_create_mfa_backup_codes_table.php
    - backend/tests/Feature/Auth/MfaEnrolmentTest.php
    - backend/tests/Feature/Auth/MfaChallengeTest.php
    - frontend/src/app/[locale]/mfa/page.tsx
    - frontend/src/components/auth/mfa-enrol-form.tsx
    - frontend/src/components/auth/mfa-challenge-form.tsx
  modified:
    - backend/app/Http/Controllers/AuthController.php
    - backend/app/Models/User.php
    - backend/app/Models/AuthSession.php
    - backend/app/Console/Commands/TenancyDemoData.php
    - backend/routes/api.php
    - backend/tests/Support/TenantFixture.php
    - frontend/src/app/[locale]/(app)/layout.tsx
    - frontend/src/components/auth/login-form.tsx
    - frontend/src/lib/session.ts
    - frontend/src/lib/api.ts
    - frontend/messages/pt-BR.json

key-decisions:
  - "One TOTP implementation for enrolment and challenge. Two copies would drift, and a wider window on one side is exactly the 'the code doesn't work' bug."
  - "`mfa_enabled` flips in exactly one place — after a code proves possession. A stored secret is not enrolment."
  - "RequireMfa reads the SESSION row, not the user: satisfied on another device gains nothing here, which is what plan 01-05's step-up depends on."
  - "Replay is closed on the session (`mfa_last_step`) rather than per user: two devices are two ceremonies and one must not invalidate the other."
  - "Backup codes are hashed in normalised form (case and dash removed) and spent before the response is built."
  - "Five wrong codes lock the session for 15 minutes — six digits are only a million guesses."
  - "Administrator is derived from the membership's role code, not a column on users: the role is the authority, and a boolean would be one more thing to keep in step."
  - "`/me` keeps its shape for an MFA-pending session but strips memberships: client types hold, no tenant data leaks."
  - "The demo command creates consultants now. Once admins must enrol, a demo admin is locked out of the switcher e2e; and updateOrCreate lets a re-run correct an old membership."
  - "A QR must stay dark-on-light to be scannable — the one place the palette steps aside, isolated in its own padded container."

patterns-established:
  - "A privileged route group declares its second-factor requirement once (RequireMfa), not per controller."
  - "Single-use semantics are enforced by recording the fact (step, used_at) before the response, never by a check-then-write."
  - "Test fixtures default to the least privileged role that can exercise the behaviour."

requirements-completed: []

coverage:
  - id: D1
    description: "A stored secret does not enable MFA; only a code that verifies does"
    requirement: RNF-002
    verification:
      - kind: integration
        ref: "MfaEnrolmentTest#starts enrolment without enabling mfa; #refuses to enable mfa when the code does not verify"
        status: pass
    human_judgment: false
  - id: D2
    description: "Ten backup codes are issued once and stored only as hashes"
    requirement: RNF-002
    verification:
      - kind: integration
        ref: "MfaEnrolmentTest#enables mfa on a valid code and hands out ten codes exactly once"
        status: pass
    human_judgment: false
  - id: D3
    description: "A privileged route answers 409 for an administrator whose session has not challenged, and 200 after"
    requirement: RNF-002
    verification:
      - kind: integration
        ref: "MfaChallengeTest#blocks a privileged route for an administrator until the challenge passes"
        status: pass
    human_judgment: false
  - id: D4
    description: "A consultant is never forced into a second factor"
    requirement: RNF-002
    verification:
      - kind: integration
        ref: "MfaChallengeTest#never blocks a consultant, who may leave the second factor off"
        status: pass
    human_judgment: false
  - id: D5
    description: "A TOTP code cannot be replayed on the same session; a backup code cannot be spent twice"
    requirement: RF-004
    verification:
      - kind: integration
        ref: "MfaChallengeTest#refuses to replay the same totp code on the same session; #accepts a backup code exactly once"
        status: pass
    human_judgment: false
  - id: D6
    description: "Five wrong codes lock the session"
    requirement: RNF-002
    verification:
      - kind: integration
        ref: "MfaChallengeTest#locks the session after five wrong codes"
        status: pass
    human_judgment: false
  - id: D7
    description: "The screens render the approved copy and the session is diverted before the shell"
    requirement: RNF-002
    verification:
      - kind: build
        ref: "next build green with /[locale]/mfa; catalogue assertions on the four approved strings; tsc and eslint clean"
        status: pass
    human_judgment: false
  - id: D8
    description: "Whether enrolment is usable with a real phone and whether the codes screen is trustworthy at a glance"
    requirement: RNF-002
    verification: []
    human_judgment: true
    rationale: "Scanning a QR with an actual authenticator, and the confidence a person feels when told 'this is your only copy', cannot be asserted by a test."

metrics:
  duration: 1 session
  completed: 2026-11-20
  status: complete
---

# Phase 1 Plan 04: Second Factor Summary

An administrator cannot reach a privileged surface until a code from their
authenticator — or a single-use backup code — proves the device. A consultant is
never asked. The codes are shown once, hashed at rest, and never mailed.

## Accomplishments

- **`Totp`**, RFC 6238 HMAC-SHA1, 6 digits, 30-second step, ±1 step window, one
  implementation used by both enrolment and challenge.
- **`BackupCodes`** — ten codes, hashed in normalised form, returned exactly
  once; no endpoint can read them back.
- **`RequireMfa`** — 409 `mfa_required` for a privileged route when the SESSION
  has not challenged and the user administers a consultancy.
- **`MfaChallengeController`** — TOTP or backup code; the successful step is
  recorded on the session so the same digits are refused again; a backup code is
  spent before the response; five failures lock for 15 minutes.
- **`MfaController`** — enrol (secret only), confirm (the single place
  `mfa_enabled` becomes true, then the codes), regenerate (requires a valid
  code).
- **`/pt-BR/mfa`** — server-decided enrolment or challenge; the shell diverts a
  pending session; login routes to it.
- **Nothing secret in e-mail** — verified by grep over `app/Mail`.

## Deviations from the plan (all deliberate)

1. Flat controllers (the owner's standing rule), not `Api/V1/Auth/*`.
2. `RequireMfa` wraps the privileged routes instead of the whole group, so
   enrolment and the challenge stay reachable from an unsatisfied session.
3. `/mfa` is one URL with a server-decided state, not two routes.
4. `qrcode.react` added for the QR the plan asked to render client-side.
5. A 429 has its own copy; the plan only specified the invalid-code string.
6. Administrator is derived from the role code (`admin`/`tenant_admin`/`owner`),
   which the plan left open. Platform administrators are absent on purpose:
   `/admin` is 01-05's own authentication environment.

## Issues Encountered

- **`mfa_locked_until` arrived as a string** — the new `auth_sessions` columns
  had no casts, so the lock check crashed with "isFuture() on string". Casts
  added; caught by the lockout test, not by the build.
- **The 01-03 tenancy tests started failing with 409** once the gate existed:
  their fixtures defaulted to the `admin` role, which now correctly demands a
  second factor. The fixture default is now `consultant`, with MFA tests asking
  for an administrator explicitly.
- **The tenancy e2e broke for the same reason** and `firstOrCreate` could not
  repair the existing demo memberships. The command now uses `updateOrCreate`
  and creates consultants.

## Verification

- `php artisan test` → 46 passed, 251 assertions (9 new)
- `npx vitest run` → 8 passed
- `npx tsc --noEmit`, `npx eslint src --max-warnings=0` → clean
- `npm run build` → green, `/[locale]/mfa` in the route list
- `npx playwright test` → 6 passed
- `route:list` shows the four MFA routes registered

## Known limits handed to the next plans

- Platform administrators (`platform_admins`) are not covered by `RequireMfa`;
  plan 01-05 gives `/admin` its own guard and a fresh step-up (D-31, D-32).
- Lost-device recovery beyond a backup code is the audited exceptional-access
  path, which is 01-05's (D-16).
- Enrolment has no e2e: scanning a QR with a real authenticator is not
  automatable here, so D8 is flagged for human judgement.
- No rate limiting at the HTTP layer beyond the per-session lock; a global
  throttle belongs with the recovery/lockout work in 01-07.
