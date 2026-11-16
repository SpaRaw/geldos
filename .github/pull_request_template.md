Closes #<issue-number>

## Change
<!-- terse: what + why -->

## DoD (one ticket per branch; PR only when finished)
- [ ] Tests first (red → green), cover all ACs
- [ ] Wired in app (route / nav / provider reachable)
- [ ] `./task check` green for the changed areas (pint, phpstan max, tsc, eslint, prettier, tests, coverage ≥ 90 %, build)
- [ ] i18n keys DE + EN
- [ ] Review gates GO on the ticket: code · security (only for security-relevant changes)
- [ ] CI green on this PR (CI runs on the PR, not on branch pushes)
