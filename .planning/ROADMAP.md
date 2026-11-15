# Roadmap: Alinova

## Overview

Alinova is built gate-first. Ten execution phases take the product from a single signable consultancy to a platform with nutrition, inventory, production and financial modules. Phase 2 is the hard gate: until the 12 tenant-isolation scenarios pass and RLS is in force, no operational module starts. Phases 1–4 build the sellable platform (identity, isolation, billing, white-label, files, audit, events, operations); phases 5–7 deliver the consultancy's actual daily work (visits, documents, corrective actions, payments, privacy); phases 8–10 add the technical modules (nutrition, inventory/production/financial, AI assistance). The specification's Fase 0 (decisions and logical modelling) is already closed — ADR-001…ADR-014 are locked and the first schema revision exists — so the roadmap starts at the foundation.

Specification phases (Fase 1–6) sequence delivery; execution phases below are the finer execution split of them. No requirement is excluded by a phase — every one of the 52 RF and 38 RNF is mapped exactly once.

## Phases

**Phase Numbering:**
- Integer phases (1, 2, 3): Planned milestone work
- Decimal phases (2.1, 2.2): Urgent insertions (marked with INSERTED)

- [ ] **Phase 1: Identity & Tenancy** - A consultancy can be created, staffed and signed into securely
- [ ] **Phase 2: Isolation & Authorization Gate** - No operation crosses a tenant or establishment boundary (gate M1)
- [ ] **Phase 3: Plans, Subscriptions & Module Gating** - Commercial plans, limits and per-establishment module contracts are enforced
- [ ] **Phase 4: White-label, Files, Audit, Outbox & Platform Ops** - Branding, private files, tamper-evident audit, reliable events and operable delivery
- [ ] **Phase 5: Visits, Checklists & Reports** - The consultancy can run a visit end to end and publish the report
- [ ] **Phase 6: Documents, Corrective Actions & Notifications** - Document requirements, approvals, expiries, non-conformities and notifications close the loop
- [ ] **Phase 7: Payments, Privacy & Upload Security** - Money in, uploaded files safe, personal data governable
- [ ] **Phase 8: Nutrition, Formulation & Regulatory** - Reproducible calculations and a versioned regulatory library
- [ ] **Phase 9: Inventory, Production & Financial** - Physical movement and its financial consequence, traceable
- [ ] **Phase 10: Evolution & AI** - AI assistance that suggests and never decides

## Phase Details

### Phase 1: Identity & Tenancy
**Goal**: A consultancy can be registered, its team invited, and every user authenticated with the right second factor.
**Mode:** mvp
**UI hint**: yes
**Depends on**: Nothing (first phase)
**Requirements**: RF-001, RF-004, RF-005, RNF-002, RNF-031, RNF-032
**Success Criteria** (what must be TRUE):
  1. Platform admin can create, suspend and reactivate a consultancy; suspension blocks access while preserving data, and every change is audited.
  2. A user signs in with email/password, an administrator is challenged for a second factor, and password recovery and session termination work from any device.
  3. Consultancy admin invites a member; the invitation becomes an active membership on acceptance, and deactivation invalidates that member's sessions immediately.
  4. One person can hold memberships in two consultancies and switch between them without data from one appearing in the other.
**Plans**: 2/7 plans executed in 7 sequential waves — 1 complete, 6 pending

Plans:
**Wave 1**
- [x] 01-01: Backend walking skeleton — two-role database contract, schema replayed from zero as `alinova_platform`, cookie sign-in, audit journal, bootstrap commands

**Wave 2** *(blocked on Wave 1 completion)*
- [x] 01-02: Frontend walking skeleton — standalone Next.js 14, UI-SPEC tokens for both themes, pt-BR catalogue, real login form and dashboard

**Wave 3** *(blocked on Wave 2 completion)*
- [ ] 01-03: Tenant context — queryable memberships, active consultancy in session and URL, per-transaction GUC, switcher above one membership

**Wave 4** *(blocked on Wave 3 completion)*
- [ ] 01-04: Second factor — TOTP enrolment with backup codes, challenge step raising `mfa_satisfied`, middleware withholding privileged surfaces

