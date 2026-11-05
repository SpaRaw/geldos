---
name: dev-workflow
description: "Geldos implement loop for one GitHub issue: own feature branch, graphify-first exploration, TDD, wiring, gates, push branch for review (no PR). Preloaded into role agents; follow when told to implement, fix or rebase a ticket."
user-invocable: false
---

# Implement one ticket

Work in your own worktree. **One ticket = one feature branch.** Never put two tickets on one branch. Never reuse a branch. **Never open a PR**: the orchestrator opens it once the ticket is finished (all gates GO). Talk caveman.

1. **Setup**:
   - `./task setup`: deps, `.env`, knowledge graph.
   - `git switch -c <feat|fix|chore>/<n>-<slug>`, e.g. `feat/12-recurring-transactions`.
2. **Read the ticket**:
   - `gh issue view <n> --json title,body,labels`
   - `gh issue edit <n> --add-label status:in-progress --remove-label status:ready`
3. **Explore with the graph first** (before any grep or file read):
   - `graphify query "<what the ticket touches>" --budget 1500`
   - `graphify explain "<Class or component>"`: callers, imports, file:line.
   - `graphify path "<A>" "<B>"`: how two parts connect.
   - `graphify affected "<symbol you will change>"`: impact radius.
   Read raw files only at the lines the graph pointed to. Use `GRAPH_REPORT.md` only for broad architecture questions.
4. **TDD per AC**. Repeat for each AC:
   - Write the test. Run `./task be-test --filter=X` or `./task fe-test <path>`. It must fail for the right reason.
   - Write minimal code to pass. Refactor while green.
   - Backend: `tests/Unit` for Domain/Actions (no DB), `tests/Feature` for HTTP (401, 403, 422, 404, happy path, other user's data denied). Add `#[CoversClass]`.
   - Frontend: Testing Library by role/label, MSW for API. Assert the user-visible outcome.
5. **Wire**: the feature must be reachable: API route, SPA route + nav entry, provider binding, scheduler entry, i18n keys DE + EN. An unreachable feature is not done. Check it: `graphify update . && graphify explain "<new class>"` shows its route, nav or provider link.
6. **Gates**: run `./task fix`, then `./task check` until green. Both rebuild the graph. Never weaken config, thresholds or tests. Never add ignores or casts to silence a rule. A rule blocks a valid design? Stop and report it.
7. **Push for review**:
   - Commit with Conventional Commits, e.g. `feat(ledger): add recurring transactions (#12)`.
   - Run `git fetch origin && git rebase origin/main`. Rebase changed code? Run `./task check` again.
   - `git push -u origin HEAD`
   - `gh issue edit <n> --add-label status:review --remove-label status:in-progress`
   - Branch pushes run no CI (Actions minutes are capped); CI runs once the PR exists. Your `./task check` is the gate. Cannot run part of it locally (e.g. Docker down)? Trigger CI on the branch once: `gh workflow run ci.yml --ref <branch>`, then `gh run watch <id> --exit-status`, and say so in the report.
8. **Report** (max 12 lines):
   ```
   Branch: feat/<n>-<slug> @ <short sha>
   Summary: what changed (for the PR body)
   AC→tests: AC1 → tests/Feature/...::test_x, ...
   Wiring: route / nav / provider
   Gates: ./task check green
   Graph: graphify commands you ran
   Risks: ... | none
   ```

## Fix round (review findings or red PR CI, via message)
- Fix every blocking finding on the **same branch**. Red CI: reproduce the failing job locally first (`./task be-test`, `./task fe-test`, `./task e2e`), so you do not push guesses at CI. Add a regression test where behavior changed.
- Run `./task check`, then push new commits (no force push needed).
- Comment on the ticket: `gh issue comment <n> --body "fixed: 1 ..., 2 ..."`.
- Report again with the new SHA.

## Rebase request
`git fetch origin && git rebase origin/main`
Resolve conflicts keeping both intents. Run `./task check`. Then `git push --force-with-lease`. Force push is allowed only on your own ticket branch.
- Started fresh in a new worktree for an existing branch? First run `./task setup`, then `git fetch origin <branch> && git switch <branch>`.
