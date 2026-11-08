# Requirements — Alinova v1

**Source of truth**: `alinova_especifications.pdf` (16 Oct 2026). Requirement IDs are the specification's own — `RF-###` (functional) and `RNF-###` (non-functional). They are never renumbered: plans, verification reports, the Fase-1 backlog (`US-F1-XX`) and the ADRs all reference these keys.

**Scope decision (recorded at init)**: the whole product is v1 — all 52 RF and 38 RNF. Phases sequence delivery; they do not exclude scope. Explicit exclusions live in *Out of Scope* only.

**Priority vocabulary** (from the specification): `Must` indispensable for the delivery it belongs to · `Should` important, temporary alternative acceptable · `Could` desirable if capacity allows · `Won't` out of the current version's scope.

**Phase** column = the specification's implementation phase (Fase 1…Fase 6). Fase 0 (decisions and logical modelling) is already resolved — ADR-001…ADR-014 are locked, and the first schema revision exists in the `alinova` database (see `.planning/PROJECT.md` § Data model).

---

## v1 Requirements

### Functional

#### Tenancy & Isolation

- [ ] **RF-001** — Platform admin can register, edit, suspend and reactivate consultancies (tenants), with audit on every change · `Must` · Fase 1
- [ ] **RF-002** — Consultancy admin can register, edit, activate and deactivate client establishments, always bound to a tenant, with deactivation preserving history · `Must` · Fase 1
- [ ] **RF-003** — No user reaches another tenant's data even by manipulating IDs directly; enforced at query layer, async jobs and cache · `Must` · Fase 1

#### Identity & Authorization

- [ ] **RF-004** — Users can log in, log out and recover a password; sessions expire and are invalidated on deactivation and on critical permission changes · `Must` · Fase 1
- [ ] **RF-005** — Consultancy admin can invite users and manage memberships and roles · `Must` · Fase 1
- [ ] **RF-006** — Consultants are assigned to specific establishments and see only those · `Must` · Fase 1
- [ ] **RF-007** — Authorization evaluates identity, tenant, establishment, role, enabled module, account/subscription state and operation scope on every protected operation · `Must` · Fase 1

#### Billing & Modules

- [ ] **RF-008** — Platform admin manages plans, subscriptions and their limits, with history preserved on contractual change · `Must` · Fase 1
- [ ] **RF-009** — Modules can be contracted, enabled, suspended and cancelled per tenant and independently per establishment, without deleting data · `Must` · Fase 1
- [ ] **RF-010** — Billing is computed from documented rules over establishment count, modules and periods, never from hardcoded values · `Must` · Fase 2
- [ ] **RF-011** — Delinquency follows configurable grace → suspension → reactivation, blocking access while preserving data, with audited notifications · `Should` · Fase 2

#### White-label

- [ ] **RF-012** — Consultancy admin customizes logo, colours and typography, applied to its own UI · `Should` · Fase 1
- [ ] **RF-013** — Consultancy uses its own verified domain for branding and login routing, with TLS and a platform fallback · `Could` · Fase 2

#### Consulting Operations & Visits

- [ ] **RF-014** — Consultancy manages its client portfolio (carteira) of establishments and service contracts · `Must` · Fase 2
- [ ] **RF-015** — Consultants schedule visits against an authorized establishment, with assignees and lifecycle states · `Must` · Fase 2
- [ ] **RF-016** — Checklist templates are versioned; the version in force at visit start is frozen as a snapshot · `Must` · Fase 2
- [ ] **RF-017** — Consultant executes a visit, answers the checklist and records evidence, with indicators computed by configured rules · `Must` · Fase 2
- [ ] **RF-018** — Visit report is generated from the frozen checklist version and stored against the visit · `Must` · Fase 2
- [ ] **RF-019** — Non-conformities generate corrective actions with deadlines, evidence and closure criteria · `Must` · Fase 2

#### Documents

- [ ] **RF-020** — Consultancy defines which documents are required, and from which establishments · `Must` · Fase 2
- [ ] **RF-021** — Establishment uploads documents; technical responsible approves, rejects or returns them; new versions preserve prior history · `Must` · Fase 2
- [ ] **RF-022** — Document validity is tracked and alerts fire at the configured lead time · `Must` · Fase 2

