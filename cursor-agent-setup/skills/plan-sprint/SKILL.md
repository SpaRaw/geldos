---
name: plan-sprint
description: "Plan and run a sprint in any git project for 3 parallel dev subagents: few, substantial tickets (vertical slices, small fixes bundled), one local feature branch per ticket, review gates, no push, no PRs, no issue tracker. Input is requirement text from the chat, or resume."
disable-model-invocation: true
---

# /plan-sprint

Hand off fast. Do not plan yourself. Talk caveman.

Works in any git repository. Requirements come only from this chat. No issue tracker, no GitHub, no push, no PR: every ticket ends as a local feature branch with commits that the owner merges.

Sprint shape (the `project-manager` subagent holds the full rules; pass nothing that contradicts them):
- 3 lanes, 4-8 tickets per sprint.
- A ticket is a vertical slice the user can see end to end (data + logic + UI + tests where the project has tests), about 1-3 h of agent work. Never one backend ticket plus one frontend ticket for the same feature.
- Small bugs, chores and polish in the same context go into one bundle ticket.
- The requirement text asks for many tiny tickets? Keep the text verbatim: the PM bundles them.

1. **Preflight** (any failure: stop and say why):
   - `git rev-parse --show-toplevel` works (inside a git repo).
   - `SPRINT_DIR="$(git rev-parse --path-format=absolute --git-common-dir)/sprint"`. It lives inside `.git`, so nothing is ever committed and every worktree sees it. `mkdir -p "$SPRINT_DIR"`.
   - Open decisions of the last sprint (`decisions` with `"answer": null` in the newest `$SPRINT_DIR/sprint-*.json`)? List them in your reply, so the owner can answer them in chat.
2. **Build the input descriptor** from the text after `/plan-sprint`:
   - The word `resume`: `resume`. Continue the current sprint after the owner merged branches or answered decisions. Copy any decision answers the user gave in this chat verbatim into `$SPRINT_DIR/answers-<YYYYMMDD-HHMM>.md` first.
   - Other text: save it verbatim to `$SPRINT_DIR/input-<YYYYMMDD-HHMM>.md`, then use `file:<that path>`.
   - Empty, but the user gave requirements earlier in this chat: copy the user's own requirement text verbatim (not your summary) to that file, then use `file:<path>`.
   - Empty otherwise: ask the user for the requirements in one line and stop. There is no default source.
3. **Start the `sprint-orchestrator` subagent** with the prompt: `Run the sprint. Input: <descriptor>. SPRINT_DIR=<path>. Base branch: <current branch>.`
4. **Reply** in a few lines when it reports: finished ticket branches (ready for the owner to merge locally, in suggested order), blocked tickets, open decisions, and the hint: after merging or answering, run `/plan-sprint resume`.
