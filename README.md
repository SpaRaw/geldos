# Geldos

Private finance PWA: virtual accounts, budget, shared expenses with friends. Requirements: [Requirements.md](Requirements.md). Architecture: [docs/architecture.md](docs/architecture.md).

## Stack

Laravel 13 / PHP 8.5 REST API (`backend/`) · React 19 + TypeScript + shadcn/ui PWA (`frontend/`) · MySQL 8.4 · Sanctum SPA cookie auth. The SPA is a static build on `app.sparaw.de`, the API runs on `api.sparaw.de` (see `docs/deploy.md`).

## Requirements

Docker (PHP 8.5 runs in the `geldos-php:8.5` image), Node 24, GitHub CLI (`gh`), [graphify](https://github.com/Graphify-Labs/graphify) (`uv tool install graphifyy`). Host PHP is not used.

## Quick start

```bash
./task setup   # build PHP image, composer install, .env, npm ci
./task dev     # MySQL + Mailpit + API on :8000, Vite on :5173 (open http://localhost:5173)
./task check   # all quality gates
```

Mailpit UI: http://localhost:8025.

## Quality gates (`./task check`)

| Backend | Frontend |
|---|---|
| Pint (PER-CS + strict rules) | TypeScript strictest (`exactOptionalPropertyTypes`, `noUncheckedIndexedAccess`, ...) |
| PHPStan level max + bleeding edge + strict-rules + ergebnis + deprecation + phpat architecture rules | ESLint `strict-type-checked` + `stylistic-type-checked`, React strict, jsx-a11y strict, Vitest all |
| PHPUnit (random order, fail on risky/warnings/deprecations), coverage >= 90 % | Prettier, Vitest + Testing Library + MSW, coverage >= 90 %, production build |

E2E: `./task e2e` (Playwright, mobile + desktop, built SPA and Laravel API on separate origins). CI runs all of it, with the backend suite on MySQL 8.4, on every PR and on `main`. Only the jobs for the changed areas run, and branch pushes run no CI (Actions minutes are capped). Run it on a branch by hand: `gh workflow run ci.yml --ref <branch>`.

## Agentic development (Claude Code)

- `/plan-sprint [file | issues | text]` plans a sprint and runs it:
  - Planning: the `project-manager` agent (Opus, xhigh effort) turns the input into deduplicated, labeled GitHub issues, a milestone and 3 lanes. Tickets are vertical slices (migration + API + UI + tests); small fixes are bundled into one ticket.
  - Building: the `sprint-orchestrator` (Sonnet) runs 3 dev agents in parallel git worktrees, **one feature branch per ticket**. Each works TDD, self-checks against the review checklists and pushes its branch.
  - Review: one `code` review per ticket branch, plus a `security` review when the diff is security-relevant (`.claude/scripts/review-gates.sh` decides). Verdicts are posted on the ticket.
  - Finished ticket (all gates GO): a **PR from the feature branch into `main`** is created and assigned to you. CI runs on the PR; red CI goes back to the dev. Once it is green, you merge. Nothing auto-merges.
  - After merging: `/plan-sprint resume` rebases conflicting PRs and starts tickets that waited on merged work.
- Agents: `.claude/agents/`. Roles are adapted from [agency-agents](https://github.com/msitarzewski/agency-agents). Workflows: `.claude/skills/{dev,review}-workflow`.
- Token economy:
  - [graphify](https://github.com/Graphify-Labs/graphify) knowledge graph: agents run `graphify query|explain|path|affected` for cross-file questions (callers, impact, how parts connect). It is AST-only and local (no LLM, nothing leaves the machine). `./task setup|graph` build it in about 2 s and graphify's git hooks keep it current in the main checkout, and a PreToolUse hook (`.claude/scripts/graphify-guard.sh`) reminds Grep/Glob searches of it. Requires `uv tool install graphifyy`. Open `graphify-out/graph.html` to browse it.
  - All agent text uses [caveman](https://github.com/JuliusBrussee/caveman) style (`.claude/skills/caveman`).
  - `laravel/pao` + `bin/agent-filter` compress tool output.
  - Fresh agents per issue keep context small.
  - `./task fix` and `./task check` work on what the branch changes (`--all` for everything), so the gates cost seconds to minutes instead of a full-repo run each time.
- Definition of Done: see [CLAUDE.md](CLAUDE.md).

## Deployment (Hetzner Managed Server, no SSH)

See Requirements §9. Run `composer install --no-dev` in `backend/` and `npm run build` in `frontend/`. Upload everything incl. `vendor/`. The document root is `backend/public`.
