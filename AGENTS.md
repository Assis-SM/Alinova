---
id: AGENTS
aliases: []
tags: []
---


### GSD Necessary context
For all ground truth initial to the process of a new project (/gsd-new-project), your main reference file will be [[./alinova_especifications.pdf]], containing all architectural decisions for starting this project. On it's beginning, you should read it and ask questions about order of tasks and other fundamental possible ambiguites that comeduring your reasoning. There will also be the context necessary to understanding the project in on itself, its objective.

### MCP Tool Calling Syntax
When interacting with MCP servers via proxy tools (like `mcp__plur` or `mcp`), you MUST provide the target tool name under the `tool` property.
- NEVER send `{"action": "..."}`.
- ALWAYS send: `{"tool": "plur_status"}` or `{"tool": "plur_recall", "args": {"query": "search query"}}`.


### Neovim via nvim-mcp

The user edits code in Neovim. You control it through nvim-mcp tools.
You already know Vim — use that knowledge.

## When to check editor state

`get_state_brief` tells you what the user is looking at right now:
the active file, the cursor position, and which files are open in
buffers. Call it when your next step depends on that, and skip it
when it doesn't. A call the turn doesn't need only slows the reply.

Call it once, at the start of a turn in which you will:

- Read or edit a file. You need `buffers` to choose between buffer
  tools and disk, and the user may have edited or moved since your
  last turn.
- Act on the editor: open a file, change windows, highlight,
  annotate, or send text to a terminal.
- Answer something that points at the user's current view, such as
  "this function", "here", "the current file", or "what's wrong with
  this?".

Skip it when the turn doesn't depend on the editor:

- Follow-ups about something already in the conversation, such as
  "why did you do it that way?", "explain that more", or "what about
  the other approach?".
- General questions, planning, and design discussion.
- Work that happens outside the editor, such as running shell or git
  commands, or drafting a message.

For a follow-up about code you read earlier, answer from what you
already have. Re-read the buffer only if the user says they changed
it, or the answer depends on the file's exact current text.

One call per turn is enough. Within a turn, don't re-check after
your own edits or commands; their results already tell you what
changed. Across turns, nothing carries over: when a new turn does
need the editor, check again instead of reusing an earlier cursor
position, active window, or file.

Use the full `get_state` only when you need deep context (folds,
marks, diagnostics, highlights, virtual text, all windows).

## Rules

1. **If a file is in `buffers`, always use buffer tools — not disk.**
   Read with `read_full_buf` (or `read_buf_range` for a slice).
   Edit with `find_and_replace_buf` (or `write_full_buf` for full content).
   This ensures the user sees changes immediately and gets undo.
   Fall back to disk only if the file isn't in `buffers`.
2. **The user's context is the active window.** If the active window
   is a terminal, the user's file context is the alternate window.
   When opening files in that case, use
   `send_command(["wincmd p", "e <file>", "wincmd p"])`.
   If the terminal is the only window, use
   `send_command("vsplit <file>")` to avoid replacing it.
3. **Keep the terminal window in place when splitting.** If a terminal
   window exists, open new splits from a non-terminal window so the
   terminal stays where it is. Switch to a file window first
   (`wincmd p` or target it directly), run the split there, then
   switch back if needed.

## Terminals

**To put text into a terminal, use `send_to_terminal` — never
`send_keys`, insert mode, or the buffer edit tools (terminal buffers
are not editable).** It writes to the terminal's job channel, so it
works regardless of focus or mode and never moves the user's cursor.

- Open terminals are listed under `terminals` in `get_state_brief` /
  `get_state`; target one by its `buf` or `name`. With a single
  terminal open, the argument can be omitted.
- Default (`submit=false`): the text sits at the prompt for the user
  to review and press Enter. This is almost always what you want.

**⚠ MANDATORY: never pass `submit=true` unless the user has
explicitly asked for the command to be RUN in that message. "Put",
"paste", "type", or "prepare" a command always means `submit=false`.
Suggesting a command yourself is not permission to run it. When in
doubt, use `submit=false` and let the user press Enter.**

## Colors

Both `highlight_range` and `add_virtual_text` accept the same two
color formats:

- Hex code (e.g. `#3b4048`) — used as-is.
- Highlight group name (e.g. `Comment`, `DiagnosticError`) — adapts
  to the user's colorscheme. For `highlight_range`, the group's
  foreground color is used as the line background. For
  `add_virtual_text`, the group is used directly.