#### Notifications, Audit & Reporting

- [ ] **RF-035** — Notifications fire on the events and milestones configured per tenant · `Must` · Fase 2
- [ ] **RF-036** — Every relevant action lands in a tamper-evident audit trail recording who, when, which entity, which operation, tenant context, result and correlation id · `Must` · Fase 1
- [ ] **RF-037** — Reports and dashboards reflect confirmed records, scoped to the viewer's authority · `Should` · Fase 2

#### Regulatory Library

- [ ] **RF-049** — Regulatory references are stored as a versioned library with validity windows · `Must` · Fase 3
- [ ] **RF-050** — A technical responsible curates and reviews regulatory entries, with review history · `Must` · Fase 3
- [ ] **RF-051** — Alerts fire when a stored regulation changes or nears a validity boundary · `Should` · Fase 3
- [ ] **RF-052** — Each regulatory entry records provenance and licence, and the platform never claims automatic regulatory compliance · `Should` · Fase 3

#### Nutrition & Formulation

- [ ] **RF-023** — Ingredient library holds composition profiles with source, date, unit, responsible and version · `Should` · Fase 3
- [ ] **RF-024** — Formulations are created, versioned, and never edited in place after being calculated · `Should` · Fase 3
- [ ] **RF-025** — Nutrition calculation is reproducible: every run stores formulation version, quantities, sources, conversion factors, yield, algorithm version, results, warnings and operator · `Should` · Fase 3
- [ ] **RF-026** — Technical sheet and label output derive from a stored calculation run · `Could` · Fase 3
- [ ] **RF-044** — Rounding and front-of-package labelling rules apply per the recorded rule version · `Should` · Fase 3

#### Inventory & Production

- [ ] **RF-027** — Products and warehouses (depósitos) are registered per establishment · `Should` · Fase 4
- [ ] **RF-028** — Lots and expiry dates are tracked, and expired lots are blocked for consumption (FEFO) · `Should` · Fase 4
- [ ] **RF-029** — Stock movements are recorded with traceability; negative balances follow the configured policy · `Should` · Fase 4
- [ ] **RF-030** — Production orders consume a formulation, reserve inputs, record real consumption, yield and losses · `Should` · Fase 4
- [ ] **RF-031** — Purchases and suppliers are recorded and feed stock on receipt · `Should` · Fase 5

#### Commercial & Financial

- [ ] **RF-032** — Sales are recorded and move stock · `Should` · Fase 5
- [ ] **RF-033** — Payables and receivables are generated from purchases and sales, with partial settlement supported · `Should` · Fase 5
- [ ] **RF-034** — Cash and bank movements are recorded; reversals after closing require approval and audit · `Could` · Fase 5

#### Billing, Files, Events & Privacy

- [ ] **RF-041** — Payment gateway integration produces invoices, confirms payment via signature-validated idempotent webhooks, and keeps an auditable line-by-line composition · `Must` · Fase 2
- [ ] **RF-042** — Uploaded files are scanned asynchronously, quarantined until cleared, and retained (fail-closed) when scanning fails · `Must` · Fase 2
- [ ] **RF-043** — Domain events are written transactionally with the entity and published reliably (outbox), with idempotent consumers · `Must` · Fase 1
- [ ] **RF-045** — A visit in progress survives connectivity loss and session expiry without losing answers · `Should` · Fase 2
- [ ] **RF-046** — Personal data can be anonymized and erased under LGPD, as distinct auditable operations that preserve audit and legal duties · `Must` · Fase 2
- [ ] **RF-047** — A tenant's data can be exported in a portable form, scoped to that tenant · `Must` · Fase 2
- [ ] **RF-048** — Non-interactive API clients authenticate for integrations, scoped to a tenant and permission set · `Could` · Fase 4

#### AI & Automation

- [ ] **RF-038** — AI extracts information from uploaded documents as a suggestion requiring human confirmation · `Could` · Fase 6
- [ ] **RF-039** — AI suggests checklists by establishment type, as a suggestion only · `Could` · Fase 6
- [ ] **RF-040** — Semantic search over the regulatory library returns traceable references and never invents norms · `Could` · Fase 6

