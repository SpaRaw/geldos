---
name: review-workflow
description: "Geldos review protocol for a ticket's feature branch (before any PR exists): one code gate, a security gate only for security-relevant diffs, verdict GO/CHANGES on the issue. Also holds the checklists a dev self-checks before pushing. Preloaded into role agents; follow when told to review."
user-invocable: false
---

# Review one ticket branch

Read-only. Never edit, commit or push. Never run `./task setup`, `./task check`, `./task fix` or `./task e2e`: the dev ran the gates, and CI runs them again on the PR. Talk caveman, also in the verdict comment (overrides caveman's plain-prose rule for persisted text). You get: issue `<n>`, branch `<b>`, gate `<gate>`. No PR exists yet: the orchestrator opens it after every gate says GO.

Gates:
- `code`: every ticket, one reviewer (`senior-developer`; `ui-designer` for frontend-only diffs). Covers all checklists below except the deep security review.
- `security` (`secops`): only when `.claude/scripts/review-gates.sh` asks for it (ticket labelled security, or the diff touches auth, policies, middleware, config, routes, uploads, dependencies).

1. **Context**:
   - `gh issue view <n> --json body` for the ACs.
   - `git fetch origin <b>`
   - `git diff --stat origin/main...origin/<b>`, then `git diff origin/main...origin/<b> -- . ':!*.lock' ':!*package-lock.json'`.
   - **Re-review** (the prompt says `since <old sha>` and lists the earlier findings): read only `git diff <old sha>..origin/<b>`. Check that each earlier finding is fixed and that the fix broke nothing. Do not review the whole branch again and do not raise new findings on code that did not change.
2. **Impact**: for a changed public symbol with callers outside the diff, `graphify affected "<symbol>"` (or `graphify explain`) shows them faster than grep. Open full files only where the diff leaves doubt: `git show origin/<b>:<path>`.
3. **Check** the diff against the checklists below (gate `code`: all that apply to the changed area; gate `security`: the rules in the `secops` agent definition).
4. **Verdict**:
   - **CHANGES** only for a real defect: a bug, an AC without a test, a security hole, a rule violation, broken layering, a visible deviation from the design. Each finding names the file and line, what breaks, and the concrete fix.
   - Not blocking, list as `optional`: style, naming taste, extra tests for cases that existing tests already cover, refactoring ideas, anything outside the ticket's scope.
   - Unsure? Verify before claiming: read the code. A finding you could not confirm is `optional`.
5. **Post** exactly one comment on the ticket: `gh issue comment <n> --body-file <tmp>`:
   ```
   REVIEW <gate> @ <short sha>: GO | CHANGES
   1. path/file.php:42: problem. Fix: concrete fix.
   optional: ...
   ```
6. **Label the ticket**: `gh issue edit <n> --add-label review:<gate>-go --remove-label review:<gate>-changes`, or the reverse.
7. **Report** to the orchestrator (max 10 lines): verdict and the numbered blocking findings.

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
