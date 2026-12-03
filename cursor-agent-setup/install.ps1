# Installs the global Cursor agent setup into ~/.cursor and blocks git push machine-wide.
# Usage: powershell -ExecutionPolicy Bypass -File install.ps1 [-NoGit]
param([switch]$NoGit)
$ErrorActionPreference = 'Stop'

$src = $PSScriptRoot
$dst = Join-Path $HOME '.cursor'
$backup = Join-Path $dst ("backup-" + (Get-Date -Format 'yyyyMMdd-HHmmss'))

function Save($path) {
  if (Test-Path $path) {
    $rel = $path.Substring($dst.Length + 1)
    $target = Join-Path $backup $rel
    New-Item -ItemType Directory -Force (Split-Path $target) | Out-Null
    Copy-Item -Recurse -Force $path $target
  }
}

foreach ($d in 'agents','skills','hooks') { New-Item -ItemType Directory -Force (Join-Path $dst $d) | Out-Null }

Get-ChildItem (Join-Path $src 'agents') -Filter *.md | ForEach-Object {
  $t = Join-Path $dst "agents\$($_.Name)"; Save $t; Copy-Item -Force $_.FullName $t
}

Get-ChildItem (Join-Path $src 'skills') -Directory | ForEach-Object {
  $t = Join-Path $dst "skills\$($_.Name)"; Save $t
  if (Test-Path $t) { Remove-Item -Recurse -Force $t }
  Copy-Item -Recurse $_.FullName $t
}

$hookScript = Join-Path $dst 'hooks\block-push.ps1'; Save $hookScript
Copy-Item -Force (Join-Path $src 'hooks\block-push.ps1') $hookScript

$hooksJson = Join-Path $dst 'hooks.json'
if ((Test-Path $hooksJson) -and -not (Select-String -Quiet -Path $hooksJson -Pattern 'block-push')) {
  Write-Host "! $hooksJson exists with other hooks. Not overwritten. Add the entry from hooks\hooks.windows.json by hand."
} else {
  Save $hooksJson
  Copy-Item -Force (Join-Path $src 'hooks\hooks.windows.json') $hooksJson
}

$perm = Join-Path $dst 'permissions.json'
if (Test-Path $perm) { Write-Host "! $perm exists. Not overwritten. Merge permissions.json by hand." }
else { Copy-Item (Join-Path $src 'permissions.json') $perm }

if (-not $NoGit) {
  $have = @(git config --global --get-all url.nopush-blocked://.pushInsteadOf)
  foreach ($p in 'https://','git@','ssh://') {
    if ($have -notcontains $p) { git config --global --add url."nopush-blocked://".pushInsteadOf $p }
  }
  Write-Host "git push is now blocked machine-wide (pushInsteadOf)."
}

if (Test-Path $backup) { Write-Host "Backup of replaced files: $backup" }
Write-Host "Done. Next: paste rules\user-rules.md into Cursor Settings > Rules > User Rules, then restart Cursor."
Write-Host "Note: review-gates.sh needs bash (Git Bash). Cursor runs it via the agent's shell."
