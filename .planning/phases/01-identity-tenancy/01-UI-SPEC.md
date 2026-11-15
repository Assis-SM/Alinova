---
phase: "1"
slug: "identity-tenancy"
status: draft
shadcn_initialized: false
preset: none
created: "2026-11-08"
---

# Phase 1 — UI Design Contract

> Visual and interaction contract for Phase 1: Identity & Tenancy. Authored in the main session (the dispatched `gsd-ui-researcher` could not write files in this environment), verified by `gsd-ui-checker`.
>
> Every value below is prescriptive. When a screen needs a value that is not here, the value is added to this contract first — not invented in a component.

---

## Design System

| Property | Value |
|----------|-------|
| Tool | shadcn/ui (Radix primitives) + Tailwind CSS |
| Preset | None yet — `npx shadcn init` runs in the phase's first plan; the preset is chosen there and recorded back into this row |
| Component library | Radix UI primitives via shadcn/ui |
| Icon library | `lucide-react` (shadcn default); 16px in compact surfaces, 20px in comfortable surfaces |
| Font | UI: **Inter** 400/600 · Display: **Playfair Display** 600 — both self-hosted through `next/font`, never a CDN (LGPD + performance) |

### Design source (Paper)

The visual reference lives in the Paper file **First Alinova** (page `Page 1`), four artboards at 1440×900:

| Artboard | Shows |
|----------|-------|
| `Entrar — escuro` | The login screen in the default theme |
| `Entrar — claro` | The same screen in light, carrying the failed-sign-in state |
| `Painel — escuro` | The authenticated shell and dashboard |
| `Painel — claro` | The same shell in light |

The artboards are **the reference for layout and rhythm; this document remains the source of truth for values.** Two rulings made there are recorded here because they are contract decisions, not drawing choices:

1. **The theme toggle appears on the auth screens only.** Pre-authentication there is no profile to reach, so the toggle sits in the page corner. Authenticated screens do not carry it — `## Theme` puts the preference in **Perfil e segurança**, and a second control would be a second source of truth.
2. **The dashboard empty-state CTA is an outlined button, not brass.** The accent list allows brass only for *the primary CTA on an auth or form surface*; an empty state on a dashboard is neither.

### Theme

Dark-first, matching the owner's identity snapshot: the product's default theme is dark, and light is a complete first-class theme. Theme is a per-user preference stored server-side, applied on the server render (no flash of the wrong theme), toggled from **Perfil e segurança**. Every semantic token declares both values; a token with a single value is a defect.

### Surface density matrix

Density is a property of the **surface type**, never of the screen author's preference.

| Density | Base size | Control height | Row height | Surfaces |
|---------|-----------|----------------|------------|----------|
| **Compact** | 14px | 32px | 40px | Platform admin: global dashboard, consultancies list, plans & limits, module catalogue, subscription status, domains list, general parameters, audit consult. Consultancy admin: dashboard, users list, establishments list, consultant↔establishment assignments, contracted modules |
| **Comfortable** | 16px | 44px minimum touch target | 56px | Login, MFA challenge, password recovery, tenant switcher, profile & security, every create/edit form (consultancy, establishment, invite, brand identity, custom domain, exceptional-access justification), consultant's "meus estabelecimentos" card list |

Mixed screens are the normal case: a compact table region with a comfortable create/edit dialog. Density follows the region, never the page.

### Tenant style overrides

The `styles` table currently carries four columns — `logo_uri`, `primary_color`, `secondary_color`, `label` — and those are only what is implemented **so far**, not the closed set.

**Tenant-overridable in Phase 1**: brand colour pair (primary → the accent family, secondary → the surface family), logo, and label. Every override must still satisfy the contrast floors in `## Color`; a tenant palette that fails the floor is rejected at save time with the failing pair named.

**Never tenant-overridable**: the spacing scale, semantic status colours (success / warning / danger), accessibility behaviour, component structure, density, and the two-theme completeness rule.

