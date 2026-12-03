#!/usr/bin/env bash
# Installs the global Cursor agent setup into ~/.cursor and blocks git push machine-wide.
# Usage: ./install.sh            (everything)
#        ./install.sh --no-git   (skip the git push block)
set -euo pipefail

src="$(cd "$(dirname "$0")" && pwd)"
dst="$HOME/.cursor"
backup="$dst/backup-$(date +%Y%m%d-%H%M%S)"

save() { # back up a file or folder before it is replaced
  if [ -e "$1" ]; then
    mkdir -p "$backup/$(dirname "${1#"$dst"/}")"
    cp -R "$1" "$backup/${1#"$dst"/}"
  fi
}

mkdir -p "$dst/agents" "$dst/skills" "$dst/hooks"

for f in "$src"/agents/*.md; do
  save "$dst/agents/$(basename "$f")"
  cp "$f" "$dst/agents/"
done

for d in "$src"/skills/*/; do
  name="$(basename "$d")"
  save "$dst/skills/$name"
  rm -rf "${dst:?}/skills/$name"
  cp -R "$d" "$dst/skills/$name"
done
chmod +x "$dst/skills/review-workflow/scripts/review-gates.sh"

save "$dst/hooks/block-push.sh"
cp "$src/hooks/block-push.sh" "$dst/hooks/"
chmod +x "$dst/hooks/block-push.sh"

if [ -e "$dst/hooks.json" ] && ! grep -q 'block-push' "$dst/hooks.json"; then
  echo "! $dst/hooks.json exists with other hooks. Not overwritten."
  echo "  Add this entry under hooks.beforeShellExecution by hand:"
  echo '  { "command": "./hooks/block-push.sh", "failClosed": true }'
else
  save "$dst/hooks.json"
  cp "$src/hooks/hooks.json" "$dst/hooks.json"
fi

if [ -e "$dst/permissions.json" ]; then
  echo "! $dst/permissions.json exists. Not overwritten. Merge $src/permissions.json by hand."
else
  cp "$src/permissions.json" "$dst/permissions.json"
fi

if [ "${1:-}" != "--no-git" ]; then
  for p in "https://" "git@" "ssh://"; do
    if ! git config --global --get-all url.nopush-blocked://.pushInsteadOf | grep -qxF "$p"; then
      git config --global --add url."nopush-blocked://".pushInsteadOf "$p"
    fi
  done
  echo "git push is now blocked machine-wide (pushInsteadOf)."
fi

[ -d "$backup" ] && echo "Backup of replaced files: $backup"
echo "Done. Next: paste rules/user-rules.md into Cursor Settings > Rules > User Rules, then restart Cursor."
