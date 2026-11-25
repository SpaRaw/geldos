# Geldos

Private finance PWA. Spec: `Requirements.md` (German; IDs like AUTH-01). Architecture: `docs/architecture.md`.
Stack: Laravel 13 / PHP 8.5 API in `backend/`, React 19 + TS + shadcn/ui PWA in `frontend/`, MySQL. Split origin: SPA static on `app.sparaw.de`, API on `api.sparaw.de` (`docs/deploy.md`).

## Style
- Text: `caveman` skill (`.claude/skills/caveman/SKILL.md`) for chat, agent reports, code comments and all GitHub text (issue and PR comments, bodies, review verdicts): terse, no filler, facts and code verbatim. This overrides caveman's own rule to write persisted text as plain prose. Docs stay plain clear English.
- Code: `ponytail` skill (`.claude/skills/ponytail/SKILL.md`), level full: smallest complete change, reuse before writing new code. Repo rules win on conflict: TDD for every AC, layers, strict settings. A code comment says only the why, in one line. Existing comments stay as they are.

## Commands (repo root)
- `./task setup`: first in every fresh worktree
- `./task check`: all gates of the areas the branch changes against `$BASE` (default `origin/main`; tickets set `BASE=origin/sprint/<s>`) (backend, frontend or both, like CI). Must be green before merge. `--all` runs everything.
- `./task fix`: pint, eslint --fix, prettier on the changed files (`--all`: whole repo)
- `./task be-test --filter=X` / `./task fe-test src/features/x`: fast TDD loop. Run `check` once when the work is complete, not after every edit.
- `./task stan`, `./task e2e`, `./task artisan <cmd>`, `./task graph`
- PHP runs in Docker via `bin/php`, `bin/composer`. Never use host `php` (8.3, missing ext).

## Rules
- Main session coordinates: planning, decisions, short edits. Long implement, debug or PR-repair loops go to the matching role agent (Sonnet) with a self-contained prompt. One topic per session. Up to 3 ready tickets: the main session runs them itself (dev agent, gates, PR) without `sprint-orchestrator`, whose idle waits re-write its whole context cache. Code gate spawns pass `effort: "low"`. Small batches follow the same flow on a `batch/<YYYYMMDD>-<slug>` branch cut from `main`; its PR goes to `main`.
- Cross-file questions (callers, impact, how parts connect): ask the graph (`graphify explain|affected|path|query`, see below). A file you already know: just read it.
- TDD: failing test first, then minimal code, then refactor. No production code without a red test.
- SOLID + layers in `docs/architecture.md` (phpat-enforced). Thin controllers, one Action per use case, pure Domain.
- Money: `int` cents, `*_cents` BIGINT, EUR. Never float.
- Strictest settings, no escape hatches: no `@phpstan-ignore`, baseline, `eslint-disable`, `@ts-expect-error`, `as` casts or `!` to silence. Rule blocks valid design? Stop, report it.
- i18n: every UI string via `t()`. Keys in `de.json` + `en.json` (parity test). Backend messages in `lang/de` + `lang/en`.
- API: `/api/v1`, FormRequest, Policy, Action, JsonResource. Sanctum cookie auth. Rate-limit auth routes.
- Frontend: `features/<ctx>/`, http only via `@/lib/api/http`, TanStack Query, react-hook-form + zod, shadcn (`npx shadcn@latest add x`, then `./task fix`).
- Mobile-first, WCAG AA. Dashboard to saved transaction: max 3 steps.
- Security: no secrets in code or logs. Validate all input. Authorize every resource.

## Definition of Done (per issue)
1. Tests written first, covering every AC.
2. Code implemented and wired in the app (route, nav, provider or scheduler reachable).
3. `./task check` green (pint, phpstan max, tsc, eslint, prettier, tests, coverage >= 90 %, build), plus `./task e2e` when backend or frontend code changed.
4. Review gates on the ticket branch say GO: one `code` review (`senior-developer`, or `ui-designer` for frontend-only diffs), plus `security` (`secops`) when `.claude/scripts/review-gates.sh` asks for it (security label or security-relevant paths).
5. All gates GO: the ticket branch is merged (`git merge --no-ff`) into its sprint branch, `./task check` runs green on the merged result, and the sprint branch is pushed. Sprint done: one PR `sprint/<s>` into `main` (per ticket `Closes #n` plus verdicts, assigned to the owner). CI runs on the PR and must be green. The owner merges. Nothing auto-merges.

## Git
One sprint branch `sprint/<s>` per sprint, cut from `main`. One branch per ticket, cut from the sprint branch: `<feat|fix|chore>/<issue>-<slug>`. Never two tickets on one branch. A ticket is a vertical slice or a bundle of small fixes (one issue that closes them), not a layer. Conventional Commits. Never push to `main`. Dev agents push the ticket branch; the orchestrator merges it into the sprint branch after all gates GO. The PR (sprint branch into `main`) is created when the sprint is done. A hotfix on `main` is merged into the sprint branch. Actions minutes are capped (GitHub Free): branch pushes run no CI. CI runs on PRs (any base), on `main` (skipped when the PR already tested the merged tree) and on demand (`gh workflow run ci.yml --ref <branch>`), and only for the changed areas (`bin/ci-changes`). Sprint flow: `/plan-sprint`, then `/plan-sprint resume` after merging.

## graphify

This project has a knowledge graph at graphify-out/ with god nodes, community structure, and cross-file relationships.

Rules:
- Use it for questions that span files: `graphify explain "<concept>"` (callers, imports, file:line), `graphify affected "<symbol>"` (impact of a change), `graphify path "<A>" "<B>"` (how two parts connect), `graphify query "<question>"` (where a topic lives). These return a scoped subgraph, usually much smaller than grep output. Put this hint into subagent prompts that explore unfamiliar code.
- A file or symbol whose location you already know: read it directly. The graph is a shortcut, not a ritual.
- If graphify-out/wiki/index.md exists, use it for broad navigation instead of raw source browsing.
- Read graphify-out/GRAPH_REPORT.md only for broad architecture review or when query/path/explain do not surface enough context.
- The graph is local and git-ignored. `./task setup` builds it; in the main checkout graphify's git hooks (commit, checkout, merge) keep it current. In a worktree it shows the code as of setup, which is what exploring existing code needs; `./task graph` refreshes it. No routine `graphify update` after edits.
