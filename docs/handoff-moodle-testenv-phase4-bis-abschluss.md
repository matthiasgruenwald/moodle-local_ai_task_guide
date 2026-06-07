# Handoff — Moodle-Testumgebung: weiter ab Phase 4 (Plugin-Deploy → Abschluss)

**Für:** Claude-Session **innerhalb der LXC `moodle-dev`** (Container 127, Proxmox-Host `pve`).
**Modus:** interaktiv/geführt — an Checkpoints stoppen, auf Matthias warten.
**Sprache:** Deutsch, knapp.

---

## Wo wir stehen

Phasen 0–3 sind **fertig**. Phase 3 (`local_ai_manager` + AI-Connector) wurde soeben erfolgreich abgeschlossen — Smoke-Test lief grün (HTTP 200, Modell `gpt-4o-2024-08-06`, Antwort „PONG").

**Quellen für den Gesamtplan (nicht duplizieren, von dort lesen):**
- Runbook: `local_ai_task_guide:docs/test-environment-setup.md` (Branch `origin/dev`, lokal gecached unter `/tmp/runbook.md`)
- ADR 0010 (Testumgebung): `local_ai_task_guide:docs/adr/0010-moodle-testumgebung-lxc-docker.md`
- ADR 0009 + Nachtrag: `moo-gpt:docs/adr/0009-local-ai-task-guide-eigenes-repo-moo-gpt-lebende-referenz.md` (Branch `origin/dev`, Nachtrag am Ende lesen!)
- PRD: `moo-gpt:docs/plans/prd-local-ai-task-guide-aufgabenbot.md` (Branch `origin/dev`)
- Vorheriger Handoff (Phase 0–2 + Setup-Details): `/tmp/handoff-moodle-testenv-fortsetzung-phase3-bis-abschluss.md`

## Wichtig: moo-gpt-Referenz nur via GitHub, nicht lokal

Laut ADR-0009-Nachtrag: **kein Sibling-Read**, sondern `git fetch` + `git show origin/dev:<pfad>`. Lokaler Klon existiert unter `/opt/ref/moo-gpt` (read-only, Branch `dev` lokal getrackt) — für verbindliche Stände lieber `git -C /opt/ref/moo-gpt fetch origin dev && git -C /opt/ref/moo-gpt show origin/dev:<pfad>`.

## Repo-Layout auf dieser LXC

| Pfad | Inhalt |
|---|---|
| `/opt/local_ai_task_guide` | Plugin-Arbeitskopie (Branch `dev`, von hier aus entwickeln/committen) |
| `/opt/ref/moo-gpt` | Referenz-Klon (read-only, lieber via `git show origin/dev:`) |
| `/opt/moodle` | Moodle-5.0-Source (`MOODLE_500_STABLE`, 5.0.8), `config.php` vorhanden |
| `/opt/moodle-docker` | offizielles `moodlehq/moodle-docker`-Tooling + `local.yml` (Plugin-Bind-Mount-Override) |

## Stack starten/stoppen (immer mit diesen Env-Vars)

```bash
cd /opt/moodle-docker
export MOODLE_DOCKER_WWWROOT=/opt/moodle
export MOODLE_DOCKER_DB=mariadb
export MOODLE_DOCKER_WEB_PORT=0.0.0.0:8080
export MOODLE_DOCKER_WEB_HOST=1.2.3.31   # ggf. aktuelle LXC-IP prüfen: ip -4 -o addr show eth0
bin/moodle-docker-compose up -d
bin/moodle-docker-compose ps
bin/moodle-docker-compose exec -T webserver <cmd>
bin/moodle-docker-compose down
```

## Zugang Moodle

- URL: `http://1.2.3.31:8080`
- Sitename: „KI-Aufgabenbegleiter Testumgebung" (shortname `kiabtest`)
- Sprache: **Deutsch (`de`)**, Zeitzone **Europe/Berlin** (umgestellt in dieser Session)
- Admin: `admin` / Passwort bei Matthias (nicht dokumentiert)

## Was in dieser Session zusätzlich erledigt wurde (über alten Handoff hinaus)

1. **Sprache/Zeitzone umgestellt** auf Wunsch von Matthias *vor* Plugin-Installation:
   - Deutsches Sprachpaket (`de`) per `\tool_langimport\controller::install_languagepacks(["de"])` installiert
   - **Stolperstein:** Nach Installation meldete `get_string_manager()->translation_exists('de')` → `false`, PARAM_LANG-Validierung schlug im Browser mit „Ungültiger Parameterwert" fehl. **Ursache war nur ein Cache-Problem** (Pfad `moodledata/lang/de/langconfig.php` war von Anfang an korrekt!). Fix: `admin/cli/purge_caches.php` + `get_string_manager()->reset_caches(true)`. Nicht nochmal an der Verzeichnisstruktur herumschieben — das führt nur zu Verwirrung.
   - Sitesprache `lang` → `de`, `timezone`/`forcetimezone` → `Europe/Berlin`, Admin-User-Sprache → `de`

2. **Phase 3 — `local_ai_manager` + Connector — abgeschlossen:**
   - Bezugsquelle (Checkpoint mit Matthias geklärt): **moodle.org Plugin-Verzeichnis**, konkret via GitHub-Releases-Tarballs des Maintainer-Repos `bycs-lp` (keine ZIP-Assets, nur Source-Tarballs der Tags)
   - Installiert (alle kompatibel mit Moodle 5.0.8, `requires=2025041400`):
     - `local_ai_manager` v3.0 → `/opt/moodle/local/ai_manager`
     - `block_ai_chat` v3.2 → `/opt/moodle/blocks/ai_chat`
     - `tiny_ai` v3.0 (Abhängigkeit von block_ai_chat) → `/opt/moodle/lib/editor/tiny/plugins/ai`
   - Installation via `php admin/cli/upgrade.php --non-interactive` im Webserver-Container — lief sauber durch, alle Subplugins (aitool_*, aipurpose_*) automatisch mitinstalliert
   - **Connector-Konfiguration hat Matthias selbst über die UI gemacht** (Tenant „default", AI-Tool `gpt-test`, Connector „GPT", Modell `gpt-4o`, Purpose „Chat" zugewiesen) — sein eigener OpenAI-Key, niemals im Chat/Log gelandet
   - **Wichtiger Fund:** Moodle Core-AI-Subsystem (`core_ai`, „KI-Provider" unter Website-Administration → Plugins) war ebenfalls aktiv (`OpenAI-API-Provider` Instanz „grw-privat"). Laut `local_ai_manager`-README sind Core-AI-Subsystem und `local_ai_manager` **inkompatibel** — auf Matthias' Nachfrage wurde das Core-AI-Provider-Plugin **deaktiviert**.
   - Smoke-Test per CLI (`\local_ai_manager\manager::perform_request()` als `admin`-User, Purpose `chat`): **HTTP 200**, Antwort „PONG", Modell `gpt-4o-2024-08-06` ✅
   - Erster Testlauf schlug mit `401 invalid_api_key` fehl (Kopierfehler beim Key durch Matthias) — nach Korrektur lief alles.

3. **Beobachtung für später:** In der „KI-Tool hinzufügen"-Auswahl von `local_ai_manager` sind weitere Connectoren sichtbar: GPT, Dall-E, Gemini, Google Synthesize, Google Imagen, Ollama, **OpenAI TTS**, Telli. Matthias fand `OpenAI TTS` für ein späteres Feature interessant — als Idee vormerken, aktuell keine Aktion nötig.

## Nächste Schritte (siehe Runbook für Details)

- [ ] **Phase 4** — Plugin `local_ai_task_guide` deployen:
  - Bind-Mount steht bereits unter `local/ai_task_guide` (siehe `local.yml`-Override)
  - `php admin/cli/upgrade.php --non-interactive` im Webserver-Container ausführen
  - **Verifizieren:** Plugin sichtbar unter *Website-Administration → Plugins*, **4 Capabilities** vorhanden
  - **Deploy-Script ablegen** (z. B. unter `/opt/local_ai_task_guide/` oder wo im Runbook vorgesehen): `git pull && … cli/upgrade.php`
- [ ] **Phase 5** — `moodle-cs`/`local_codechecker` einrichten, gegen `local_ai_task_guide` laufen lassen, Lint-Baseline dokumentieren
- [ ] **Abschluss** — Bericht nach `/tmp/report-moodle-testenv.md`:
  - Versionen/Tags (Moodle 5.0.8, lokal_ai_manager v3.0, block_ai_chat v3.2, tiny_ai v3.0, local_ai_task_guide-Stand)
  - Zugang (URL, Sitename, Admin-Hinweis ohne PW)
  - AI-Connector-Status (Connector `gpt-test`, Smoke-Test grün)
  - Plugin sichtbar? Capabilities-Anzahl
  - codechecker-Baseline
  - offene Punkte (inkl. TTS-Idee als Notiz für Spike)
  - Deploy-Script-Pfad
- [ ] **Danach:** AI-Manager-Bild-Spike (Spec kommt aus der Planungssession)

## Interaktive Checkpoints (auf Matthias warten)

- Phase 4: ggf. Rückfragen zum Deploy-Script-Ablageort
- Phase 5: codechecker-Konfiguration/Baseline-Bewertung mit Matthias absprechen, bevor sie als „Standard" dokumentiert wird
- Abschluss: Bericht mit Matthias gegenlesen, bevor er in die Planungssession zurückgetragen wird

## Suggested skills

- `documentation-lookup` — XMLDB/CLI-Details für `cli/upgrade.php`-Verifikation, codechecker-Setup/Konfiguration (nicht raten, nachschlagen)
- `handoff` — für den Abschlussbericht zurück an die Planungssession
- Git/gh nur auf Matthias' Ansage; Push nur auf Aufforderung (gilt für `/opt/local_ai_task_guide`)