**Wave 5** *(blocked on Wave 4 completion)*
- [ ] 01-05: `/admin` as a separate authentication environment plus the consultancy lifecycle it drives (create, suspend, reactivate), every change journaled

**Wave 6** *(blocked on Wave 5 completion)*
- [ ] 01-06: Invitations, roles and the RT designation — single-use invite flow, mail transport, webhook feedback loop

**Wave 7** *(blocked on Wave 6 completion)*
- [ ] 01-07: Recovery, lockout and per-device session management — password reset, backoff window, immediate revocation

### Phase 2: Isolation & Authorization Gate
**Goal**: The security gate (milestone M1) is closed — tenant and establishment boundaries hold against deliberate abuse, not just against the happy path.
**Mode:** mvp
**Depends on**: Phase 1
**Requirements**: RF-002, RF-003, RF-006, RF-007, RNF-001, RNF-003, RNF-007, RNF-018
**Success Criteria** (what must be TRUE):
  1. The 12 scenarios of TESTING §3.2 pass: forged `tenant_id` in payload, query string and header; foreign resource id; private file of another tenant; unauthorized export; job with a stale or wrong context; connection reused from another tenant; module not contracted; deactivated user with a live session; establishment not assigned; direct API call bypassing the UI.
  2. RLS is enabled with a policy on every tenant-bearing table, the application DB user has no `BYPASSRLS`, and the tenant context is set per transaction and discarded when the connection returns to the pool.
  3. A consultant sees only assigned establishments; an establishment user sees only their own company; a platform admin reaching a tenant without justification is rejected.
  4. Backend authorization denies a module-gated operation and an out-of-role operation with 403 regardless of the interface.
  5. Authorization and isolation code coverage is at or above 95%.
**Plans**: TBD

Plans:
- [ ] 02-01: TBD
- [ ] 02-02: TBD
- [ ] 02-03: TBD

### Phase 3: Plans, Subscriptions & Module Gating
**Goal**: Commercial rules live in configuration and are enforced consistently — limits, module contracts, and what happens when a customer stops paying.
**Mode:** mvp
**Depends on**: Phase 2
**Requirements**: RF-008, RF-009, RF-010, RF-011, RNF-009
**Success Criteria** (what must be TRUE):
  1. The three plans exist with limits in configuration; exceeding a limit blocks the create action with a clear upgrade message instead of failing or silently allowing it.
  2. A subscription change produces a new version and preserves the prior one, with history queryable for audit.
  3. Enabling a module for one establishment does not enable it for another in the same tenant, and disabling it deletes no data.
  4. A period's billing is reproducible from stored configuration and documented rules, with no hardcoded amount.
  5. A delinquent tenant moves through grace → suspension → reactivation, reaching each milestone with access blocked, data preserved, notification sent and audit recorded.
**Plans**: TBD

Plans:
- [ ] 03-01: TBD
- [ ] 03-02: TBD
- [ ] 03-03: TBD

### Phase 4: White-label, Files, Audit, Outbox & Platform Ops
**Goal**: The platform is brandable, its files are private, its history is tamper-evident, its events are reliable, and it can be delivered and operated with evidence.
**Mode:** mvp
**Depends on**: Phase 3
**Requirements**: RF-012, RF-013, RF-036, RF-043, RNF-004, RNF-005, RNF-006, RNF-008, RNF-013, RNF-014, RNF-015, RNF-016, RNF-017, RNF-019, RNF-020, RNF-021, RNF-022, RNF-023, RNF-024, RNF-025, RNF-026, RNF-027, RNF-033, RNF-034, RNF-035, RNF-037, RNF-038
**Success Criteria** (what must be TRUE):
  1. A consultancy's logo, colours and typography render in its UI; a verified custom domain serves branding and login routing while authorization still comes from the session, with the platform domain as fallback.
  2. The audit trail is insert-only for the application, hash-chained per tenant, carries correlation ids, and a tampering check detects a modified row; global admin actions are recorded even without a company.
  3. An event is written in the same transaction as its entity and published with retry; a consumer receiving the same event twice produces exactly one effect.
  4. The pipeline blocks critical/high vulnerabilities, runs versioned migrations in a controlled step, smoke-tests after deploy, and a rollback has been rehearsed including database compatibility.
  5. Logs, metrics and traces carry `tenant_id` and `correlation_id` and are queryable per tenant and endpoint; every screen exposes loading, empty, error and success states and passes the WCAG 2.1 AA checks.
