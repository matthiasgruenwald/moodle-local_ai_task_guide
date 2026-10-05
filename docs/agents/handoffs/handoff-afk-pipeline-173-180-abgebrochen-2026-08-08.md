# afk-pipeline Bericht — Issues #173–#180 (Architektur-Vertiefung, Parent #172)

**Datum:** 2026-08-08
**Repo:** /opt/local_ai_task_guide
**Branch:** `main` (alle Issues sollten direkt darauf committen)
**Status:** **Abgebrochen vor dem ersten Issue** — Infrastrukturproblem, kein fachlicher Fehler.

---

## Was erledigt wurde

### Pre-flight Salvage (abgeschlossen)

Der Worktree war beim Start dirty. Inhalt stammte aus einer Vorsession und gehörte
zu keinem Issue der Queue. Nach Rückfrage:

- **Commit `e0e2c2f`** — `ci: moodle-plugin-ci Workflow + phpcbf ins Pre-Commit-Gate`
  - `.github/workflows/ci.yml` (neu): moodle-plugin-ci, Matrix PHP 8.1/8.2 × MariaDB/PostgreSQL, MOODLE_500_STABLE
  - `AGENTS.md`: phpcbf-Autofix vor dem Read-only-Codechecker ins Gate, Verweis auf den Workflow
  - `docs/research-static-analysis-phpcbf-semgrep-moodle-plugin-ci-2026-08-07.md`
  - `docs/research-semgrep-vertiefung-2026-08-08.md`
  - **gepusht** auf `origin/main`
- **Gelöscht** (auf Anweisung, waren untracked Session-Reste des RALF-Loops zu #157):
  `overseer-prompt.md`, `overseer-handoff-welle1.md`, `docs/testschema-local-ai-task-guide-2026-08-07.md`

Worktree danach sauber. `git log -1` = `e0e2c2f`.

### Issues

**Keines.** #173–#180 sind alle unverändert `OPEN`, kein Acceptance Criterion abgehakt,
kein Code angefasst. `git log` steht unverändert auf `e0e2c2f`.

---

## Warum abgebrochen: Subagenten sterben an Permission-Prompts

Drei Agenten nacheinander starben identisch nach 5–9 Sekunden und 4 Tool-Calls,
ohne eine Datei zu berühren. Der zeitgleich armierte Monitor-Heartbeat starb
zweimal mit Exit 144.

**Reproduzierbares Muster** (aus den Subagent-Transkripten):

| Subagent-Bash-Call | Ergebnis |
|---|---|
| `ls ...`, `cat AGENTS.md`, Read-Tool | Tool-Result kommt zurück |
| `git -C ... log`, `git status`, `sleep 20`, verkettete `gh issue view ... && ...` | **nie ein Tool-Result** — Agent stirbt |

**Ursache:** `/opt/local_ai_task_guide/.claude/settings.local.json` enthält 82 sehr eng
gefasste Allow-Patterns (`Bash(gh issue *)`, `Bash(git show *)`, `Bash(git fetch *)`, …)
und **kein** `permissions.defaultMode`. Alles nicht Gelistete landet im Ask-Modus.
Ein Hintergrund-Agent kann einen Permission-Prompt nicht beantworten → der Bash-Call
hängt → der Agent stirbt. Im Main-Loop funktionieren dieselben Kommandos.

Das ist kein Speicher- und kein Modellproblem. Ressourcen waren unauffällig
(Load 0,2; 1,6 GB RAM frei; Disk 60 %).

---

## Entscheidung des Nutzers

Session neu starten mit `bypassPermissions` statt die Repo-Allowlist zu erweitern.

## Nächster Schritt

```bash
claude --permission-mode bypassPermissions
```

Dann `/afk-pipeline` erneut mit dem ursprünglichen Auftrag aufrufen. Der Pre-flight
findet einen sauberen Worktree und startet direkt mit #173.

**Queue unverändert gültig** (alle `ready-for-agent`, kein `hitl`):

| # | Titel | Blocked by |
|---|---|---|
| 173 | Datenbestand: Löschung Person × Aktivität — Privacy-Scope | — (Release-Blocker, zuerst) |
| 174 | Aufgabenchat-Lesevertrag, Startzustand als erster Adapter | — |
| 175 | Unterrichts-Zusammenfassung als Domänenoperation | — |
| 176 | Aufgabenchat-Antwort als Domänenoperation | — |
| 177 | CM-Auflöser: zweiter Eingang für Seiten-Controller | — |
| 178 | Lehrkraft-Ansicht der Schülerchats über den Lesevertrag | #174 |
| 179 | Datenschutz-Export: Anhang-Dateien + Dateisystem-Metadaten | #174 |
| 180 | Datenschutz-Provider ohne eigenes Tabellenwissen | #173, #179 |

---

## Hinweise für den nächsten Lauf

- **`implement`-Skill fehlt in der Session-Skill-Liste**, liegt aber unter
  `/root/.claude/skills/implement/SKILL.md`. Agenten-Prompt sollte den Fallback
  enthalten: Skill-Aufruf versuchen, sonst `SKILL.md` direkt mit Read lesen und
  der Anleitung folgen. (Gleiches gilt für `handoff`.)
- **Monitor-Heartbeat** war auch mit `bypassPermissions` noch nicht getestet —
  Exit 144 trat beide Male auf. Falls er wieder stirbt: Pipeline läuft trotzdem,
  weil Agent-Completion-Notifications zuverlässig ankommen; der Heartbeat ist nur
  das Netz für einen hängenden Agenten.
- **Leitplanken des Auftraggebers** (unverändert für jeden Agenten mitzugeben):
  kein Slice ändert äußeres Verhalten und bestehende Suiten bleiben unverändert grün;
  Vokabular aus `GLOSSARY.md` inkl. der vier neuen Glossareinträge als Teil der
  Acceptance Criteria; Moodle-Konventionen (Codechecker-sauber, PHPDoc mit `@package`,
  Sprachstrings aus `lang/en`, keine unpräfixierten globalen Symbole); AMD-Bundle
  neu erzeugen falls doch `amd/src` angefasst wird; KI-Mock-Prior-Art für #175/#176
  ist `tests/image_check_test.php`, Methode `mock_ai_manager()`.
- **Gate-Befehle** stehen in `AGENTS.md`; `./mdc` nur mit workdir `/opt/moodle-docker`,
  `git` nur mit workdir `/opt/local_ai_task_guide`.
