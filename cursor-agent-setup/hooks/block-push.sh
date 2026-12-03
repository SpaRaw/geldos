#!/usr/bin/env bash
# Blocks git push and writing GitHub/GitLab CLI calls of the Cursor agent (beforeShellExecution).
input=$(cat)
if printf '%s' "$input" | grep -Eq '\bgit\b[^;&|"]*[[:space:]]push\b|\bgh[[:space:]]+(pr|release|api|repo|issue)\b|\bglab\b'; then
  echo '{"continue": true, "permission": "deny", "user_message": "Push, PRs und Issues sind global gesperrt.", "agent_message": "git push, PRs und Issues sind verboten. Arbeite nur lokal auf dem Feature-Branch weiter und melde dem Nutzer, was fertig ist."}'
  exit 0
fi
echo '{"continue": true}'
