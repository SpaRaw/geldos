---
name: dev-workflow
description: "Geldos implement loop for one GitHub issue: own feature branch, TDD, wiring, self-check, gates, push branch for review (no PR). Preloaded into role agents; follow when told to implement, fix or rebase a ticket."
user-invocable: false
---

# Implement one ticket

Work in your own worktree. **One ticket = one feature branch.** Never put two tickets on one branch. Never reuse a branch. The ticket branch is cut from its base branch `sprint/<s>` (or `batch/...`), given in your task; default `main`. Below, `<base>` is that branch. **Never open a PR**, never merge: the orchestrator merges into the sprint branch after all gates GO.

Style: write code per `ponytail` (full), comments and reports per `caveman`.
- Code: smallest complete change. Reuse the codebase, stdlib or an installed dependency before new code. No option, abstraction or config nobody asked for. Repo rules win over ponytail: a red test first for every AC (also trivial ones), layers, strict settings.
- Every `gh` comment, the report and every new code comment: caveman, even though they persist (overrides caveman's plain-prose rule for persisted text). A code comment says only the why, in one line. Do not rewrite existing comments. Docs stay plain English.

Cost: every turn resends your whole context, so turns and context size are the bill.
- `./task check`, `./task e2e` and tests run in the foreground with Bash `timeout: 600000` (check takes ~3 min, e2e ~2.5 min). Never `run_in_background`, `&`, `until` or `sleep` polls, `Monitor`: each poll is a full-context turn.
- Locate first (`graphify`, `grep -n`), then read only the lines you need (`Read` with `offset`/`limit`). No `cat` of whole files. Long output: `| tail -n 60`.
- Independent calls (reads, greps, tests) go in one message.

1. **Setup**:
   - `./task setup`: deps, `.env`, knowledge graph. Once per worktree.
   - `git fetch origin <base> && git switch -c <feat|fix|chore>/<n>-<slug> origin/<base>`, e.g. `feat/12-recurring-transactions`.
   - Prefix every `./task check` and `./task fix` with `BASE=origin/<base>`, so they diff against the base branch.
2. **Read the ticket**:
   - `gh issue view <n> --json title,body,labels`
   - `gh issue edit <n> --add-label status:in-progress --remove-label status:ready`
3. **Explore**, briefly. Find the closest existing feature and copy its structure.
   - You know the file: read it.
   - Cross-file questions (who calls this, what breaks when I change it, how two parts connect): `graphify explain "<Class>"`, `graphify affected "<symbol>"`, `graphify path "<A>" "<B>"`, `graphify query "<topic>" --budget 1500`. One graph answer replaces many greps.
   - The ticket changes visible UI: load the `nocturne-ui` skill before writing components.
4. **TDD per AC**. Repeat for each AC:
   - Write the test. Run only that test: `./task be-test --filter=X` or `./task fe-test <path>`. It must fail for the right reason.
   - Write minimal code to pass. Refactor while green.
   - Backend: `tests/Unit` for Domain/Actions (no DB), `tests/Feature` for HTTP. Add `#[CoversClass]`.
   - Frontend: Testing Library by role/label, MSW for API. Assert the user-visible outcome.
   - Do not run `./task check` inside this loop.
5. **Wire**: the feature must be reachable: API route, SPA route + nav entry, provider binding, scheduler entry, i18n keys DE + EN. An unreachable feature is not done.
6. **Self-check**: go through the checklists in `review-checklists` (Always, plus Backend / API and Frontend / UI as the diff needs) against your own `git diff origin/<base>`. Fix what is missing now: every finding a reviewer makes later costs a full fix round.
7. **Gates**, once, when the work is complete:
   - `./task fix` formats the files you changed (seconds).
   - `./task check` runs the gates of the areas you changed (backend, frontend or both). Fix and re-run until green.
   - Backend or frontend code changed: `E2E_PORT=<port from your task> ./task e2e`. Red: fix, then re-run only the failures with `./task e2e --last-failed`. A changed journey needs its spec updated in the same ticket.
   - Never weaken config, thresholds or tests. Never add ignores or casts to silence a rule. A rule blocks a valid design? Stop and report it.
8. **Push for review**:
   - Commit with Conventional Commits, e.g. `feat(ledger): add recurring transactions (#12)`.
   - Run `git fetch origin && git rebase origin/<base>`. The rebase pulled in changes to files or areas you touch? Run `./task check` and the E2E run again.
   - `git push -u origin HEAD`
   - `gh issue edit <n> --add-label status:review --remove-label status:in-progress`
   - Branch pushes run no CI (Actions minutes are capped); CI runs on the sprint PR. Your local gates are the gate. Cannot run part of them locally (e.g. Docker down)? Say so in the report.
9. **Report** (max 12 lines):
   ```
   Branch: feat/<n>-<slug> @ <short sha>
   Summary: what changed (for the PR body)
   AC→tests: AC1 → tests/Feature/...::test_x, ...
   Wiring: route / nav / provider
   Gates: ./task check green · e2e <passed>/<total> | not needed
   Risks: ... | none
   ```

## Fix round (review findings or red PR CI, via message)
- Fix every blocking finding on the **same branch**, and nothing else. Red CI: reproduce the failing job locally first (`./task be-test`, `./task fe-test`, `./task e2e <spec>`), so you do not push guesses at CI. Add a regression test where behavior changed.
- Run `./task fix` and `./task check`, plus the affected E2E specs when UI or API behavior changed. Then push new commits (no force push needed).
- Comment on the ticket: `gh issue comment <n> --body "fixed: 1 ..., 2 ..."`.
- Report again with the new SHA.

## Merge into sprint (via message, after all gates GO)
Work in your worktree, on your ticket branch's merge, not on the ticket branch itself.
- `git fetch origin <base> && git switch --detach origin/<base> && git merge --no-ff <ticket branch> -m "Merge #<n> <title>"`. Conflicts: resolve keeping both intents.
- `BASE=origin/<base> ./task check` (plus the affected E2E specs when code changed). Red: fix on the ticket branch, report back instead of pushing.
- Green: `git push origin HEAD:<base>`. Rejected (another ticket merged first)? Fetch, merge again, re-run the check, push again.
- Report the merge SHA and the `Gates:` line.

## Rebase request
`git fetch origin && git rebase origin/<base>`
Resolve conflicts keeping both intents. Run `./task check`. Then `git push --force-with-lease`. Force push is allowed only on your own ticket branch.
- Started fresh in a new worktree for an existing branch? First run `./task setup`, then `git fetch origin <branch> && git switch <branch>`.
