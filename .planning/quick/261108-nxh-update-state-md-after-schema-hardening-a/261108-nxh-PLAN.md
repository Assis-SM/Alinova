---
quick_id: "261108-nxh"
slug: update-state-md-after-schema-hardening-a
description: "Update STATE.md after schema hardening and preserve the applied SQL as the first migration under .planning"
date: "2026-11-08"
mode: quick
status: planned
---

# Quick Task 261108-nxh — Record the schema hardening in project state

## Context

`.tmp/001_schema_hardening.sql` was reviewed, revised twice, dry-run inside a rolled-back
transaction, and then executed against the `alinova` database as postgres on 2026-11-08.
The database now holds 24 tables, 203 columns, 84 policies, 289 constraints, 81 indexes and
3 `app.*` functions, with `alinova_platform` owning the database and every table and
`alinova` running under least-privilege grants with FORCE RLS.

Two problems remain in project state:

1. `STATE.md` still lists the timestamps as a *pending todo* and describes the schema
   blockers as if nothing had been closed.
2. The executed SQL lives only in `.tmp/`, which is disposable by the owner's sketch rule.
   A database that cannot be rebuilt from a versioned artifact is not reproducible.

## Tasks

### Task 1 — Preserve the applied SQL under .planning

- `files`: `.tmp/001_schema_hardening.sql` → `.planning/migrations/0001_schema_hardening.sql`
- `action`: Move (never copy) the executed script into `.planning/migrations/`, so the
  canonical record is versioned and the disposable copy cannot drift from it. Add a header
  note stating it has been applied, that it is a raw-SQL artifact rather than a Laravel
  migration, and that it must be relocated into the Laravel migration path once the
  skeleton exists.
- `verify`: `ls .planning/migrations/0001_schema_hardening.sql` succeeds and
  `ls .tmp/*.sql` returns nothing.
- `done`: One copy exists, under `.planning/migrations/`, with the applied/relocation header.

### Task 2 — Bring STATE.md back in line with reality

- `files`: `.planning/STATE.md`
- `action`: Remove the timestamps pending todo (it is done). Update the Pending Todos with
  the migration relocation task and the infrastructure facts that now hold. Replace the
  obsolete schema blockers with the ones that actually remain. Add a "Quick Tasks
  Completed" table with this task, and update the frontmatter timestamps, `stopped_at` and
  `last_activity_desc`. Append the schema-hardening decisions to Accumulated Context
  (append only — never remove the Init decisions).
- `verify`: `grep -c "created_at" .planning/STATE.md` still finds the columns mentioned only
  as *done*, and the obsolete blocker sentence "no timestamps" no longer appears.
- `done`: STATE.md describes the schema as it exists now, carries the relocation task, and
  records this quick task.

### Task 3 — Atomic docs commit

- `files`: `.planning/migrations/0001_schema_hardening.sql`, `.planning/STATE.md`,
  `.planning/quick/261108-nxh-*/`
- `action`: Commit as `Assis-S-M (AI Assisted) <assis.sm51@gmail.com>` via per-command
  environment variables; never by writing git config.
- `verify`: `git log -1 --format='%an <%ae>'` shows the AI Assisted identity.
- `done`: Single docs commit containing the migration and the state update.

## Out of scope

- Any DDL. The database is already hardened and verified; this task only records it.
- Any change to `ROADMAP.md` (quick tasks are not roadmap items).
- Relocating the file into the Laravel migration path — that happens when the skeleton is
  scaffolded in Phase 1.