### Non-functional

The specification assigns no individual priority to RNFs and treats them as cross-cutting. They apply to every phase that touches their subject; the phase notes below mark where each one first becomes enforceable.

#### Security

- [ ] **RNF-001** — Isolation between tenants, verified by the mandatory test battery (first enforceable in Fase 1, milestone M1)
- [ ] **RNF-002** — Secure authentication, with mandatory MFA for platform and consultancy administrators (Fase 1)
- [ ] **RNF-003** — Authorization enforced in the backend, never by the interface alone (Fase 1)
- [ ] **RNF-004** — Encryption: TLS 1.2+ in transit, encryption at rest for database and storage (Fase 1)
- [ ] **RNF-005** — Secrets managed by vault, with periodic rotation and least privilege (Fase 1)
- [ ] **RNF-006** — Protection against injection, XSS, CSRF and related threats; private files and links (Fase 1)
- [ ] **RNF-007** — Rate limiting per tenant, per user and per IP (Fase 1)
- [ ] **RNF-008** — Audit trail with the fields RF-036 requires, tamper-evident and PII-minimized (Fase 1)

#### Performance

- [ ] **RNF-009** — API latency targets hold for the sized load (Fase 1)
- [ ] **RNF-010** — PDF generation runs asynchronously and stays within its target window (first relevant in Fase 2)
- [ ] **RNF-011** — Listings and dashboards stay within target under representative volume (Fase 2)
- [ ] **RNF-012** — Concurrency is correct: no duplicates, lost updates or wrong balances under simultaneous operations (first relevant in Fase 4)

#### Availability & Reliability

- [ ] **RNF-013** — Availability target per plan (Fase 1)
- [ ] **RNF-014** — Backup and recovery meet the RPO/RTO of ADR-005, and recovery is regularly tested (Fase 1)
- [ ] **RNF-015** — Business continuity plan documented and exercised (Fase 1)

#### Scalability

- [ ] **RNF-016** — Horizontal scalability with a stateless application tier (Fase 1)
- [ ] **RNF-017** — Multi-tenant support at the sized volume of ADR-007 (Fase 1)

#### Maintainability

- [ ] **RNF-018** — Test coverage floors per area (from Fase 1, enforced by area as it appears)
- [ ] **RNF-019** — APIs documented in OpenAPI (Fase 1)
- [ ] **RNF-020** — Code and style standardization with static analysis in the pipeline (Fase 1)
- [ ] **RNF-021** — Versioned migrations, with destructive changes planned and rehearsed (Fase 1)

#### Observability

- [ ] **RNF-022** — Structured JSON logs carrying `tenant_id`, `user_id`, `request_id`, `correlation_id` (Fase 1)
- [ ] **RNF-023** — Metrics and alerts per tenant, module and endpoint (Fase 1)
- [ ] **RNF-024** — Distributed traces covering HTTP, jobs and database (Fase 1)

#### Usability & Accessibility

- [ ] **RNF-025** — Responsive interface on the supported devices and browsers (Fase 1)
- [ ] **RNF-026** — Accessibility: WCAG 2.1 AA, keyboard navigation, contrast (Fase 1)
- [ ] **RNF-027** — Every screen has loading, empty, error and success states (Fase 1)

#### Compliance & Privacy

- [ ] **RNF-028** — LGPD compliance: legal basis per purpose, ROPA, DPAs, privacy notice, DPO channel, international transfer clauses (Fase 1 for structure, Fase 2 for RF-046/RF-047)
- [ ] **RNF-029** — Data retention per category, auditable, with backups included (Fase 1)

#### Internationalization & Localization

- [ ] **RNF-030** — Nutrition labelling rules support the regulatory references in force (Fase 3)
- [ ] **RNF-031** — Application language is pt-BR, with strings externalized and i18n structure in place (Fase 1)
- [ ] **RNF-032** — Local formats for dates, numbers and currency (BR) (Fase 1)

#### Operations & Deployment

- [ ] **RNF-033** — Separate development, staging and production environments without shared production credentials (Fase 1)
- [ ] **RNF-034** — CI/CD pipeline with lint, static analysis, unit/integration/authorization tests, builds, controlled migrations, smoke tests and post-deploy verification (Fase 1)
- [ ] **RNF-035** — Rollback covers both code version and database compatibility, and is tested (Fase 1)