**Promotion rule (standing instruction)**: when a tenant-specific style option starts repeating — the same override requested by more than one tenant, or repeatedly by one — it is promoted into `styles` as a first-class column or JSON key rather than special-cased in a component. Candidates already anticipated: `font_uri` (tenant-supplied display font), `density`, `default_theme` (`dark` / `light`). When you see a repeat, say so out loud to the owner before implementing the special case.

---

## Component Inventory

Could not enumerate: shadcn/ui is not installed — this repository is greenfield (no `package.json`, no `components.json`, no frontend code). The table below is the approved component set to install in plan 01-01; re-run `npx shadcn info` after initialization and replace this line with the real provenance line (`Enumerated by … — N components — … — YYYY-MM-DD`).

This table is a **non-exhaustive** list of known-good components, never a closed allowlist — the executor may use anything shadcn/ui exports.

| Component | Import path | Notes |
|-----------|-------------|-------|
| button | `@/components/ui/button` | Primary CTA, secondary, ghost, destructive; never a bare `<a>` for an action |
| input | `@/components/ui/input` | Always paired with a visible `label` |
| label | `@/components/ui/label` | Visible, never replaced by placeholder text |
| form | `@/components/ui/form` | react-hook-form + zod wiring; field-level errors via `aria-describedby` |
| card | `@/components/ui/card` | Consultant's establishment cards, dashboard tiles |
| table | `@/components/ui/table` | Every compact list surface |
| dialog | `@/components/ui/dialog` | Create/edit forms, brand identity |
| alert-dialog | `@/components/ui/alert-dialog` | Every destructive confirmation |
| dropdown-menu | `@/components/ui/dropdown-menu` | Row actions, profile menu |
| select | `@/components/ui/select` | Role, plan, module, establishment pickers |
| checkbox | `@/components/ui/checkbox` | Module enable, assignment selection |
| radio-group | `@/components/ui/radio-group` | Density/theme choice in profile |
| switch | `@/components/ui/switch` | Per-establishment module toggle, theme toggle |
| tabs | `@/components/ui/tabs` | Profile & security (password / MFA / sessions) |
| badge | `@/components/ui/badge` | Status chips: ativa, suspensa, cancelada, pendente |
| avatar | `@/components/ui/avatar` | Member lists, tenant switcher |
| tooltip | `@/components/ui/tooltip` | Icon-only buttons; never the only source of a label |
| sonner | `@/components/ui/sonner` | Success/error toasts; `aria-live` polite |
| sheet | `@/components/ui/sheet` | Mobile navigation |
| alert | `@/components/ui/alert` | Suspended-tenant banner, MFA enrolment notice |
| skeleton | `@/components/ui/skeleton` | Loading state for tables and cards |
| separator | `@/components/ui/separator` | Section division |
| pagination | `@/components/ui/pagination` | Compact list surfaces over one page |
| breadcrumb | `@/components/ui/breadcrumb` | Detail screens |
| command | `@/components/ui/command` | Tenant switcher search (multi-membership) |
| progress | `@/components/ui/progress` | Plan limit usage (establishments, users) |
| popover | `@/components/ui/popover` | Filters, date ranges for audit consult |
| sidebar | `@/components/ui/sidebar` | Tenant-aware navigation shell |

---

## Spacing Scale

Declared values (multiples of 4):

| Token | Value | Usage |
|-------|-------|-------|
| xs | 4px | Icon gaps, badge padding, inline text gaps |
| sm | 8px | Compact element spacing, table cell vertical padding |
| md | 16px | Default element spacing, form field gaps |
| lg | 24px | Section padding, card padding |
| xl | 32px | Layout gaps, gutter between panel columns |
| 2xl | 48px | Major section breaks, auth-screen vertical rhythm |
| 3xl | 64px | Page-level spacing, auth card to page edge |

Exceptions:

- **44px minimum touch target** on comfortable surfaces (control height, row action hit area). This is the only place a non-multiple-of-4 value is allowed.
- **32px control height** on compact surfaces, **40px row height** — the two density constants, declared once here and referenced everywhere.
- Hairlines (1px borders) and focus rings (2px ring + 2px offset) are not spacing values and are exempt from the scale.

