# Bericht — Moodle-Testumgebung „KI-Aufgabenbegleiter" (LXC `moodle-dev`, Container 127)

**Datum:** 2026-06-07
**Status:** Phasen 0–5 abgeschlossen, bereit für Rückmeldung an Planungssession.

---

## 1. Versionen / Tags

| Komponente | Version / Tag | Status |
|---|---|---|
| Moodle | 5.0.8 (Build 20260608, `MOODLE_500_STABLE`, Version `2025041408`) | läuft |
| `local_ai_manager` | v3.0 | uptodate |
| `block_ai_chat` | v3.2 | uptodate |
| `tiny_ai` | v3.0 | uptodate |
| `local_ai_task_guide` | 0.1.0 (alpha), Plugin-Version `2026060700` | uptodate, Branch `dev`, Commit `32ca6f1` |
| `local_codechecker` | v5.0.13 (Release-Tag, `requires` 2019111803 → kompatibel mit 5.0) | uptodate |

Quelle `local_ai_manager`/`block_ai_chat`/`tiny_ai`: GitHub-Releases-Tarballs des Maintainer-Repos `bycs-lp` (moodle.org-Plugin-Verzeichnis-Pfad, kein ZIP-Asset).
Quelle `local_codechecker`: offizielles Source-Tarball-Release `moodlehq/moodle-local_codechecker` Tag `v5.0.13`.

## 2. Zugang

- URL: `http://1.2.3.31:8080`
- Sitename: „KI-Aufgabenbegleiter Testumgebung" (shortname `kiabtest`)
- Sprache: Deutsch (`de`), Zeitzone Europe/Berlin
- Admin: `admin` / Passwort bei Matthias (nicht dokumentiert)
- Stack-Start siehe `/opt/moodle-docker` mit den Env-Vars aus dem Runbook (`MOODLE_DOCKER_WWWROOT=/opt/moodle`, `MOODLE_DOCKER_DB=mariadb`, `MOODLE_DOCKER_WEB_PORT=0.0.0.0:8080`, `MOODLE_DOCKER_WEB_HOST=1.2.3.31`)

## 3. AI-Connector-Status

- Tenant „default", AI-Tool `gpt-test`, Connector „GPT", Modell `gpt-4o`, Purpose „Chat" — von Matthias selbst über die UI konfiguriert (eigener OpenAI-Key, nie im Chat/Log gelandet)
- Smoke-Test (`\local_ai_manager\manager::perform_request()` als `admin`, Purpose `chat`): **HTTP 200**, Antwort „PONG", Modell `gpt-4o-2024-08-06` ✅
- Core-AI-Subsystem-Provider (`OpenAI-API-Provider` „grw-privat") wurde wegen Inkompatibilität mit `local_ai_manager` deaktiviert

## 4. Plugin `local_ai_task_guide` — Sichtbarkeit & Capabilities

- Sichtbar unter *Website-Administration → Plugins*, Status `uptodate`, Version `2026060700` (DB == Disk)
- **4 Capabilities** in der DB verifiziert:
  - `local/ai_task_guide:manageprofile`
  - `local/ai_task_guide:viewstudentchats`
  - `local/ai_task_guide:generatesummary`
  - `local/ai_task_guide:use`
- Bind-Mount via `/opt/moodle-docker/local.yml`: `/opt/local_ai_task_guide → <moodle>/local/ai_task_guide`
- Deploy via `php admin/cli/upgrade.php --non-interactive` lief sauber durch (keine Fehler)

## 5. codechecker-Baseline

- `local_codechecker` v5.0.13 installiert unter `/opt/moodle/local/codechecker`
- Erstlauf gegen `local_ai_task_guide`: 0 Errors, 6 Warnings (je 3 in `lang/en/` und `lang/de/`: störender Kommentar vor Auto-Fix-Block + 2x falsche String-Key-Reihenfolge)
- **Mit Matthias abgesprochen:** Warnings wurden behoben (Kommentar entfernt, Keys alphabetisch sortiert), nicht nur dokumentiert
- **Finale Baseline (= aktueller Standard): 0 Errors, 0 Warnings**
- Vollständiger Lint-Output: `/tmp/codechecker-ai_task_guide-output.txt`
- Aufruf: `php local/codechecker/run.php local/ai_task_guide` im Webserver-Container

## 6. Deploy-Script

- Pfad: `/opt/local_ai_task_guide/deploy.sh` (ausführbar, im Plugin-Repo versioniert)
- Inhalt: setzt Docker-Env-Vars, führt `git pull` im Plugin-Repo und `cli/upgrade.php --non-interactive` im Container aus

## 7. Git-Stand `local_ai_task_guide`

- Branch `dev`, lokaler Commit `32ca6f1` „fix: lint-Warnungen in Sprachdateien beheben, Deploy-Script ergänzen"
- **Nicht gepusht** — Push nur auf explizite Aufforderung (Vorgabe aus Handoff)
- Lokale Git-Identität im Repo gesetzt: `Matthias Grünwald <matthiasgruenwald@web.de>`

## 8. Offene Punkte / Notizen für Spike

- **TTS-Idee:** `OpenAI TTS`-Connector in `local_ai_manager` als interessant für ein späteres Feature vorgemerkt (kein aktueller Handlungsbedarf)
- **Nächster Schritt laut Handoff:** AI-Manager-Bild-Spike (Spec kommt aus der Planungssession)
- Sprachpaket-Stolperstein (Phase 3) war reines Cache-Problem, nicht die Verzeichnisstruktur — bei ähnlichen „Ungültiger Parameterwert"-Fehlern zuerst `purge_caches.php` + `reset_caches(true)` probieren

---

**Für Matthias:** Bericht zum Gegenlesen, bevor er in die Planungssession zurückgetragen wird.
