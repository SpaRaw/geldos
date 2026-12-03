# Blocks git push and writing GitHub/GitLab CLI calls of the Cursor agent (beforeShellExecution).
$in = [Console]::In.ReadToEnd()
if ($in -match '\bgit\b[^;&|"]*\spush\b' -or $in -match '\bgh\s+(pr|release|api|repo|issue)\b' -or $in -match '\bglab\b') {
  Write-Output '{"continue": true, "permission": "deny", "user_message": "Push, PRs und Issues sind global gesperrt.", "agent_message": "git push, PRs und Issues sind verboten. Arbeite nur lokal auf dem Feature-Branch weiter und melde dem Nutzer, was fertig ist."}'
  exit 0
}
Write-Output '{"continue": true}'