**Plans**: TBD

Plans:
- [ ] 04-01: TBD
- [ ] 04-02: TBD
- [ ] 04-03: TBD
- [ ] 04-04: TBD

### Phase 5: Visits, Checklists & Reports
**Goal**: The consultancy's core service loop works in the field and produces a defensible document.
**Mode:** mvp
**Depends on**: Phase 4
**Requirements**: RF-014, RF-015, RF-016, RF-017, RF-018, RF-037, RF-045, RNF-010, RNF-011, RNF-036
**Success Criteria** (what must be TRUE):
  1. A consultant schedules a visit on an assigned establishment, executes the checklist, and the version in force at start stays frozen even if the template is edited mid-visit.
  2. Indicator scores match the configured weights and calculation on a fixture, including the empty and all-fail cases.
  3. The visit report is generated asynchronously as a PDF, stored against the visit, and reproduces the frozen checklist.
  4. A visit survives connectivity loss and session expiry; answers are recovered without duplication or loss.
  5. The consultancy dashboard reflects confirmed records only, scoped to what the viewer is allowed to see.
**Plans**: TBD

Plans:
- [ ] 05-01: TBD
- [ ] 05-02: TBD
- [ ] 05-03: TBD

### Phase 6: Documents, Corrective Actions & Notifications
**Goal**: The compliance loop closes — what was required, what was delivered, what is missing, and what must be fixed by when.
**Mode:** mvp
**Depends on**: Phase 5
**Requirements**: RF-019, RF-020, RF-021, RF-022, RF-035
**Success Criteria** (what must be TRUE):
  1. A requirement is defined, the establishment uploads, and the technical responsible approves, rejects or returns it; a resubmission preserves the previous version and who approved what.
  2. A non-conformity generates a corrective action with deadline, evidence and closure criteria, and only an authorized user can close it.
  3. Expiry alerts fire at the configured lead time and the document is visibly flagged on and after expiry.
  4. Each configured milestone notifies the intended recipient exactly once, with no duplicate notification on retry.
**Plans**: TBD

Plans:
- [ ] 06-01: TBD
- [ ] 06-02: TBD
- [ ] 06-03: TBD

### Phase 7: Payments, Privacy & Upload Security
**Goal**: Revenue is collectable, uploaded files cannot become an attack vector, and personal data can be answered for.
**Mode:** mvp
**Depends on**: Phase 6
**Requirements**: RF-041, RF-042, RF-046, RF-047, RF-048, RNF-028, RNF-029
**Success Criteria** (what must be TRUE):
  1. An invoice is generated with an auditable line-by-line composition from the subscription; a replayed gateway webhook produces no second effect and an unsigned one is rejected.
  2. An uploaded file is not served until its scan clears; an infected file stays quarantined; a scanner failure retains the file rather than releasing it.
  3. An anonymization request removes personal data while preserving audit and legal obligations, and deletion is a separate, audited operation.
  4. A tenant exports its own data in a portable form and is denied any other tenant's.
  5. A non-interactive API client authenticates with a tenant-scoped credential and is denied outside its permission set.
**Plans**: TBD

Plans:
- [ ] 07-01: TBD
- [ ] 07-02: TBD
- [ ] 07-03: TBD

### Phase 8: Nutrition, Formulation & Regulatory
**Goal**: A calculation is reproducible years later and a regulatory reference is traceable to its source, its version and its licence.
**Mode:** mvp
**Depends on**: Phase 7
**Requirements**: RF-023, RF-024, RF-025, RF-026, RF-044, RF-049, RF-050, RF-051, RF-052, RNF-030
**Success Criteria** (what must be TRUE):
  1. A formulation is created, calculated, and later reproduced exactly from its stored run — versions, quantities, sources, conversion factors, yield and algorithm version.
  2. Every result is traceable to the source and version of its composition data, and missing or estimated data is flagged rather than silently used.
  3. Rounding and front-of-package rules apply from the recorded rule version, and the product states it does not auto-certify regulatory compliance.
  4. A regulatory entry carries a curator, a validity window, provenance and licence, and an alert fires when it changes or approaches a validity boundary.
