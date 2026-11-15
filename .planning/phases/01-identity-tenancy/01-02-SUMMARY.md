---
phase: 01-identity-tenancy
plan: 02
subsystem: web
tags: [nextjs, react, tailwind, next-intl, vitest, playwright, csrf, ssr]

requires:
  - POST /api/v1/auth/login and GET /api/v1/me over an opaque httpOnly cookie (plan 01-01)
  - the UI contract in 01-UI-SPEC.md, extended with a radius scale and the rendered copy keys
provides:
  - frontend/ Next.js 16.4.6 app on React 19 and Tailwind 4, separate build and lockfile
  - design tokens for both themes, enforced by a contract test
  - pt-BR catalogue, one locale, prefix always, no en catalogue
  - /pt-BR/entrar and /pt-BR/painel, server-rendered, theme resolved from the cookie
  - apiFetch with CSRF priming, typed errors, and correlation ids
  - server-side session resolution that never exposes the session cookie to the client
  - Playwright proof of the seam against the live API
affects: [01-03, 01-04, 01-05, 01-06, 01-07, phase-02-isolation-gate]

actuals:
  tokens: 118000
  tasks: 3
  commits: 3

tech-stack:
  added: [next 16.4.6, react 19.3, tailwindcss 4.3.5, next-intl 4.15.1, vitest 5.1.0, @playwright/test, react-hook-form 7.92, zod 4.6, shadcn base-nova]
  patterns: [single token file with both themes, server-resolved theme (no FOUC), catalogue-only copy, double-submit CSRF, server-side session forwarding]

key-files:
  created:
    - frontend/src/styles/tokens.css
    - frontend/src/styles/tokens.test.ts
    - frontend/src/app/globals.css
    - frontend/src/app/[locale]/layout.tsx
    - frontend/src/app/[locale]/page.tsx
    - frontend/src/app/[locale]/entrar/page.tsx
    - frontend/src/app/[locale]/painel/page.tsx
    - frontend/src/components/auth/login-form.tsx
    - frontend/src/components/shell/theme-toggle.tsx
    - frontend/src/lib/api.ts
    - frontend/src/lib/format.ts
    - frontend/src/lib/format.test.ts
    - frontend/src/lib/session.ts
    - frontend/src/lib/theme.ts
    - frontend/src/i18n/routing.ts
    - frontend/src/i18n/navigation.ts
    - frontend/src/i18n/request.ts
    - frontend/src/proxy.ts
    - frontend/messages/pt-BR.json
    - frontend/vitest.config.mts
    - frontend/playwright.config.ts
    - frontend/e2e/login.spec.ts
    - backend/config/cors.php
  modified:
    - backend/bootstrap/app.php
    - frontend/next.config.ts
    - frontend/tsconfig.json
    - frontend/package.json
    - .planning/phases/01-identity-tenancy/01-UI-SPEC.md

key-decisions:
  - "Next.js 16.4.6, not the plan's 14: newest stable, the same ruling the owner applied to Laravel 13. Node 26 on the host."
  - "Cache Components and partial prefetching are OFF. The UI contract requires the theme to be read from a cookie in the root layout during the server render; that request-time read cannot live in a prerendered static shell. Revisit with `instant = false` per route when Phase 4 performance work starts."
  - "Middleware is proxy.ts with a `proxy` export: Next 16 renamed Middleware to Proxy. next-intl's factory is wrapped rather than using the deprecated middleware.ts convention."
  - "next-intl must be wired through createNextIntlPlugin. Without it the catalogue fails only at request time, so a green build proves nothing."
  - "The session cookie is excluded from Laravel's cookie encryption. The browser's stateful request decrypts it, but Next's server-side fetch sends no Origin, is not stateful, and would read ciphertext — SSR would 401 on a valid session. The cookie is already an opaque token hashed at rest (D-10)."
  - "CORS is configured explicitly: a named origin, credentials enabled, and sanctum/csrf-cookie in the paths. Laravel's wildcard default cannot carry credentials, and omitting the CSRF path turns every login into a 419."
  - "shadcn's `form` block is gone from the v4 registry; the form uses `field` plus react-hook-form and zod directly."
  - "The design's establishments empty state is NOT implemented: the owner asked to keep this session at task scope. The artboard keeps it for the slice that has the data."
  - "The 'Esqueci minha senha' link is omitted because its route is plan 01-07's; the catalogue key is ready."
  - "The sign-in redirect is locale-aware rather than the plan's literal /pt-BR/entrar."

