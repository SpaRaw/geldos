# Globales Cursor-Agenten-Setup

Dieser Ordner macht den Sprint-Ablauf (`/plan-sprint`) mit allen Fachrollen projektunabhängig und installiert ihn global in Cursor. Danach funktioniert er in jedem Git-Projekt, ohne dass im Projekt etwas angelegt wird.

Was sich gegenüber der Projekt-Version ändert:

- **Anforderungen kommen nur aus dem Chat.** Keine `Requirements.md` als Standardquelle, kein GitHub, keine Issues, keine Labels, keine Milestones.
- **Nur lokal.** Jedes Ticket endet als lokaler Feature-Branch mit Commits. Kein Push, kein PR, kein CI. Du mergst selbst.
- **Tests nur, wenn das Projekt welche hat.** Mit Tests: TDD pro Akzeptanzkriterium. Ohne Tests: keine Tests und kein Test-Framework anlegen.
- **graphify ist raus.** Code wird mit Suche und gezieltem Lesen erkundet.
- **Projektregeln gewinnen.** Die Agents lesen `AGENTS.md`, `CLAUDE.md`, `.cursor/rules/` und `README` des jeweiligen Projekts und nutzen dessen eigene Setup-, Lint-, Test- und Build-Befehle.

## Inhalt

| Pfad | Wird installiert nach | Zweck |
| --- | --- | --- |
| `skills/plan-sprint/` | `~/.cursor/skills/` | Einstieg `/plan-sprint <Anforderungen>` bzw. `/plan-sprint resume` |
| `skills/dev-workflow/` | `~/.cursor/skills/` | Ablauf für Dev-Agents: Worktree, Tests zuerst (wenn vorhanden), Gates, lokaler Commit |
| `skills/review-workflow/` | `~/.cursor/skills/` | Review-Ablauf und Checklisten, Skript `scripts/review-gates.sh` |
| `skills/caveman/`, `skills/ponytail/` | `~/.cursor/skills/` | Schreibstil (knapp) und Code-Haltung (kleinste vollständige Änderung) |
| `agents/sprint-orchestrator.md` | `~/.cursor/agents/` | Steuert den Sprint: Lanes, Worktrees, Review-Gates, Fix-Runden |
| `agents/project-manager.md` | `~/.cursor/agents/` | Plant Tickets und 3 Lanes aus dem Chat-Text |
| `agents/senior-developer.md` | `~/.cursor/agents/` | Full-Stack und Backend, außerdem Code-Review-Gate |
| `agents/mobile-app-builder.md` | `~/.cursor/agents/` | Mobile, PWA, Frontend-lastige Tickets |
| `agents/ui-designer.md` | `~/.cursor/agents/` | Designsystem und Layout, Code-Review-Gate für reine Frontend-Diffs |
| `agents/secops.md` | `~/.cursor/agents/` | Security-Tickets und Security-Review-Gate |
| `agents/api-tester.md` | `~/.cursor/agents/` | Test-Tickets für APIs (nur in Projekten mit Tests) |
| `agents/test-automation-engineer.md` | `~/.cursor/agents/` | E2E-Tests (nur in Projekten mit Tests) |
| `hooks/` | `~/.cursor/hooks.json`, `~/.cursor/hooks/` | Blockiert `git push`, `gh pr`, `gh issue` usw. vor der Ausführung |
| `permissions.json` | `~/.cursor/permissions.json` | Zusätzliche Hinweise für den Auto-Review |
| `rules/user-rules.md` | Cursor Settings (von Hand) | Globale User Rules zum Einfügen |

## Installation

Voraussetzung: Cursor mit Subagents und Skills (ab Version 2.4). Git ist installiert.

### 1. Ordner auf den Rechner holen

Den Ordner `cursor-agent-setup/` an einen beliebigen Ort kopieren, z. B. nach `~/cursor-agent-setup`.

### 2. Installer ausführen

macOS / Linux:

```bash
cd ~/cursor-agent-setup
./install.sh
```

Windows (PowerShell):

```powershell
cd $HOME\cursor-agent-setup
powershell -ExecutionPolicy Bypass -File install.ps1
```

Der Installer kopiert Agents, Skills, Hook und `permissions.json` nach `~/.cursor/`. Dateien, die schon da waren, sichert er vorher in `~/.cursor/backup-<Zeitstempel>/`. Eine vorhandene `hooks.json` mit anderen Hooks und eine vorhandene `permissions.json` überschreibt er nicht, sondern sagt dir, was du von Hand ergänzen musst.

Außerdem sperrt er `git push` rechnerweit über `pushInsteadOf`: Push-URLs werden auf ein nicht existierendes Protokoll umgeschrieben, `fetch` und `pull` gehen weiter. Wer das nicht will, ruft `./install.sh --no-git` bzw. `install.ps1 -NoGit` auf.

Der Installer kann mehrfach laufen. Nach einer Änderung am Ordner einfach erneut ausführen.

### 3. User Rules einfügen

1. Cursor öffnen, `Cmd + ,` (Mac) bzw. `Ctrl + ,` (Windows/Linux).
2. **Rules** öffnen (in neueren Versionen **Customize → Rules**).
3. Unter **User Rules** auf **+ Add Rule** klicken und den kompletten Inhalt von `rules/user-rules.md` einfügen.

### 4. Run Mode prüfen

