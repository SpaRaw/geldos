#!/usr/bin/env bash
# Idempotently create/update the Geldos label set on the current GitHub repo.
set -euo pipefail

label() { gh label create "$1" --color "$2" --description "$3" --force >/dev/null; }

# type
label type:feature 1d76db "New user-facing capability"
label type:bug d73a4a "Something is broken"
label type:chore cfd3d7 "Tooling, refactor, maintenance"
label type:test 0e8a16 "Test-only work"
label type:design d4c5f9 "Design system / UX"
label type:security b60205 "Security control"
label security b60205 "Touches auth, data access or secrets"

# area
label area:backend 5319e7 "Laravel API"
label area:frontend fbca04 "React PWA"
label area:fullstack 0052cc "API + UI slice"
label area:e2e 0e8a16 "Playwright journeys"
label area:infra 6a737d "CI, Docker, deploy"

# bounded context
for ctx in identity friendship accounts ledger shared-accounts savings dashboard notifications pwa i18n; do
    label "ctx:$ctx" c2e0c6 "Context: $ctx"
done

# priority / size / phase
label prio:p0 b60205 "Blocker / foundation"
label prio:p1 d93f0b "Must have for MVP"
label prio:p2 fbca04 "Should have"
label size:s c5def5 "<= 30 min"
label size:m 90c2f5 "30-60 min"
label size:l 1d76db "60-90 min (split if bigger)"
label phase:mvp 0e8a16 "Requirements §4"
label phase:2 bfd4f2 "Requirements §5"

# workflow status
label status:backlog ededed "Not planned"
label status:ready 0e8a16 "Planned in sprint, not started"
label status:in-progress fbca04 "Agent working"
label status:review 1d76db "Branch pushed, review gates running"
label status:awaiting-merge 0e8a16 "Finished: PR open, owner merges"
label status:blocked b60205 "Needs human or dependency"
label needs:decision d876e3 "Spec gap: assumption taken, please confirm"
label needs:e2e 0e8a16 "Needs Playwright journey"

# roles (agent that implements)
for role in senior-developer mobile-app-builder ui-designer secops test-automation-engineer api-tester; do
    label "role:$role" bfdadc "Implemented by $role agent"
done

# lanes
for lane in 1 2 3 4 5; do
    label "lane:$lane" 5319e7 "Sprint lane $lane"
done

# review gates
for gate in code security api ui; do
    label "review:$gate-go" 0e8a16 "Gate $gate: GO"
    label "review:$gate-changes" d93f0b "Gate $gate: changes requested"
done
