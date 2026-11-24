#!/usr/bin/env bash
# Decides which review gates a ticket branch needs, so reviews run only where they find something.
# Usage: .claude/scripts/review-gates.sh <issue> <branch> [base]
# Base is the ticket's base branch (default main). Prints one line per gate: "<gate> <agent>". A "note:" line explains why the security gate runs.
#
# - code: always, one reviewer. Frontend-only diffs go to ui-designer, everything else to senior-developer.
# - security: only for a ticket labelled security, a diff that touches security-relevant paths,
#   or added lines that look like a secret.
set -euo pipefail

issue="${1:?usage: review-gates.sh <issue> <branch>}"
branch="${2:?usage: review-gates.sh <issue> <branch>}"
range="origin/${3:-main}...origin/${branch}"

files="$(git diff --name-only "$range")"

touches() { grep -qE "$1" <<<"$files"; }

reviewer=senior-developer
if ! touches '^backend/' && touches '^frontend/'; then
    reviewer=ui-designer
fi
echo "code $reviewer"

reason=""
if gh issue view "$issue" --json labels --jq '.labels[].name' | grep -qxE 'security|type:security'; then
    reason="ticket is labelled security"
elif touches '^backend/app/(Policies|Http/Middleware|Http/RateLimiting)/|^backend/app/Http/FrontendOrigin\.php$'; then
    reason="authorization, middleware or rate limiting changed"
elif touches '^backend/(config|bootstrap)/|^backend/routes/|^backend/\.env\.example$|^docker/|^\.github/workflows/|^frontend/vite/'; then
    reason="config, routes, headers or deploy wiring changed"
elif touches '^backend/app/.*(Auth|Login|Logout|Register|Password|TwoFactor|Totp|Recovery|Token|Session|Upload|Avatar|Receipt|Invite|FriendLink)'; then
    reason="identity, token or upload code changed"
elif touches '^(backend/composer|frontend/package)\.json$'; then
    reason="dependencies changed"
elif git diff "$range" -- . ':!*.lock' ':!*package-lock.json' \
    | grep -E '^\+[^+]' \
    | grep -qEi '(password|secret|api[_-]?key|token|private key|BEGIN [A-Z ]*KEY)["'"'"']?\s*[:=]\s*["'"'"'][^"'"'"']{8,}'; then
    reason="added lines look like a hard-coded secret"
fi

if [[ -n "$reason" ]]; then
    echo "security secops"
    echo "note: security gate because $reason"
fi
