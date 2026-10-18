---
name: review-workflow
description: "Geldos review gate protocol for a ticket's feature branch (before any PR exists): graphify impact check, verdict GO/CHANGES on the issue, review labels. Preloaded into role agents; follow when told to review."
user-invocable: false
---

# Review one ticket branch

Read-only. Never edit, commit or push. Talk caveman. You get: issue `<n>`, branch `<b>`, gate `<gate>`. No PR exists yet: the orchestrator opens it after every gate says GO.

1. **Context**:
   - `gh issue view <n> --json body` for the ACs
   - `git fetch origin <b>`
   - `git diff --stat origin/main...origin/<b>`, then `git diff origin/main...origin/<b>`
2. **Impact via graph** (main checkout graph = current `main`):
   - Run `graphify explain "<changed class/component>"` and `graphify affected "<changed symbol>"` for each changed public symbol.
   - Check that callers, routes and tests outside the diff still fit.
   - Open full files only where the diff and the graph leave doubt: `git show origin/<b>:<path>`.
3. **Check your gate** (role checklist in your agent definition) plus:
   - Every AC has a test that would fail without the change.
   - The feature is wired in and reachable.
   - No escape hatches: `@phpstan-ignore`, `eslint-disable`, `@ts-expect-error`, unsafe `as`, `!`, skipped tests, lowered thresholds.
   - One ticket per branch. No unrelated changes.
   - CI for the branch head: `gh run list --branch <b> --limit 1 --json status,conclusion,headSha`. Failing CI means CHANGES. Pending means note it; the orchestrator waits.
4. **Verdict**:
   - **CHANGES** only for real defects: bug, missing AC/test, security hole, rule violation, broken layering.
   - Style nits do not block. List them as `optional`.
   - Unsure? Verify before claiming: read the code, ask the graph.
5. **Post** exactly one comment on the ticket: `gh issue comment <n> --body-file <tmp>`:
   ```
   REVIEW <gate> @ <short sha>: GO | CHANGES
   1. path/file.php:42: problem. Fix: concrete fix.
   optional: ...
   ```
6. **Label the ticket**: `gh issue edit <n> --add-label review:<gate>-go --remove-label review:<gate>-changes`, or the reverse.
7. **Report** to the orchestrator (max 10 lines): verdict, numbered blocking findings, and a `Graph:` line with the commands you ran.

Gates: `code` (senior-developer), `security` (secops), `api` (api-tester), `ui` (ui-designer).