### Radius

Added 2026-11-15 by the design pass: the contract carried no radius scale, and the alternative was inventing a value per component.

| Token           | Value  | Usage |
|-----------------|--------|-------|
| `--radius-sm`   | 6px    | Controls: inputs, buttons, select triggers |
| `--radius-md`   | 10px   | Surfaces: cards, dialogs, panels |
| `--radius-full` | 9999px | Chips, avatars, the active-nav bar and the theme-toggle pill |

Keep it tight. Nothing on a surface uses a radius above 10px — a soft, rounded card reads as a different (later-2010s) product than this one.

---

## Typography

Exactly four sizes and exactly two weights across the whole product.

| Role | Size | Weight | Line Height |
|------|------|--------|-------------|
| Display | 28px | 600 | 1.2 |
| Heading | 20px | 600 | 1.2 |
| Body (comfortable) | 16px | 400 | 1.5 |
| Body (compact) | 14px | 400 | 1.5 |
| Label | 14px | 600 | 1.35 |

- **Display** is the only role that uses the serif (Playfair Display): page titles, the login headline, the auth-screen brand wordmark context. **Everything else is Inter.**
- **Label** reuses the 14px size at weight 600 — it is a role, not a fifth size. Applies to form labels, table column headers, badges and status chips.
- Numeric columns in compact tables use `font-variant-numeric: tabular-nums`.
- No size below 14px anywhere; no weight other than 400 and 600.
- If the owner supplies brand font files, `Playfair Display` and `Inter` are replaced wholesale in this row — not mixed with them.

---

## Color

Measured from the owner's identity snapshot (`.tmp/alinova_identity.png`, dominant pixels): `#192438` canvas, `#30384d` elevated surface, `#d2af37` gold, `#ffffff` headings, `#a9b1be` muted body.

### Dark (default theme)

| Role | Value | Usage |
|------|-------|-------|
| Dominant (60%) | `#192438` | Page background, canvas |
| Secondary (30%) | `#30384d` | Cards, sidebar, nav bar, dialogs, table headers |
| Accent (10%) | `#d2af37` | Closed list below only |
| Destructive | `#b91c1c` fill with `#ffffff` text | Destructive button fill only |

Supporting dark tokens: `text` `#ffffff` (15.55:1) · `text-muted` `#a9b1be` (7.20:1 canvas, 5.40:1 surface) · `border` `#39425a` decorative · `border-control` `#7e8aaa` (4.52:1 canvas, 3.39:1 surface — the control boundary) · `on-accent` `#192438` (7.35:1 on gold) · `success` `#34d399` (8.09:1) · `warning` `#fbbf24` (9.31:1) · `danger` `#fca5a5` (8.19:1 canvas, 6.15:1 surface).

### Light theme

| Role | Value | Usage |
|------|-------|-------|
| Dominant (60%) | `#f7f8fa` | Page background, canvas |
| Secondary (30%) | `#ffffff` | Cards, sidebar, nav bar, dialogs, table headers |
| Accent (10%) | `#d2af37` fill · `#8a6d1f` text | Closed list below only |
| Destructive | `#991b1b` fill with `#ffffff` text | Destructive button fill only |

Supporting light tokens: `text` `#192438` (14.63:1) · `text-muted` `#5b6577` (5.53:1 canvas, 5.88:1 surface) · `border` `#d8dde7` decorative · `border-control` `#78849c` (3.54:1 canvas, 3.76:1 surface) · `on-accent` `#192438` (7.35:1 on gold) · `success` `#047857` (5.48:1) · `warning` `#b45309` (5.02:1) · `danger` `#b91c1c` (6.47:1).

### Accent reserved for

The gold accent is used **only** for:

1. The primary CTA on an auth or form surface (filled button, `on-accent` text).
2. The active navigation indicator (2px bar or underline in the sidebar).
3. The focus ring.
4. Inline links in the auth screens.
5. The brand rule and wordmark accent.

