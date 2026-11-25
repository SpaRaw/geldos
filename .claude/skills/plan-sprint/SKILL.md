---
name: plan-sprint
description: "Plan and run a Geldos sprint for 3 parallel dev agents: few, substantial tickets (vertical slices, small fixes bundled), one feature branch per ticket, merged into the sprint branch `sprint/<s>`; one PR from the sprint branch into main for the owner to merge. Input is a requirements file, requirement text from the chat, existing GitHub issues, or resume. Planning runs on Opus (high); orchestration, development and reviews run on Sonnet in the background."
argument-hint: "[path/to/requirements.md | issues | resume | free text]  (empty = Requirements.md + open issues)"
disable-model-invocation: true
---

# /plan-sprint

Hand off fast. Do not plan yourself. Talk caveman.

Sprint shape (the `project-manager` agent holds the full rules; pass nothing that contradicts them):
- 3 lanes, 4-8 tickets per sprint.
- A ticket is a vertical slice the user can see end to end (migration + API + UI + tests), about 1 h of agent work. Never one backend ticket plus one frontend ticket for the same feature.
- Small bugs, chores and polish in the same context go into one bundle ticket that closes them all.
- The requirement text asks for many tiny tickets? Keep the text verbatim: the PM bundles them.
- Open `needs:decision` items stall a lane mid-sprint. Before a new sprint (not `resume`), run `gh issue list --label needs:decision --state open --json number,title --jq '.[] | "#\(.number) \(.title)"'`. Any hits? List them in your reply, so the owner can answer them while the sprint runs.

1. Build the input descriptor from `$ARGUMENTS`:
   - Path to an existing file: `file:<path>`.
   - The word `issues`: `issues` (plan only from open GitHub issues, including hand-made ones).
   - The word `resume`: `resume`. Continue the current sprint after the owner merged PRs. This rebases conflicting PRs and starts tickets that were waiting.
   - Other text: save it verbatim to `.claude/sprints/input-<YYYYMMDD-HHMM>.md`, then use `file:<that path>`.
   - Empty, but the user gave requirements earlier in this chat: copy the user's own requirement text verbatim (not your summary) to that file, then use `file:<path>`.
   - Empty otherwise: `default` (Requirements.md + open GitHub issues).
2. Start the orchestrator in the background:
   `Agent(subagent_type: "sprint-orchestrator", run_in_background: true, description: "Sprint run", prompt: "Run the sprint. Input: <descriptor>.")`
3. Reply in a few lines: sprint started in background. Progress shows on GitHub (milestone `Sprint N`, labels `lane:*`, `status:*`, `review:*`). The sprint PR into main arrives assigned to the owner (never auto-merged). The final report arrives here.
