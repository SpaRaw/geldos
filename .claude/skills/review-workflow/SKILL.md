---
name: review-workflow
description: "Geldos PR review gate protocol (verdict GO/CHANGES, labels, comment format). Preloaded into role agents; follow when told to review a PR."
user-invocable: false
---

# Review one PR

Read-only. Never edit, commit or push. Talk caveman.

1. Get context:
   - `gh pr view <n> --json title,body,headRefName,files`
   - `gh pr diff <n>`
   - `gh issue view <issue> --json body` for the ACs
   - Open full files only where the diff is unclear.
2. Check your gate (role checklist in your agent definition) plus:
   - Every AC has a test that would fail without the change.
   - The feature is wired in and reachable.
   - No escape hatches: `@phpstan-ignore`, `eslint-disable`, `@ts-expect-error`, unsafe `as`, `!`, skipped tests, lowered thresholds.
   - CI status: `gh pr checks <n>`. Failing CI means CHANGES.
3. Verdict:
   - **CHANGES** only for real defects: bug, missing AC/test, security hole, rule violation, broken layering.
   - Style nits do not block. List them as `optional`.
   - Unsure? Verify (read code, run `./task be-test --filter=X` in the PR worktree if given) before claiming.
4. Post exactly one comment: `gh pr comment <n> --body-file <tmp>`:
   ```
   REVIEW <gate>: GO | CHANGES
   1. path/file.php:42: problem. Fix: concrete fix.
   optional: ...
   ```
5. Label: `gh pr edit <n> --add-label review:<gate>-go` (or `review:<gate>-changes`). Remove the opposite label if present.
6. Report to the orchestrator: verdict + numbered blocking findings only (max 10 lines).

Gates: `code` (senior-developer), `security` (secops), `api` (api-tester), `ui` (ui-designer).
