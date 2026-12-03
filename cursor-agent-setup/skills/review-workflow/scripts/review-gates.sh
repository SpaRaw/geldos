#!/usr/bin/env bash
# Decides which review gates a ticket branch needs, so reviews run only where they find something.
# Usage: review-gates.sh <base> <branch> [security-flag yes|no]
# Prints one line per gate: "<gate> <agent>". A "note:" line explains why the security gate runs.
#
# - code: always, one reviewer. Frontend-only diffs go to ui-designer, everything else to senior-developer.
# - security: only for a ticket marked security, a diff that touches security-relevant paths,
#   or added lines that look like a secret.
set -euo pipefail

base="${1:?usage: review-gates.sh <base> <branch> [yes|no]}"
branch="${2:?usage: review-gates.sh <base> <branch> [yes|no]}"
flag="${3:-no}"
range="${base}...${branch}"

files="$(git diff --name-only "$range")"

touches() { grep -qiE "$1" <<<"$files"; }

frontend='\.(tsx|jsx|vue|svelte|astro|css|scss|sass|less|html)$|(^|/)(frontend|web|client|ui|app/components|components|pages|public|assets|styles)/'
reviewer=senior-developer
if [[ -n "$files" ]] && ! grep -viE "$frontend" <<<"$files" | grep -q .; then
    reviewer=ui-designer
fi
echo "code $reviewer"

reason=""
if [[ "$flag" == "yes" ]]; then
    reason="ticket is marked security"
elif touches '(^|/)(polic(y|ies)|middleware|guards?|permissions?|rbac|acl)(/|\.)'; then
    reason="authorization or middleware changed"
elif touches '(auth|login|logout|register|signup|password|2fa|two.?factor|totp|otp|token|session|oauth|jwt|crypto|upload|csrf|cors)'; then
    reason="identity, token, crypto or upload code changed"
elif touches '(^|/)(config|routes?|bootstrap|docker|\.github/workflows|deploy|infra|terraform|k8s|helm)/|(^|/)(Dockerfile|\.env\.example|nginx\.conf|\.htaccess)$'; then
    reason="config, routes, headers or deploy wiring changed"
elif touches '(^|/)(package\.json|composer\.json|requirements[^/]*\.txt|pyproject\.toml|Pipfile|go\.mod|Cargo\.toml|Gemfile|pom\.xml|build\.gradle(\.kts)?)$'; then
    reason="dependencies changed"
elif git diff "$range" -- . ':!*.lock' ':!package-lock.json' ':!pnpm-lock.yaml' ':!yarn.lock' \
    | grep -E '^\+[^+]' \
    | grep -qEi '(password|secret|api[_-]?key|token|private key|BEGIN [A-Z ]*KEY)["'"'"']?\s*[:=]\s*["'"'"'][^"'"'"']{8,}'; then
    reason="added lines look like a hard-coded secret"
fi

if [[ -n "$reason" ]]; then
    echo "security secops"
    echo "note: security gate because $reason"
fi