**Plans**: TBD

Plans:
- [ ] 08-01: TBD
- [ ] 08-02: TBD
- [ ] 08-03: TBD

### Phase 9: Inventory, Production & Financial
**Goal**: Physical movement and its financial consequence stay consistent, traceable and correct under concurrency.
**Mode:** mvp
**Depends on**: Phase 8
**Requirements**: RF-027, RF-028, RF-029, RF-030, RF-031, RF-032, RF-033, RF-034, RNF-012
**Success Criteria** (what must be TRUE):
  1. Receipt → lot with expiry → stock movement → production order consuming a formulation → output lot is traceable end to end.
  2. An expired lot is blocked for consumption (FEFO), and an insufficient balance is blocked or requires approval according to configuration.
  3. Concurrent reservations and consumptions leave no negative or duplicated balance and lose no update.
  4. A purchase or sale generates its financial title; partial settlement leaves the correct remainder; a reversal after cash closing requires approval and is audited.
  5. Cash-flow reporting reflects confirmed records only.
**Plans**: TBD

Plans:
- [ ] 09-01: TBD
- [ ] 09-02: TBD
- [ ] 09-03: TBD

### Phase 10: Evolution & AI
**Goal**: AI shortens work without ever holding authority.
**Mode:** mvp
**Depends on**: Phase 9
**Requirements**: RF-038, RF-039, RF-040
**Success Criteria** (what must be TRUE):
  1. Extracted document information arrives as a suggestion that a human confirms before it becomes data.
  2. Semantic search returns only references that exist in the library; a query with no match returns nothing rather than an invented norm.
  3. No AI-assisted path can mutate stock, settle a title or approve a document — it is rejected by the same authorization rules as any other caller.
**Plans**: TBD

Plans:
- [ ] 10-01: TBD

## Coverage Notes

Deliberate deviations from the specification's phase assignment, recorded so an audit does not mistake them for drift:

- **RF-048** (API authentication for integrations, specification Fase 4) sits in Phase 7 by owner decision.
- **Phase 9 merges** specification Fase 4 (inventory/production) and Fase 5 (commercial/financial).
- **RF-010 and RF-011** (specification Fase 2) sit in Phase 3, and **RF-013** (specification Fase 2) sits in Phase 4, because both groups depend on the isolation gate rather than on the visit loop.
- **Fase 0 is not a phase.** ADR-001…ADR-014 are locked and the first schema revision exists; the schema gaps listed in `PROJECT.md` are closed inside Phases 1–4, not in a separate modelling phase.
- **Cross-cutting RNFs** are mapped to the phase where each first becomes enforceable, exactly once — see `REQUIREMENTS.md` § Traceability.

## Progress

**Execution Order:**
Phases execute in numeric order: 1 → 2 → 3 → 4 → 5 → 6 → 7 → 8 → 9 → 10

| Phase | Plans Complete | Status | Completed |
|-------|----------------|--------|-----------|
| 1. Identity & Tenancy | 2/7 | In Progress | - |
| 2. Isolation & Authorization Gate | 0/TBD | Not started | - |
| 3. Plans, Subscriptions & Module Gating | 0/TBD | Not started | - |
| 4. White-label, Files, Audit, Outbox & Platform Ops | 0/TBD | Not started | - |
| 5. Visits, Checklists & Reports | 0/TBD | Not started | - |
| 6. Documents, Corrective Actions & Notifications | 0/TBD | Not started | - |
| 7. Payments, Privacy & Upload Security | 0/TBD | Not started | - |
| 8. Nutrition, Formulation & Regulatory | 0/TBD | Not started | - |
| 9. Inventory, Production & Financial | 0/TBD | Not started | - |
| 10. Evolution & AI | 0/TBD | Not started | - |