patterns-established:
  - "One token file, both themes, enforced by a test that fails on a single-theme token, a sub-14px size or a third weight."
  - "Theme read on the server from a cookie; the toggle writes the cookie and refreshes instead of mutating the DOM."
  - "Catalogue only: no pt-BR sentence, aria-label or validation message in a component."
  - "One API module; callers map the backend's `code` to catalogue keys rather than rendering server prose."
  - "Server components forward only the named session cookie to the API, never every cookie on the origin."
  - "Browser-level proof: Playwright runs the real form against the real API, using credentials from a gitignored file."

requirements-completed: [RF-004, RNF-031, RNF-032]

coverage:
  - id: D1
    description: "Design tokens declare the measured palette, both themes, and only two weights with no size below 14px"
    requirement: RNF-031
    verification:
      - kind: unit
        ref: "frontend/src/styles/tokens.test.ts (5 tests)"
        status: pass
    human_judgment: false
  - id: D2
    description: "pt-BR catalogue is the only catalogue, holds the approved copy, and has no empty value"
    requirement: RNF-031
    verification:
      - kind: integration
        ref: "GET /pt-BR/entrar renders 'Entrar na sua conta' and the subtitle from messages/pt-BR.json"
        status: pass
    human_judgment: false
  - id: D3
    description: "Dates and money render in BR formats from minor units, independent of the host zone"
    requirement: RNF-032
    verification:
      - kind: unit
        ref: "frontend/src/lib/format.test.ts#renders dates as dd/mm/aaaa, #renders money from minor units with a decimal comma"
        status: pass
    human_judgment: false
  - id: D4
    description: "A wrong password shows the exact approved copy and leaves the user on the sign-in page"
    requirement: RF-004
    verification:
      - kind: e2e
        ref: "frontend/e2e/login.spec.ts#a wrong password shows the generic copy and stays on the login page"
        status: pass
    human_judgment: false
  - id: D5
    description: "Valid credentials create a session and land on the dashboard with the signed-in account rendered"
    requirement: RF-004
    verification:
      - kind: e2e
        ref: "frontend/e2e/login.spec.ts#valid credentials land on the dashboard with the account rendered"
        status: pass
    human_judgment: false
  - id: D6
    description: "The session resolves server-side over the real API, so the authenticated page is server-rendered"
    requirement: RF-004
    verification:
      - kind: integration
        ref: "GET /pt-BR/painel with the session cookie returns 200 rendering name, e-mail and last access; without it, 307 to /pt-BR/entrar"
        status: pass
    human_judgment: false
  - id: D7
    description: "The theme arrives on the first paint with no flash, and the light theme is complete"
    requirement: RNF-031
    verification:
      - kind: integration
        ref: "GET /pt-BR/entrar returns data-theme=\"dark\" by default and data-theme=\"light\" with the theme cookie, in the HTML"
        status: pass
    human_judgment: false
  - id: D8
    description: "Whether the two screens match the approved design in feel and hierarchy"
    requirement: RNF-031
    verification: []
    human_judgment: true
    rationale: "The artboards are the reference; a test can assert tokens and copy but not whether the result reads like the drawing to the owner."

metrics:
  duration: 1 session
  completed: 2026-11-15
  status: complete
---

# Phase 1 Plan 02: Frontend Walking Skeleton Summary

A person signs in through the browser with an e-mail and password, receives a
real cookie session from the Laravel API, and lands on a server-rendered pt-BR
dashboard that shows their name, e-mail and last access in Brazilian format —
in the dark theme, or in light if they chose it, with the right theme in the
HTML before the first paint.

## Accomplishments

- **Standalone `frontend/`** on Next 16.4.6 / React 19 / Tailwind 4, its own
  lockfile and build, outside Laravel's Vite pipeline and never a static export
  (D-02). `next build` emits `/[locale]`, `/[locale]/entrar`, `/[locale]/painel`
  and detects the proxy.