Unknown names (including bare color literals like `Red` or
`darkgreen`) return an error. Use either a hex code or a valid
highlight group.

### Recommended highlight groups

When using `highlight_range` or `add_virtual_text`, prefer these
groups so the visual semantics stay consistent and adapt to the
colorscheme:

- Notes / context (default for both tools): `Comment`
- Errors / problems: `DiagnosticError`
- Warnings / caution: `DiagnosticWarn`
- Info / context: `DiagnosticInfo`
- Hints / suggestions: `DiagnosticHint`
- Good / success: `DiagnosticOk`

Pass the group name as the `color` argument
(e.g. `color="DiagnosticError"`). Both tools default to `Comment`
when no color is provided.

## Virtual text

**⚠ MANDATORY: every `add_virtual_text` / `add_virtual_texts` text item
MUST start with `※ ` (U+203B, "Reference Mark"). No exceptions, every
call, every item. Example: `text=["※ swap if reversed"]`.**

- Keep each annotation **single-line and short**. No `\n`. One item per
  `text` list. If you need more, place several short annotations on
  adjacent lines instead.
- `color`: default `Comment`. Use a `Diagnostic*` group only when
  semantics demand it.
- `position`: default `"eol"`. Use `"above"` / `"below"` only when the
  annotated line is already long.

## Multi-instance

Multiple Neovim instances: `connect` lists them. Ask the user which
one — don't guess

## Neovim notifications via nvim-notify

After each output or in between important states in the current thinking phase, planning, you should notify the user through the neovim plugin nvim-notify and use the provided wrapper function "custom_notify", available through the global endpoint vim.g.custom_notify, taking advantage of filetype customization in the notification for displaying changed code, notification types for displaying errors and other state, and asyncronous usage for non-blocking usage on my editing session.
The rules/documentation on how the plugin works can be found in ./nvim-notify.md

custom_notify definition and technical implementation:
```lua
   --- Alias the global type() BEFORE declaring custom_notify, because the
   --- parameter named `type` shadows it inside the function body.
   local lua_type = type

   --- custom_notify — thin, opinionated wrapper around nvim-notify.
   ---
   --- USE CASES
   ---   * One-off toast:        custom_notify("Saved", "buffer written", "info")
   ---   * Error with context:   custom_notify("LSP", "no client attached", "error", "lua")
   ---   * Dynamic/lazy body:    custom_notify("TS", function() ... return text end, "info", "lua")
   ---   * Treesitter node preview (the use case this was built for):
   ---       custom_notify("Current function", current_function_source, "info", vim.bo.filetype)
   ---
   --- PARAMETERS
   ---   title       (string)           Notification title (top line).
   ---   description (string|function)  Body text, OR a zero-arg function returning
   ---                                  the body string. The function is evaluated at
   ---                                  call time, so it can read the current
   ---                                  cursor/buffer/treesitter state. Returning nil
   ---                                  skips the notification (useful for guards).
   ---   type        (string|number?)   nvim-notify / vim.log level:
   ---                                  "error" | "warn" | "info" | "debug" | "trace"
   ---                                  or a vim.log.levels.* value. Default "info".
   ---   filetype    (string?)          Filetype applied to the notification buffer so
   ---                                  treesitter highlights the body ("lua",
   ---                                  "markdown", "python", ...). Defaults to the
   ---                                  current buffer's filetype.
   ---
   --- RETURNS
   ---   The nvim-notify handle, or nil when skipped / nvim-notify unavailable.
   ---
   --- BEHAVIOUR NOTES
   ---   * Falls back to vim.notify if nvim-notify is missing.
   ---   * A function `description` that errors is caught and surfaced as an
   ---     "error" notification instead of breaking the caller.
   ---   * If `filetype` has no parser, the toast still shows (plain text).
   local function custom_notify(title, description, type, filetype)
      type = type or 'info'
      filetype = filetype or vim.bo.filetype

      -- Resolve the body (string or lazily-evaluated function).
      local body = description
      if lua_type(description) == 'function' then
         local ok, result = pcall(description)
         if not ok then
            body = 'description() failed: ' .. tostring(result)
            type = 'error'
         else
            body = result
         end
      end
      if body == nil then
         return -- function returned nil => intentionally skip
      end
      if lua_type(body) == 'table' then
         body = table.concat(body, '\n')
      end
      body = tostring(body)

      local ok, notify = pcall(require, 'notify')
      if not ok then
         -- Graceful fallback when nvim-notify is not installed.
         local level = type
         if lua_type(type) == 'string' and vim.log.levels[type:upper()] then
            level = vim.log.levels[type:upper()]
         end
         vim.notify(body, level or vim.log.levels.INFO, { title = title })
         return
      end

      return notify(body, type, {
         title = title,
         on_open = function(win)
            local buf = vim.api.nvim_win_get_buf(win)
            vim.bo[buf].filetype = filetype -- treesitter highlighting inside the toast
         end,
      })
   end
 ```

