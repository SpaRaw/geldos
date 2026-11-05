# Geldos

Private finance PWA. Spec: `Requirements.md` (German; IDs like AUTH-01). Architecture: `docs/architecture.md`.
Stack: Laravel 13 / PHP 8.5 API in `backend/`, React 19 + TS + shadcn/ui PWA in `frontend/`, MySQL. Split origin: SPA static on `app.sparaw.de`, API on `api.sparaw.de` (`docs/deploy.md`).

## Talk
Caveman style for chat, agent reports, issue/PR text: terse, no filler, facts and code verbatim (`.claude/skills/caveman/SKILL.md`). Code, code comments and docs: normal clear English.

## Commands (repo root)
- `./task setup`: first in every fresh worktree
- `./task check`: ALL gates. Must be green before PR.
- `./task fix`: pint, eslint --fix, prettier
- `./task be-test --filter=X` / `./task fe-test src/features/x`: fast TDD loop
- `./task stan`, `./task e2e`, `./task artisan <cmd>`, `./task graph`
- PHP runs in Docker via `bin/php`, `bin/composer`. Never use host `php` (8.3, missing ext).

## Rules
- Graph first: explore code with `graphify query|explain|path|affected` before any grep or file read (see the graphify section below).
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
3. `./task check` green (pint, phpstan max, tsc, eslint, prettier, tests, coverage >= 90 %, build).
4. Review gates on the ticket branch say GO: code (`senior-developer`), security (`secops`), plus `api-tester` (backend) and/or `ui-designer` (frontend).
5. Ticket finished, so a PR from its feature branch into `main` is created (`Closes #n`, assigned to the owner). CI runs on the PR and must be green; red CI goes back to the dev as a fix round. The owner merges. Nothing auto-merges.

## Git
One branch per ticket: `<feat|fix|chore>/<issue>-<slug>`. Never two tickets on one branch. Conventional Commits. Never push to `main`. Dev agents push the branch. The PR is created only when the ticket is finished. Actions minutes are capped (GitHub Free): branch pushes run no CI. CI runs on PRs, on `main` (skipped when the PR already tested the merged tree) and on demand (`gh workflow run ci.yml --ref <branch>`), and only for the changed areas (`bin/ci-changes`). Sprint flow: `/plan-sprint`, then `/plan-sprint resume` after merging.

## graphify

This project has a knowledge graph at graphify-out/ with god nodes, community structure, and cross-file relationships.

Rules:
- When graphify-out/graph.json exists, run `graphify query "<question>"` before your first grep, search or source-file read for a codebase question, and put this rule in every subagent prompt that explores code. Read raw files only for lines the graph or an earlier read already located. Use `graphify path "<A>" "<B>"` for relationships and `graphify explain "<concept>"` for focused concepts. These return a scoped subgraph, usually much smaller than GRAPH_REPORT.md or raw grep output.
- If graphify-out/wiki/index.md exists, use it for broad navigation instead of raw source browsing.
- Read graphify-out/GRAPH_REPORT.md only for broad architecture review or when query/path/explain do not surface enough context.
- After modifying code, run `graphify update .` to keep the graph current (AST-only, no API cost).
- A committed graphify-out/graph.json is rewritten whole on every build, so a large diff to it in a pull request is expected. Do not flag it as churn or suggest skipping the graph rebuild or its hooks.
