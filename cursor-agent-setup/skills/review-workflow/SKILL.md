---
name: review-workflow
description: "Review protocol for a sprint ticket's local feature branch in any project: one code gate, a security gate only for security-relevant diffs, verdict GO/CHANGES written to a local file. Also holds the checklists a dev self-checks before committing. Follow when told to review."
---

# Review one ticket branch

Read-only. Never edit, commit, push, merge or switch branches in the main checkout. Never run setup, formatters or the full gates: the dev ran them. Talk caveman, also in the verdict file. You get: ticket id and file, branch `<b>`, SHA, base `<base>`, gate `<gate>`, verdict file path.

Gates:
- `code`: every ticket, one reviewer (`senior-developer`; `ui-designer` for frontend-only diffs). Covers all checklists below except the deep security review.
- `security` (`secops`): only when `scripts/review-gates.sh` in this skill folder asks for it (ticket marked security, or the diff touches auth, permissions, middleware, config, routes, uploads, dependencies, CI, or adds something that looks like a secret).

1. **Context**:
   - Read the ticket file for the ACs.
   - `git diff --stat <base>...<b>`, then `git diff <base>...<b> -- . ':!*.lock' ':!package-lock.json' ':!pnpm-lock.yaml' ':!yarn.lock'`.
   - **Re-review** (the prompt says `since <old sha>` and lists earlier findings): read only `git diff <old sha>..<b>`. Check that each earlier finding is fixed and that the fix broke nothing. Do not review the whole branch again and do not raise new findings on code that did not change.
2. **Impact**: for a changed public symbol with callers outside the diff, grep for its callers. Open full files only where the diff leaves doubt: `git show <b>:<path>`.
3. **Check** the diff against the checklists below (gate `code`: all that apply to the changed area; gate `security`: the rules in the `secops` agent definition) and against the project's own conventions (`AGENTS.md`, `CLAUDE.md`, `.cursor/rules/`).
4. **Verdict**:
   - **CHANGES** only for a real defect: a bug, an AC without a test (when the project has tests), a security hole, a rule violation, broken layering, a visible deviation from the project's design.
   - Not blocking, list as `optional`: style, naming taste, extra tests for cases that existing tests already cover, refactoring ideas, anything outside the ticket's scope.
   - Unsure? Verify before claiming: read the code. A finding you could not confirm is `optional`.
5. **Write** the verdict file (overwrite):
   ```
   REVIEW <gate> @ <short sha>: GO | CHANGES
   1. path/file:42: problem. Fix: concrete fix.
   optional: ...
   ```
6. **Report** to the orchestrator (max 10 lines): verdict and the numbered blocking findings.

# Checklists

The dev self-checks these before committing. The `code` reviewer verifies them. One list, so a review finds only what the dev missed.

## Always
- Project has tests: every AC has a test that would fail without the change, and the dev report says the gates are green. Project has no tests: no new test setup was added, and the report says how each AC was verified.
- The feature is wired in and reachable.
- No escape hatches: lint or type ignores, unsafe casts, non-null assertions to silence errors, skipped tests, lowered thresholds.
- One ticket per branch. No unrelated changes. No dead code.
- User-facing strings follow the project's i18n setup if it has one.
- Security baseline: every resource authorized (no access to another user's data by ID), every input validated at the boundary, no secrets or personal data in code, fixtures or logs.
- Nothing was pushed (`git status -sb` shows no upstream for the branch).

## Backend / API
- Layers as the project defines them. Thin controllers or handlers, business logic in its own place.
- Tests per endpoint (when the project has tests): unauthenticated, forbidden (other user), not found, invalid input per rule, happy path with response shape and side effects.
- Money and other exact values never as float.
- No N+1 queries, lists paginated, no unbounded queries.
- Responses leak no internal fields (passwords, tokens, other users' emails). Mass assignment guarded.
- Migrations reversible, foreign keys with explicit delete behavior, indexes on foreign keys and filter columns.
- Auth-like routes rate limited.

## Frontend / UI
- Matches the project's design docs or existing screens (layout, copy, components).
- Design tokens and existing components, no hard-coded colors or one-off values where a token exists.
- Every component has its states: default, hover, focus-visible, disabled, loading, empty, error.
- Accessibility (WCAG AA): keyboard reachable, visible focus, labels and screen-reader names, contrast at least 4.5:1, no color-only meaning, live regions for async results. Touch targets at least 44 px.
- Mobile first: 320 px wide without overflow. No layout shift on load. Longer translations do not truncate.
- Tests (when the project has them) assert the user-visible outcome by role or label.