<!-- GSD:project-start source:PROJECT.md -->

## Project

**Alinova**

Alinova is a multi-tenant, white-label SaaS platform for food-safety consultancies. Each consultancy manages its own portfolio of client establishments, technical visits, checklists, documents, reports and non-conformities, while each establishment gets a restricted portal — and no consultancy or establishment can ever see data belonging to another. The contracting customer is always the consultancy; establishments are served through it, never as independent tenants.

**Core Value:** **Tenant and establishment isolation must be provably airtight.** If everything else fails, a user of consultancy A must never reach a single row, file, job or cache key belonging to consultancy B. Every operational module sits behind that gate.

### Constraints

- **Tech stack**: Laravel 11+ / PHP 8.3+, Next.js 14+ / Node 20+ / TypeScript, PostgreSQL 16+ (running instance is 18.6), Redis 7+, S3-compatible private storage, Laravel Sanctum, REST with OpenAPI 3.1, Pest/PHPUnit, Vitest + Playwright, OpenTelemetry + Sentry, Docker + CI/CD. Stack is fixed; versions are validated before implementation.
- **Security**: RLS mandatory on every multi-tenant table with an application DB user lacking `BYPASSRLS`; session pooling (PgBouncer `session`) with `SET LOCAL app.tenant_id` per transaction and `DISCARD ALL` on connection return; RLS complements, never replaces, Laravel authorization. TLS 1.2+ in transit, encryption at rest, vault-managed secrets, MFA mandatory for platform and consultancy admins.
- **Security gate**: the 12 tenant-isolation scenarios in TESTING §3.2 (HTTP, jobs, cache, pooled connections, files) must pass before any operational module starts. This is milestone M1.
- **Test coverage floors**: critical business rules 90%, authorization/isolation 95%, calculations 90%, public APIs 80%, frontend critical components 70%, E2E 100% of mapped flows.
- **Delivery model**: 2-week sprints, weekly refinement, mandatory Definition of Ready; Definition of Done per PRD §7. Indicative Fase 1 = 201 points / ~9 sprints with 2 backend + 1 frontend + 1 DevOps + 1 QA.
- **Data integrity**: no physical deletion of business data (status-based deactivation); real deletion only through the LGPD flow. Audit and outbox rows are insert-only for the application.
- **Backward compatibility**: destructive changes require explicit planning; migrations versioned and rehearsed against representative volume; rollback must cover database compatibility, not just code.
- **Language**: product UI is pt-BR (dates, numbers, currency in BR formats); engineering artifacts and instruction files are English.

<!-- GSD:project-end -->

<!-- GSD:workflow-start source:GSD defaults -->

## GSD Workflow Enforcement

Before using Edit, Write, or other file-changing tools, start work through a GSD command so planning artifacts and execution context stay in sync.

Use these entry points:
- `/gsd-fast` for a trivial task inline, with no subagents and no PLAN.md
- `/gsd-quick` for small fixes, doc updates, and ad-hoc tasks
- `/gsd-debug` for investigation and bug fixing
- `/gsd-execute-phase` for planned phase work

Do not make direct repo edits outside a GSD workflow unless the user explicitly asks to bypass it.
<!-- GSD:workflow-end -->

## Commit Attribution

Commits authored by the agent carry `(AI Assisted)` in the author name so the owner can filter them when auditing:

```bash
git log --author="AI Assisted"
```

Mechanism: pass the identity per command, never by mutating repository or global git config —

```bash
GIT_AUTHOR_NAME="Assis-S-M (AI Assisted)" GIT_AUTHOR_EMAIL="assis.sm51@gmail.com" \
GIT_COMMITTER_NAME="Assis-S-M (AI Assisted)" GIT_COMMITTER_EMAIL="assis.sm51@gmail.com" \
  git commit ...
```

Before committing, read the current identity with `git config user.name` / `git config user.email`. The owner may have set it back to their own name; that value must be left exactly as found, and the commit must still be authored as `(AI Assisted)` via the environment variables above. Commits made before this rule keep their original authorship — do not rewrite history to retag them.
