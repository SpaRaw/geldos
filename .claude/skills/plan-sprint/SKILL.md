---
name: plan-sprint
description: "Plan and run a Geldos sprint for 5 parallel dev agents. Input is a requirements file, requirement text from the chat, or existing GitHub issues. Planning runs on Opus (xhigh); orchestration, development and reviews run on Sonnet or Haiku in the background."
argument-hint: "[path/to/requirements.md | issues | free text]  (empty = Requirements.md + open issues)"
disable-model-invocation: true
---

# /plan-sprint

Hand off fast. Do not plan yourself. Talk caveman.

1. Build the input descriptor from `$ARGUMENTS`:
   - Path to an existing file: `file:<path>`.
   - The word `issues`: `issues` (plan only from open GitHub issues, including hand-made ones).
   - Other text: save it verbatim to `.claude/sprints/input-<YYYYMMDD-HHMM>.md`, then use `file:<that path>`.
   - Empty, but the user gave requirements earlier in this chat: copy the user's own requirement text verbatim (not your summary) to that file, then use `file:<path>`.
   - Empty otherwise: `default` (Requirements.md + open GitHub issues).
2. Start the orchestrator in the background:
   `Agent(subagent_type: "sprint-orchestrator", run_in_background: true, description: "Sprint run", prompt: "Run the sprint. Input: <descriptor>.")`
3. Reply in one or two lines: sprint started in background. Progress shows on GitHub (milestone `Sprint N`, labels `lane:*`, `status:*`, `review:*`). The final report arrives here.
