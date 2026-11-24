---
name: review-workflow
description: "Geldos review protocol for a ticket's feature branch (before any PR exists): one code gate, a security gate only for security-relevant diffs, verdict GO/CHANGES on the issue. Also holds the checklists a dev self-checks before pushing. Preloaded into role agents; follow when told to review."
user-invocable: false
---

# Review one ticket branch

Read-only. Never edit, commit or push. Never run `./task setup`, `./task check`, `./task fix` or `./task e2e`: the dev ran the gates, and CI runs them again on the PR. Talk caveman, also in the verdict comment (overrides caveman's plain-prose rule for persisted text). You get: issue `<n>`, branch `<b>`, gate `<gate>`. No PR exists yet: the orchestrator opens it after every gate says GO.

Gates:
- `code`: every ticket, one reviewer (`senior-developer`; `ui-designer` for frontend-only diffs). Covers all `review-checklists` except the deep security review.
- `security` (`secops`): only when `.claude/scripts/review-gates.sh` asks for it (ticket labelled security, or the diff touches auth, policies, middleware, config, routes, uploads, dependencies).

1. **Context**:
   - `gh issue view <n> --json body` for the ACs.
   - `<base>` is the ticket's base branch: `sprint/<n>` (or `batch/...`) from the prompt, default `main`.
   - `git fetch origin <b> <base>`
   - `git diff --stat origin/<base>...origin/<b>`, then `git diff origin/<base>...origin/<b> -- . ':!*.lock' ':!*package-lock.json'`.
   - **Re-review** (the prompt says `since <old sha>` and lists the earlier findings): read only `git diff <old sha>..origin/<b>`. Check that each earlier finding is fixed and that the fix broke nothing. Do not review the whole branch again and do not raise new findings on code that did not change.
2. **Impact**: for a changed public symbol with callers outside the diff, `graphify affected "<symbol>"` (or `graphify explain`) shows them faster than grep. Open full files only where the diff leaves doubt: `git show origin/<b>:<path>`.
3. **Check** the diff against the `review-checklists` (gate `code`: all that apply to the changed area; gate `security`: the rules in the `secops` agent definition).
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