**Cursor Settings → Agents → Approvals & Execution**: **Auto-review** oder **Allowlist** wählen, nicht **Run Everything**. In die Command-Allowlist nie ein nacktes `git` oder `gh` eintragen, denn `git` würde auch `git push` freigeben.

### 5. Cursor neu starten und prüfen

- **Customize → Skills** zeigt `plan-sprint`, `dev-workflow`, `review-workflow`, `caveman`, `ponytail`.
- Im Chat `/` tippen: `plan-sprint` und die Agents (z. B. `senior-developer`) erscheinen.
- Agent bitten, `git push` auszuführen. Erwartet: Der Hook lehnt ab.

## Benutzung

In einem beliebigen Git-Projekt, mit sauberem Arbeitsstand (alles committet):

```
/plan-sprint Nutzer sollen ihre Transaktionen als CSV exportieren können. Außerdem: Dark Mode für die Einstellungen, und der Login-Button ist auf dem iPhone abgeschnitten.
```

Ablauf:

1. `plan-sprint` speichert deinen Text unverändert und startet den `sprint-orchestrator`.
2. Der `project-manager` schreibt Tickets und einen Plan mit bis zu 3 Lanes. Alles liegt in `.git/sprint/` des Projekts. Das wird nie committet und ist in allen Worktrees sichtbar.
3. Pro Ticket legt der Orchestrator einen Git-Worktree neben dem Projekt an (`../.<projekt>-worktrees/<ticket>`) mit einem eigenen Branch, z. B. `feat/t3-csv-export`. Die Dev-Agents der Lanes laufen parallel.
4. Ist ein Ticket fertig, prüfen Review-Agents den Branch: immer ein Code-Review, bei sicherheitsrelevanten Änderungen zusätzlich `secops`. Bei Findings gibt es bis zu 3 Fix-Runden.
5. Zum Schluss bekommst du eine Liste der fertigen Branches mit Merge-Reihenfolge und Befehl, z. B. `git switch main && git merge --no-ff feat/t3-csv-export`, plus blockierte Tickets und offene Entscheidungen.

Offene Entscheidungen beantwortest du im Chat, z. B. `T13: B`. Nach dem Mergen oder Antworten:

```
/plan-sprint resume
```

Dann übernimmt der Orchestrator deine Antworten, erkennt gemergte Branches, lässt Konflikt-Branches neu auf den Basis-Branch rebasen und startet wartende Tickets.

Kleine Aufgaben brauchst du nicht als Sprint: Sag dem Agent im Chat direkt, was er tun soll, oder ruf eine Rolle direkt auf, z. B. `/senior-developer Fix den Login-Button auf dem iPhone`.

## Gut zu wissen

- **Kosten:** Jeder Subagent startet mit frischem Kontext. Drei Lanes plus Reviewer kosten ungefähr ein Vielfaches eines einzelnen Agents.
- **Modelle:** Alle Agents stehen auf `model: inherit`, nutzen also das Modell des Chats. Wer z. B. den Project Manager auf ein stärkeres Modell setzen will, ändert in `agents/project-manager.md` die Zeile `model:` auf eine Modell-ID aus Cursor und installiert neu.
- **Windows:** `review-gates.sh` ist ein Bash-Skript. Mit Git for Windows ist `bash` vorhanden.
- **Projekt-Agents gewinnen:** Hat ein Projekt eigene Agents oder Skills mit gleichem Namen (z. B. in `.cursor/agents/` oder `.claude/agents/`), nutzt Cursor in diesem Projekt diese statt der globalen. Das betrifft z. B. das Repo geldos, dessen eigene Varianten pushen und PRs öffnen.
- **Grenzen:** Globale Agents, Skills und Hooks gelten in der Cursor-App. Cloud Agents und die Cursor-CLI lesen Agents aus dem Home-Ordner nicht bzw. laden User-Hooks laut Forum teils nicht. Die Git-Sperre über `pushInsteadOf` greift trotzdem.

## Selbst pushen

Die Git-Sperre gilt auch für dich. Für einen bewussten eigenen Push im Terminal:

```bash
git -c remote.origin.pushurl="$(git remote get-url origin)" push -u origin HEAD
```

## Deinstallieren

```bash
rm -rf ~/.cursor/skills/{plan-sprint,dev-workflow,review-workflow,caveman,ponytail}
rm -f ~/.cursor/agents/{sprint-orchestrator,project-manager,senior-developer,mobile-app-builder,ui-designer,secops,api-tester,test-automation-engineer}.md
rm -f ~/.cursor/hooks/block-push.*
# hooks.json und permissions.json nur löschen, wenn nichts anderes drinsteht:
rm -f ~/.cursor/hooks.json ~/.cursor/permissions.json
git config --global --unset-all url.nopush-blocked://.pushInsteadOf
```

Danach die User Rule in den Cursor Settings löschen und Cursor neu starten. Gesicherte Originale liegen in `~/.cursor/backup-*`.

## Herkunft

Abgeleitet aus `.claude/` im Repo geldos: `plan-sprint`, `sprint-orchestrator`, `project-manager`, `dev-workflow`, `review-workflow`, `review-gates.sh` und den Fachrollen. Entfernt wurden GitHub-Issues, Labels, Milestones, PRs, CI, graphify sowie alles, was nur für geldos gilt (Laravel-, Sanctum- und Nocturne-Regeln, `./task`). `nocturne-ui` und `graphify` sind nicht enthalten.
