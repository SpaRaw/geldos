# Geldos

Private finance PWA. Spec: `Requirements.md` (German; IDs like AUTH-01). Architecture: `docs/architecture.md`.
Stack: Laravel 13 / PHP 8.5 API in `backend/`, React 19 + TS + shadcn/ui PWA in `frontend/`, MySQL. SPA build is served by Laravel (same origin).

## Talk
Caveman style for chat, agent reports, issue/PR text: terse, no filler, facts and code verbatim (`.claude/skills/caveman/SKILL.md`). Code, code comments and docs: normal clear English.

## Commands (repo root)
- `./task setup`: first in every fresh worktree
- `./task check`: ALL gates. Must be green before PR.
- `./task fix`: pint, eslint --fix, prettier
- `./task be-test --filter=X` / `./task fe-test src/features/x`: fast TDD loop
- `./task stan`, `./task e2e`, `./task artisan <cmd>`
- PHP runs in Docker via `bin/php`, `bin/composer`. Never use host `php` (8.3, missing ext).

## Rules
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
4. Reviewers say GO: code (`senior-developer`), security (`secops`), plus `api-tester` (backend) and/or `ui-designer` (frontend).
5. PR merged with `Closes #n`.

## Git
Branch `<feat|fix|chore>/<issue>-<slug>`. Conventional Commits. Never push to `main` directly. Sprint flow: `/plan-sprint`.
