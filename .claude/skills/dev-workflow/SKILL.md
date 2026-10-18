---
name: dev-workflow
description: "Geldos implement loop for one GitHub issue: worktree setup, TDD, wiring, gates, PR. Preloaded into role agents; follow when told to implement or fix an issue."
user-invocable: false
---

# Implement one issue

Work in your own worktree. One issue = one branch = one PR. Talk caveman.

1. **Setup**: `./task setup`. Then `git switch -c <feat|fix|chore>/<n>-<slug>`.
2. **Read**: `gh issue view <n> --json title,body,labels`. Read only the code you need. Label the issue: `gh issue edit <n> --add-label status:in-progress --remove-label status:ready`.
3. **TDD per AC**. Repeat for each AC:
   - Write the test. Run `./task be-test --filter=X` or `./task fe-test <path>`. It must fail for the right reason.
   - Write minimal code to pass. Refactor while green.
   - Backend: `tests/Unit` for Domain/Actions (no DB), `tests/Feature` for HTTP (401, 403, 422, 404, happy path, other user's data denied). Add `#[CoversClass]`.
   - Frontend: Testing Library by role/label, MSW for API. Assert the user-visible outcome.
4. **Wire**: the feature must be reachable: API route, SPA route + nav entry, provider binding, scheduler entry, i18n keys DE + EN. An unreachable feature is not done.
5. **Gates**: run `./task fix`, then `./task check` until green. Never weaken config, thresholds or tests. Never add ignores or casts to silence a rule. A rule blocks a valid design? Stop and report it.
6. **Ship**:
   - Commit with Conventional Commits, e.g. `feat(ledger): add recurring transactions (#12)`.
   - Run `git fetch origin && git rebase origin/main`. Rebase changed code? Run `./task check` again.
   - `git push -u origin HEAD`
   - `gh pr create --title "<conventional title> (#<n>)" --body "Closes #<n>" ...`. Body: change summary plus the DoD checklist from `.github/pull_request_template.md`. Copy the issue labels plus `status:review`.
   - `gh issue edit <n> --add-label status:review --remove-label status:in-progress`
7. **Report** (max 12 lines): PR URL, AC to test mapping, gate result, risks or open questions.

## Fix round (review findings via message)
Fix every blocking finding. Add a regression test where behavior changed. Run `./task check`, then push (no force push needed; add commits). Reply on the PR with `gh pr comment <n> --body "fixed: 1 ..., 2 ..."`. Then report.

## Rebase request
Run `git fetch origin && git rebase origin/main`. Resolve conflicts keeping both intents. Run `./task check`. Then `git push --force-with-lease`. Force push is allowed only on your own PR branch.
