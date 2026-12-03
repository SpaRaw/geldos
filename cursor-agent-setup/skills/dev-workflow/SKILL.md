---
name: dev-workflow
description: "Implement loop for one sprint ticket in any project: own local feature branch in its own worktree, tests first when the project has tests, wiring, self-check, the project's own gates, local commits for review. Never pushes. Follow when told to implement, fix or rebase a ticket."
---

# Implement one ticket

Work only in the worktree from your task. **One ticket = one feature branch.** Never put two tickets on one branch. **Never push, never open a PR, never touch an issue tracker.** You commit locally; the owner merges.

Style: write code per `ponytail` (full), comments and reports per `caveman`.
- Code: smallest complete change. Reuse the codebase, stdlib or an installed dependency before new code. No option, abstraction or config nobody asked for. Project rules win over ponytail.
- Report and every new code comment: caveman. A code comment says only the why, in one line. Do not rewrite existing comments. Docs stay plain English (or the project's doc language).

Cost: every turn resends your whole context, so turns and context size are the bill.
- Checks and tests run in the foreground. No background polling loops or sleeps.
- Locate first (`grep -n`, file search), then read only the lines you need. No dumps of whole large files. Long output: `| tail -n 60`.
- Independent calls (reads, greps, tests) go in one message.

1. **Setup**:
   - `cd <worktree>`. Check `git branch --show-current` is your ticket branch.
   - Run the project's setup command once if it has one (from `AGENTS.md`, `CLAUDE.md`, `README`, `Makefile`, `package.json`, `composer.json`, …), e.g. `npm ci`. Nothing found: skip.
2. **Read the ticket** file from your task and the project conventions (`AGENTS.md`, `CLAUDE.md`, `.cursor/rules/`, `CONTRIBUTING*`) once, briefly. Project rules win over this workflow, except: never push.
3. **Explore**, briefly. Find the closest existing feature and copy its structure.
4. **Implement per AC**:
   - **Project has tests** (ticket or plan says `has_tests`, or you find test files / test config / a test script): TDD. For each AC write the test first, run only that test, see it fail for the right reason, write minimal code to pass, refactor while green. Use the project's framework, folders and style. Extend existing test files where they fit.
   - **Project has no tests**: do not create tests, test frameworks or test config. Verify each AC by running the code where possible (build, script, CLI call) and say how in the report.
5. **Wire**: the feature must be reachable: route, nav entry, registration, config, translations, whatever the project uses. An unreachable feature is not done.
6. **Self-check**: go through the checklists in `review-workflow` (Always, plus Backend / API and Frontend / UI as the diff needs) against your own `git diff <base>...HEAD`. Fix what is missing now: every finding a reviewer makes later costs a full fix round.
7. **Gates**, once, when the work is complete: the project's own formatter, linter, type check, tests and build, as its docs or scripts define them (e.g. `npm run lint && npm test && npm run build`). Fix and re-run until green; after a failure re-run only what failed while fixing. Never weaken config, thresholds or tests. Never add ignores or casts to silence a rule. A rule blocks a valid design? Stop and report it. No gates defined: say so.
8. **Commit**:
   - Conventional Commits, e.g. `feat(export): add csv export (T12)`. Small, meaningful commits are fine.
   - The base branch moved on (`git log HEAD..<base>` not empty)? `git rebase <base>`, then re-run the gates touched by the new changes.
   - No `git push`. Nothing leaves this machine.
9. **Report** (max 12 lines):
   ```
   Branch: feat/<id>-<slug> @ <short sha>
   Summary: what changed
   AC→tests: AC1 → path::test_x, ... | project has no tests: AC1 verified by <how>
   Wiring: route / nav / config
   Gates: <commands> green | none defined
   Risks: ... | none
   ```

## Fix round (review findings, via message)
- Fix every blocking finding on the **same branch**, and nothing else. Add a regression test where behavior changed and the project has tests.
- Re-run the gates. Commit. Report again with the new SHA and `fixed: 1 ..., 2 ...`.

## Rebase request
`git rebase <base>` in your worktree. Resolve conflicts keeping both intents. Re-run the gates. Commit if needed. Report the new SHA. No push.
