# Geldos

Private finance PWA: virtual accounts, budget, shared expenses with friends. Requirements: [Requirements.md](Requirements.md). Architecture: [docs/architecture.md](docs/architecture.md).

## Stack

Laravel 13 / PHP 8.5 REST API (`backend/`) · React 19 + TypeScript + shadcn/ui PWA (`frontend/`) · MySQL 8.4 · Sanctum SPA cookie auth. The SPA build is served by Laravel from `backend/public/spa`.

## Requirements

Docker (PHP 8.5 runs in the `geldos-php:8.5` image), Node 24, GitHub CLI (`gh`). Host PHP is not used.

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

E2E: `./task e2e` (Playwright, mobile + desktop, against Laravel + built SPA). CI runs all of it plus backend tests on MySQL 8.4.

## Agentic development (Claude Code)

- `/plan-sprint [file | issues | text]` plans a sprint and runs it:
  - Planning: the `project-manager` agent (Opus, xhigh effort) turns the input into deduplicated, labeled GitHub issues, a milestone and 5 lanes.
  - Building: the `sprint-orchestrator` (Sonnet) runs 5 dev agents in parallel git worktrees. Each works TDD and opens a PR.
  - Review: agents gate every PR (`code`, `security`, `api`/`ui`). PRs merge when all gates say GO and CI is green.
- Agents: `.claude/agents/`. Roles are adapted from [agency-agents](https://github.com/msitarzewski/agency-agents). Workflows: `.claude/skills/{dev,review}-workflow`.
- Token economy:
  - All agent text uses [caveman](https://github.com/JuliusBrussee/caveman) style (`.claude/skills/caveman`).
  - `laravel/pao` + `bin/agent-filter` compress tool output.
  - Fresh agents per issue keep context small.
- Definition of Done: see [CLAUDE.md](CLAUDE.md).

## Deployment (Hetzner Managed Server, no SSH)

See Requirements §9. Run `composer install --no-dev` in `backend/` and `npm run build` in `frontend/`. Upload everything incl. `vendor/`. The document root is `backend/public`.