#### Draft & Event Resilience

- [ ] **RNF-036** — Local draft persistence for field work (Fase 2)
- [ ] **RNF-037** — Event reliability: at-least-once publication with retry/backoff, idempotent consumers, monitored lag (Fase 1)

#### API Versioning

- [ ] **RNF-038** — API versioning and deprecation policy, with `Sunset` signalling (Fase 1)

---

## v2 Requirements

None. Every RF and RNF is in v1 scope. Nothing is deferred to a later version — deferral happens only through a recorded decision that moves a requirement to *Out of Scope*.

---

## Out of Scope

- **Fiscal integration (NF-e / NFS-e)** — v1 is managerial only; issuing fiscal documents brings legal obligations ahead of value (ADR-010).
- **Full offline-first PWA** — requires a service worker and bidirectional sync; RF-045 covers the field need.
- **Database or schema per tenant** — multiplies migration, backup and monitoring cost; reserved for enterprise contracts (ARCHITECTURE §2.11).
- **Microservices** — premature operational cost for a small team (ADR-001).
- **AI performing critical actions** (stock, financial settlement, document approval) — AI suggests; every critical action passes the authorization rules.
- **Unrestricted, silent global-admin access to tenant content** — exceptional access must be justified, scoped and audited (PRD §3.1, RF-007).
- **Multi-language interface** — pt-BR only; i18n structure only (RNF-031).
- **Physical deletion of business data** — status-based deactivation instead; real deletion only via RF-046.

---

## Traceability

Filled by roadmap creation: each requirement maps to exactly one execution phase. The specification's own mapping (RF → phase) is the baseline; any execution phase that splits a specification phase keeps the requirement in its specification phase.

