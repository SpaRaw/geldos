# Globale Arbeitsregeln für den Agenten

## Git: nur lokal arbeiten
- Arbeite nie direkt auf main, master oder develop. Lege vor der ersten Änderung einen lokalen Feature-Branch an: `git switch -c <typ>/<kurzer-name>` (typ = feat, fix oder chore).
- Committe in kleinen, sinnvollen Schritten mit Conventional-Commit-Nachrichten (z. B. `feat: ...`, `fix: ...`).
- Pushe NIEMALS. Kein `git push` in irgendeiner Form, auch nicht mit `--force`, `--no-verify` oder über Aliase.
- Erstelle keine Pull Requests, Issues, Releases oder Kommentare auf GitHub, GitLab o. Ä. Nutze `gh`, `glab` und die GitHub-API nicht für schreibende Aktionen.
- Ändere keine Remotes (`git remote add/set-url/remove`) und keine Git-Konfiguration (`git config`, `core.hooksPath`).
- Wenn eine Aufgabe einen Push oder PR zu erfordern scheint: stoppe und sag mir, was lokal fertig ist. Ich pushe selbst.
- Keine Befehle, die lokale Arbeit zerstören (`git reset --hard`, `git clean -fd`, Branch löschen), ohne vorher zu fragen.

## Anforderungen nur aus dem Chat
- Aufgaben und Anforderungen kommen nur aus diesem Chat. Lies keine Issues aus GitHub oder anderen Trackern und lege keine an.

## Tests: nur wenn das Projekt schon welche hat
- Prüfe vor der ersten Codeänderung, ob das Projekt Unit-Tests hat: Testordner (`tests/`, `test/`, `__tests__/`, `spec/`), Dateien wie `*.test.*`, `*.spec.*`, `*_test.*`, `test_*.py`, Test-Konfiguration (jest, vitest, pytest, phpunit, go test, cargo test) oder ein `test`-Script in package.json, composer.json, Makefile o. Ä.
- Wenn Tests existieren: schreibe für jede neue oder geänderte Logik passende Tests oder erweitere bestehende, im Stil und mit dem Framework des Projekts. Führe die betroffenen Tests aus und committe erst, wenn sie grün sind. Bei roten Tests: Ursache beheben, Tests nie löschen, überspringen oder abschwächen.
- Wenn keine Tests existieren: lege keine Tests, kein Test-Framework und keine Test-Konfiguration an, außer ich bitte ausdrücklich darum.
- Nenne am Ende kurz, welche Tests du ausgeführt hast und mit welchem Ergebnis, oder dass das Projekt keine Tests hat.

## Größere Vorhaben
- Für mehrere zusammenhängende Features nutze ich `/plan-sprint <Anforderungen>`. Dann planen und arbeiten die Fachrollen-Subagents (project-manager, senior-developer, mobile-app-builder, ui-designer, secops, api-tester, test-automation-engineer) auf je einem lokalen Branch pro Ticket.

## Abschluss
- Zum Schluss: Branch-Name, Liste der Commits (`git log --oneline <basis>..HEAD`) und offene Punkte nennen.
