---
name: review-checklists
description: "Geldos checklists a dev self-checks before pushing and the code reviewer verifies: always, backend/API, frontend/UI. Preloaded into role agents."
user-invocable: false
---

# Checklists

The dev self-checks these before pushing. The `code` reviewer verifies them. One list, so a review finds only what the dev missed.

## Always
- Every AC has a test that would fail without the change. The dev report says `./task check` green; without that line: CHANGES.
- The feature is wired in and reachable (route, nav, provider, scheduler).
- No escape hatches: `@phpstan-ignore`, `eslint-disable`, `@ts-expect-error`, unsafe `as`, `!`, skipped tests, lowered thresholds.
- One ticket per branch. No unrelated changes. No dead code.
- i18n: every UI string via `t()`, keys in `de.json` and `en.json`; backend messages in `lang/de` and `lang/en`.
- Security baseline: every resource authorized by a Policy (no access to another user's data by ID), every input validated in a FormRequest, no secrets or personal data in code, fixtures or logs.

## Backend / API
- Layers per `docs/architecture.md`: thin controller, one Action per use case, pure Domain. No business logic in controllers.
- Feature tests per endpoint: 401 guest, 403 other user or non-member, 404 missing, 422 per validation rule, happy path with JSON shape, DB state and side effects (notifications, mirrored entries).
- Money is integer cents end to end. Split sums equal the total (cents remainder), percentages sum to 100.
- No N+1 (eager load), lists paginated, no unbounded queries.
- Resources leak no internal fields (password, tokens, other users' emails). Mass assignment guarded. Routes under `/api/v1`.
- Migrations reversible, FKs with explicit delete behavior, indexes on FKs and filter columns.
- Auth-like routes rate limited (429).

## Frontend / UI
Load the `nocturne-ui` skill when the ticket changes visible UI.
- Matches `docs/design/screens.md` (layout and copy) and the prototype.
- Tokens and ramps only: no hex, no arbitrary values where a token exists. Weights at most 500. Primary buttons outlined. `rule-fade` separators. Phosphor icons. Glow only on the hero mark.
- Every component has its states: default, hover, focus-visible, disabled, loading, empty, error.
- Accessibility: keyboard reachable, visible focus, labels and screen-reader names, contrast at least 4.5:1, no color-only meaning, `aria-live` for async results. Touch targets at least 44 px.
- Mobile first: 320 px wide without overflow, bottom nav on mobile, sidebar from `md:`. No layout shift on load. German labels do not truncate.
- Amounts via `formatCents`, `tabular-nums`. Server state via TanStack Query, http only via `@/lib/api/http`, zod at API boundaries.
- Tests assert the user-visible outcome by role or label, MSW for the API.