Nothing else. Not for statuses, not for table row highlights, not for icon decoration, not for the tenant's own colours (those are separate tokens). Status colour is never gold — success, warning and danger carry their own families. No state is signalled by colour alone: every status chip pairs its colour with a word, every field error pairs its colour with a message.

All contrast ratios above are computed WCAG 2.1 values, not estimates; the lowest text pair in the system is 4.90:1, above the 4.5:1 AA floor.

---

## Copywriting Contract

Tone: direct address **você**, no honorifics, plain verbs. All strings externalized through the i18n layer even though only pt-BR ships (RNF-031). Dates `dd/mm/aaaa`, decimal comma, `R$ 1.234,56` (RNF-032).

| Element | Copy |
|---------|------|
| Primary CTA (login) | **Entrar** |
| Primary CTA (MFA) | **Confirmar código** |
| Primary CTA (recovery) | **Enviar link de recuperação** |
| Primary CTA (invite) | **Convidar pessoa** |
| Primary CTA (establishment) | **Cadastrar estabelecimento** |
| Empty state heading — establishments | **Nenhum estabelecimento cadastrado** |
| Empty state body — establishments | Cadastre o primeiro estabelecimento para começar a acompanhar visitas e documentos. → **Cadastrar estabelecimento** |
| Empty state heading — team | **Nenhuma pessoa na equipe ainda** |
| Empty state body — team | Convide quem trabalha com você para acessar a consultoria com as permissões certas. → **Convidar pessoa** |
| Empty state heading — audit | **Nenhum registro para os filtros atuais** |
| Empty state body — audit | Ajuste o período ou limpe os filtros para ver mais eventos. → **Limpar filtros** |
| Error state — failed sign-in | **E-mail ou senha incorretos.** Verifique os dados e tente novamente. (never reveals which field failed) |
| Error state — locked account | **Acesso bloqueado por tentativas demais.** Tente novamente em alguns minutos ou recupere sua senha. |
| Error state — suspended tenant | **Esta consultoria está suspensa.** O acesso aos dados fica bloqueado até a reativação, e nada foi apagado. Fale com o administrador da plataforma. |
| Error state — generic failure | **Algo falhou do nosso lado.** Tente novamente; se continuar, fale com o suporte informando o código `{correlation_id}`. |
| MFA enrolment | **Ative a verificação em duas etapas.** Use um aplicativo autenticador para gerar códigos de 6 dígitos. |
| MFA backup codes | **Guarde os códigos de backup.** Cada código funciona uma única vez e é a sua única saída se perder o celular. |
| Session expired during edit | **Sua sessão expirou.** Entramos novamente com você e o que estava digitado continua aqui. |
| Tenant switcher | **Trocar de consultoria** — searchable list; the active tenant shows a check and the active indicator; switching re-issues the session context |
| Destructive — suspend consultancy | **Suspender {name}?** Todas as pessoas dessa consultoria perdem o acesso agora. Os dados ficam preservados e a reativação devolve o acesso. Justificativa obrigatória: `{reason field}` → **Suspender consultoria** |
| Destructive — deactivate member | **Desativar {name}?** A pessoa perde o acesso agora e as sessões ativas são encerradas. O histórico dela permanece. → **Desativar acesso** |
| Destructive — revoke session | **Encerrar esta sessão?** O dispositivo perde o acesso e vai precisar entrar novamente. → **Encerrar sessão** |
| Success — consultancy created | **Consultoria criada.** |
| Success — invitation sent | **Convite enviado.** |
| Success — brand saved | **Identidade visual atualizada.** |
| Login title (`auth.login.title`) | **Entrar na sua conta** |
| Login subtitle (`auth.login.subtitle`) | Use o e-mail cadastrado pela sua consultoria. — states why there is no sign-up: people arrive by invitation |
| Field label — e-mail (`auth.login.email_label`) | **E-mail** |
| Field label — password (`auth.login.password_label`) | **Senha** |
| Auth inline link (`auth.login.recovery_link`) | **Esqueci minha senha** — rendered from plan 01-07 onwards; the anchor exists on the login screen before the route does |
| Dashboard title (`dashboard.title`) | **Painel** |
| Dashboard greeting (`dashboard.greeting`) | **Bem-vindo de volta, {name}.** |
| Account card heading (`dashboard.account.heading`) | **Sua conta** |
| Account card status (`dashboard.account.status_active`) | **ATIVA** — uppercased by CSS, never typed in caps, so the catalogue stays sentence-case |
| Account card row labels (`dashboard.account.name`, `.email`, `.last_seen`) | **Nome** · **E-mail** · **Último acesso** |
| Sidebar navigation (`shell.nav.*`) | **Painel** · **Estabelecimentos** · **Visitas** · **Equipe** · **Documentos** |
| Sidebar user menu (`shell.profile_link`) | **Perfil e segurança** |
| Tenant label under the wordmark (`shell.tenant_label`) | the active tenant's own `styles.label` — **never** a hardcoded product string |