- **One token file for both themes**, aliased under shadcn's semantic names so
  the primitives inherit the product palette. Five tests enforce the contract:
  dark and light must carry the same token names, no size below 14px, exactly
  the weights 400 and 600.
- **Theme resolved on the server** from a cookie in the root layout, so
  `data-theme` is in the HTML — verified by curl in both themes. The toggle
  writes the cookie and refreshes rather than flipping a class.
- **pt-BR catalogue only**, one locale, prefix always, all copy from
  `messages/pt-BR.json` including labels, validation and the failed-sign-in
  string; verified by grepping the rendered HTML and by a test that no
  accented literal appears in a component.
- **`apiFetch`** as the only API caller: correlation id, typed `ApiError`, and
  CSRF priming with `X-XSRF-TOKEN` — without which a browser login is a 419
  while the server-side flow succeeds.
- **Server-side session resolution** that forwards only the named session
  cookie; the value never reaches the client bundle.
- **Playwright proof against the live API**: wrong password → the exact
  approved copy and no navigation; correct password → `/pt-BR/painel` with the
  account rendered.

## Deviations from the plan (all deliberate)

1. **Next 16, not 14** — owner decision this session ("go straight to the next
   stable"), consistent with the Laravel 13 ruling. Every 14.x release predates
   the current advisory set.
2. **Cache Components disabled** — the contract's server-rendered theme is a
   request-time read in the root layout, which a prerendered shell cannot
   contain. Documented in `next.config.ts` with the Phase 4 revisit.
3. **`proxy.ts` instead of `middleware.ts`** — Next 16's rename.
4. **shadcn `form` → `field`** — the v4 registry no longer ships `form`;
   react-hook-form and zod are wired directly and `aria-describedby` is set by
   hand.
5. **No establishments empty state** — owner kept this session at task scope.
6. **No recovery link** — its destination is plan 01-07's.
7. **Locale-aware redirect** instead of a literal `/pt-BR/entrar`.
8. **Three backend fixes were required to make the seam work** and belong to
   this plan because nothing else could have discovered them: CORS, the
   encrypted session cookie, and the session driver.
9. **`formatCount` was not written** — the plan listed it for ICU plurals, but
   no count surface exists in this plan; it arrives with the first list that
   needs it.

## Issues Encountered

- **`SESSION_DRIVER` resolves to `array`** in `backend/.env`, with no `sessions`
  table in the database. The array driver keeps a session for one request, so
  the CSRF token never survives to the POST and every login is a 419. I did not
  edit `.env` (it is the owner's file and outside my policy). The verification
  ran with `SESSION_DRIVER=file` in the process environment.
  **Owner action:** set `SESSION_DRIVER=file` locally, and choose `redis` or
  `database` for staging/production — `.env.example` leaves it blank, which
  resolves to `database`, for which no table exists yet.
- **Port 3000 was occupied** by another application during verification, so the
  suite ran on 3100 with `FRONTEND_URL` and `SANCTUM_STATEFUL_DOMAINS` pointing
  there. The configured default remains 3000.

## Verification

- `npx tsc --noEmit` → clean
- `npx eslint src --max-warnings=0` → clean
- `npx vitest run` → 8 tests, 2 files, green
- `npm run build` → green, 3 routes + proxy
- `npx playwright test e2e/login.spec.ts` → 2 passed against the live API
- authenticated SSR: `/pt-BR/painel` → 200 with `Ana Ribeiro`,
  `ana@consultoria.com.br`, `15/11/2026 18:29`
- anonymous `/pt-BR/painel` → 307 to `/pt-BR/entrar`
- `php artisan test` → 27 passed, 131 assertions (backend unaffected)

## Known limits handed to the next plans

- `memberships` is still `[]` from `/api/v1/me`, so the shell renders no tenant
  label and no switcher. Plan 01-03 fills it; the components already branch on
  its length.
- The sidebar's sections beyond Painel are `aria-disabled` placeholders.
- The nav has no mobile treatment yet (the compact/sheet behaviour is Phase 4's
  shell work).
- `formatMoney` exists and is tested but nothing renders money until Phase 3.