| Requirement | Specification phase | Execution phase | Verified by |
|-------------|--------------------|-----------------|-------------|
| RF-001 | Fase 1 | Phase 1 | phase verification |
| RF-002 | Fase 1 | Phase 2 | phase verification |
| RF-003 | Fase 1 | Phase 2 | phase verification |
| RF-004 | Fase 1 | Phase 1 | phase verification |
| RF-005 | Fase 1 | Phase 1 | phase verification |
| RF-006 | Fase 1 | Phase 2 | phase verification |
| RF-007 | Fase 1 | Phase 2 | phase verification |
| RF-008 | Fase 1 | Phase 3 | phase verification |
| RF-009 | Fase 1 | Phase 3 | phase verification |
| RF-010 | Fase 2 | Phase 3 | phase verification |
| RF-011 | Fase 2 | Phase 3 | phase verification |
| RF-012 | Fase 1 | Phase 4 | phase verification |
| RF-013 | Fase 2 | Phase 4 | phase verification |
| RF-014 | Fase 2 | Phase 5 | phase verification |
| RF-015 | Fase 2 | Phase 5 | phase verification |
| RF-016 | Fase 2 | Phase 5 | phase verification |
| RF-017 | Fase 2 | Phase 5 | phase verification |
| RF-018 | Fase 2 | Phase 5 | phase verification |
| RF-019 | Fase 2 | Phase 6 | phase verification |
| RF-020 | Fase 2 | Phase 6 | phase verification |
| RF-021 | Fase 2 | Phase 6 | phase verification |
| RF-022 | Fase 2 | Phase 6 | phase verification |
| RF-023 | Fase 3 | Phase 8 | phase verification |
| RF-024 | Fase 3 | Phase 8 | phase verification |
| RF-025 | Fase 3 | Phase 8 | phase verification |
| RF-026 | Fase 3 | Phase 8 | phase verification |
| RF-027 | Fase 4 | Phase 9 | phase verification |
| RF-028 | Fase 4 | Phase 9 | phase verification |
| RF-029 | Fase 4 | Phase 9 | phase verification |
| RF-030 | Fase 4 | Phase 9 | phase verification |
| RF-031 | Fase 5 | Phase 9 | phase verification |
| RF-032 | Fase 5 | Phase 9 | phase verification |
| RF-033 | Fase 5 | Phase 9 | phase verification |
| RF-034 | Fase 5 | Phase 9 | phase verification |
| RF-035 | Fase 2 | Phase 6 | phase verification |
| RF-036 | Fase 1 | Phase 4 | phase verification |
| RF-037 | Fase 2 | Phase 5 | phase verification |
| RF-038 | Fase 6 | Phase 10 | phase verification |
| RF-039 | Fase 6 | Phase 10 | phase verification |
| RF-040 | Fase 6 | Phase 10 | phase verification |
| RF-041 | Fase 2 | Phase 7 | phase verification |
| RF-042 | Fase 2 | Phase 7 | phase verification |
| RF-043 | Fase 1 | Phase 4 | phase verification |
| RF-044 | Fase 3 | Phase 8 | phase verification |
| RF-045 | Fase 2 | Phase 5 | phase verification |
| RF-046 | Fase 2 | Phase 7 | phase verification |
| RF-047 | Fase 2 | Phase 7 | phase verification |
| RF-048 | Fase 4 | Phase 7 | phase verification |
| RF-049 | Fase 3 | Phase 8 | phase verification |
| RF-050 | Fase 3 | Phase 8 | phase verification |
| RF-051 | Fase 3 | Phase 8 | phase verification |
| RF-052 | Fase 3 | Phase 8 | phase verification |
| RNF-001 | cross-cutting | Phase 2 | phase verification |
| RNF-002 | cross-cutting | Phase 1 | phase verification |
| RNF-003 | cross-cutting | Phase 2 | phase verification |
| RNF-004 | cross-cutting | Phase 4 | phase verification |
| RNF-005 | cross-cutting | Phase 4 | phase verification |
| RNF-006 | cross-cutting | Phase 4 | phase verification |
| RNF-007 | cross-cutting | Phase 2 | phase verification |
| RNF-008 | cross-cutting | Phase 4 | phase verification |
| RNF-009 | cross-cutting | Phase 3 | phase verification |
| RNF-010 | cross-cutting | Phase 5 | phase verification |
| RNF-011 | cross-cutting | Phase 5 | phase verification |
| RNF-012 | cross-cutting | Phase 9 | phase verification |
| RNF-013 | cross-cutting | Phase 4 | phase verification |
| RNF-014 | cross-cutting | Phase 4 | phase verification |
| RNF-015 | cross-cutting | Phase 4 | phase verification |
| RNF-016 | cross-cutting | Phase 4 | phase verification |
| RNF-017 | cross-cutting | Phase 4 | phase verification |
| RNF-018 | cross-cutting | Phase 2 | phase verification |
| RNF-019 | cross-cutting | Phase 4 | phase verification |
| RNF-020 | cross-cutting | Phase 4 | phase verification |
| RNF-021 | cross-cutting | Phase 4 | phase verification |
| RNF-022 | cross-cutting | Phase 4 | phase verification |
| RNF-023 | cross-cutting | Phase 4 | phase verification |
| RNF-024 | cross-cutting | Phase 4 | phase verification |
| RNF-025 | cross-cutting | Phase 4 | phase verification |
| RNF-026 | cross-cutting | Phase 4 | phase verification |
| RNF-027 | cross-cutting | Phase 4 | phase verification |
| RNF-028 | cross-cutting | Phase 7 | phase verification |
| RNF-029 | cross-cutting | Phase 7 | phase verification |
| RNF-030 | cross-cutting | Phase 8 | phase verification |
| RNF-031 | cross-cutting | Phase 1 | phase verification |
| RNF-032 | cross-cutting | Phase 1 | phase verification |
| RNF-033 | cross-cutting | Phase 4 | phase verification |
| RNF-034 | cross-cutting | Phase 4 | phase verification |
| RNF-035 | cross-cutting | Phase 4 | phase verification |
| RNF-036 | cross-cutting | Phase 5 | phase verification |
| RNF-037 | cross-cutting | Phase 4 | phase verification |
| RNF-038 | cross-cutting | Phase 4 | phase verification |

**Acceptance basis**: a requirement is not complete because a screen exists. It is complete when its acceptance criteria pass, including validation, authorization, integrity and the tests named by the specification (TESTING §3 authorization and isolation is mandatory for RF-003, RF-007, RNF-001, RNF-003).