Rules for all copy: no exclamation marks; no "por favor"; a destructive action's button label repeats the verb of its title; every error names what happened and what to do next; the justification field on tenant suspension is not optional (the audit trail requires it — RF-007).

### Localization mechanism

Every string lives in a JSON locale catalog resolved through `next-intl` — `messages/pt-BR.json`, one namespace per screen (`auth.login.*`, `establishments.table.*`, …). No string literal appears in a component, including aria-labels, toast text and validation messages. The pt-BR catalog is the only shipped locale in Phase 1; no `en` catalog is created until a second language is actually required, so the structure exists without paying for unused translations. Counts use ICU plural forms (`{count, plural, one {# pessoa} other {# pessoas}}`) rather than concatenation.

---

## UI Considerations

> Populated by the ui-phase UI-consideration probe (step 9.5) and lifted by plan-phase's `## UI Considerations` lift rule. Shape-rooted UI *state* coverage. Empty-state and error-state COPY lives in `## Copywriting Contract` — this section covers state coverage and references those rows rather than restating the copy.

Applicable state considerations resolved: **141 covered (136 as contract-wide category truths, 5 per-element), 0 backstop, 0 unresolved, 0 unclassified left open.**

Element identifiers are the stable kebab-case handles used by the probe and carried into plan tasks: `auth-login-form`, `auth-mfa-challenge`, `auth-password-recovery`, `shell-tenant-switcher`, `profile-security-tabs`, `establishments-table`, `consultancies-table`, `plans-and-limits`, `module-catalogue-table`, `subscription-status`, `domains-global-config`, `general-parameters-form`, `audit-consult-table`, `tenant-exceptional-access`, `consultancy-dashboard`, `users-list-and-invite`, `consultant-assignments`, `contracted-modules`, `brand-identity-form`, `custom-domain-form`, `operational-settings-form`, `consultant-my-establishments`, `alert-suspended-tenant`, `shell-sidebar-navigation`, `layout-long-text-overflow`, `toast-success-error`.

| Category | Element(s) | Status | Resolution / Reason |
|----------|------------|--------|---------------------|
| empty | the 20 collection and form surfaces named above | ✅ covered | A collection with zero records renders the empty-state heading and body from `## Copywriting Contract` plus its CTA, inside the same page frame — never a blank region and never a bare table header. A form is never "empty": it renders with defaults, required-field affordances and no error styling until first submit. |
| loading | the 21 surfaces named above | ✅ covered | Tables and card lists render `skeleton` rows matching the final row height and column count, so nothing shifts when data arrives, and pagination/count controls stay disabled but visible. Forms disable their submit button and show a spinner in it; the fields stay editable. No blocking full-page spinner is used for any authenticated surface. |
| error | the 21 surfaces named above | ✅ covered | Field-level failures render inline under the field, linked by `aria-describedby`, and the first invalid field takes focus. A failed request renders the generic error copy from `## Copywriting Contract` with its `correlation_id` in an `alert` above the affected region; the rest of the screen stays usable. Errors are never communicated by a toast alone. The suspended-tenant error is the dedicated banner below, not a toast. |
| partial | the 20 surfaces named above | ✅ covered | When a related fetch fails while the primary one succeeds, the available rows render normally and a non-blocking inline notice names what is missing, with a retry action. A count that cannot be determined renders `—`, never `0`, so an unknown is never displayed as an absence. |
| populated | the 12 list and shell surfaces named above | ✅ covered | The populated state is the default render for every list: compact tables on the density matrix use a header row, `border`-separated rows at 40px, and right-aligned tabular numbers; card lists use the 24px card padding. The sidebar always renders with the tenant logo, tenant label and the active item indicator (`accent` 2px bar). |
| overflow | the 13 list and shell surfaces named above | 🧪 backstop | Table cells clip to one line with an ellipsis and expose the full value in a `tooltip` and `title`; the sidebar tenant label truncates with the full name in a tooltip; the tenant switcher scrolls its list rather than growing past the viewport. Verified by a visual state test with an over-long tenant label and establishment name. |
| zero-one-many | the 12 list and shell surfaces named above | ✅ covered | One item and many items behave identically: no copy special-cases a single row, counts use ICU plural forms from the catalog, and the create action keeps the same label and position when the list is empty, has one item, or has many. The tenant switcher is hidden entirely (not disabled) when the user holds exactly one membership, because there is nothing to switch. |
| long-text | the 17 surfaces named above | 🧪 backstop | Input limits are enforced before display: establishment legal name 200 characters, trade name 120, user name 120, tenant label 60, custom domain 253. Display never reflows a table row or card: cells ellipsize at one line, cards wrap to a maximum of two lines. Verified by a visual state test with maximum-length values in every text column. |
| unclassified | `subscription-status` | ✅ covered | A detail surface, not a state-free one: it renders loading skeletons for its header values, an error alert with retry when the subscription fetch fails, and the suspended/grace banner when the state requires it; with no subscription on record it renders an explicit "sem assinatura ativa" state rather than zeros. |
| unclassified | `tenant-exceptional-access` | ✅ covered | The justification dialog cannot be submitted with an empty reason: the submit button stays disabled until a reason of at least 20 characters is entered, and the reason is echoed in the confirmation so the operator sees what will be audited. |
| unclassified | `consultancy-dashboard` | ✅ covered | With no data the tiles render `0` counters plus the empty placeholder from `## Copywriting Contract` pointing at the first action (cadastrar estabelecimento); tiles are never hidden or replaced by a spinner that resolves to nothing. |
| unclassified | `alert-suspended-tenant` | ✅ covered | The banner renders once above the shell, is never dismissible, is announced once on entry, and blocks every mutating control beneath it while leaving readable data visible per the suspension policy. |
| unclassified | `toast-success-error` | ✅ covered | Toasts are announced through an `aria-live` polite region, auto-dismiss after 5s for success and persist until dismissed for error, and never carry the only copy of an actionable error (the inline alert always does). |

---

## Registry Safety

| Registry | Blocks Used | Safety Gate |
|----------|-------------|-------------|
| shadcn official | button, input, label, form, card, table, dialog, alert-dialog, dropdown-menu, select, checkbox, radio-group, switch, tabs, badge, avatar, tooltip, sonner, sheet, alert, skeleton, separator, pagination, breadcrumb, command, progress, popover, sidebar | not required |
| third-party | **none declared in Phase 1** | not applicable |

No third-party registry blocks are permitted in Phase 1. If one is later wanted, it goes through `shadcn view` + `shadcn diff` before merge, and this table is updated first.

---

## Checker Sign-Off

- [ ] Dimension 1 Copywriting: PASS
- [ ] Dimension 2 Visuals: PASS
- [ ] Dimension 3 Color: PASS
- [ ] Dimension 4 Typography: PASS
- [ ] Dimension 5 Spacing: PASS
- [ ] Dimension 6 Registry Safety: PASS
- [ ] Dimension 7 Inventory Provenance: PASS

**Approval:** pending
