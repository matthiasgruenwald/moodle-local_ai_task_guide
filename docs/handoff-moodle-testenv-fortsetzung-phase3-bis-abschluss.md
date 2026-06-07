# Handoff — Moodle-Testumgebung: weiter ab Phase 3 (lokal_ai_manager + AI-Connector)

**Für:** Claude-Session **innerhalb der LXC `moodle-dev`** (Container 127, Proxmox-Host `pve`).
**Modus:** interaktiv/geführt — an Checkpoints stoppen, auf Matthias warten.
**Sprache:** Deutsch, knapp.

---

## Wo wir stehen

Phasen 0–2 des Runbooks sind **fertig**: Docker läuft, Repos geklont, PRD/ADR gelesen, Moodle 5.0 läuft per Docker und ist live im LAN erreichbar. Plugin ist per Bind-Mount eingebunden.

**Quellen für den Gesamtplan (nicht duplizieren, von dort lesen):**
- Runbook: `local_ai_task_guide:docs/test-environment-setup.md` (Branch `origin/dev`)
- ADR 0010 (Testumgebung): `local_ai_task_guide:docs/adr/0010-moodle-testumgebung-lxc-docker.md`
- ADR 0009 + **Nachtrag** (Referenzzugriff via GitHub statt Sibling-Read!): `moo-gpt:docs/adr/0009-local-ai-task-guide-eigenes-repo-moo-gpt-lebende-referenz.md` (Branch `origin/dev` — Nachtrag-Abschnitt am Ende lesen, er ersetzt Entscheidung 2!)
- PRD: `moo-gpt:docs/plans/prd-local-ai-task-guide-aufgabenbot.md` (Branch `origin/dev`)
- Alter Original-Handoff (teils überholt, s. Abweichungen unten): `/tmp/handoff-moodle-testenv-setup.md`

## Wichtig: moo-gpt-Referenz nur via GitHub, nicht lokal

Laut ADR-0009-Nachtrag: **kein Sibling-Read**, sondern `git fetch` + `git show origin/dev:<pfad>`. Es existiert zwar ein lokaler Klon unter `/opt/ref/moo-gpt` (von dieser Session angelegt, Branch `dev` lokal getrackt) — aber für verbindliche/aktuelle Stände lieber `git -C /opt/ref/moo-gpt fetch origin dev && git -C /opt/ref/moo-gpt show origin/dev:<pfad>` nutzen, **kein** `additionalDirectories`/Sibling-Setup einrichten.

## Repo-Layout auf dieser LXC

| Pfad | Inhalt |
|---|---|
| `/opt/local_ai_task_guide` | Plugin-Arbeitskopie (Branch `dev`, von hier aus entwickeln/committen) |
| `/opt/ref/moo-gpt` | Referenz-Klon (read-only, lieber via `git show origin/dev:`) |
| `/opt/moodle` | Moodle-5.0-Source (`MOODLE_500_STABLE`, aktuell 5.0.8), `config.php` vorhanden |
| `/opt/moodle-docker` | offizielles `moodlehq/moodle-docker`-Tooling + `local.yml` (Plugin-Bind-Mount-Override) |

## Abweichungen vom ursprünglichen Plan (wichtig für Kontinuität)

1. **Kein Bitnami-Image.** `bitnami/moodle`/`bitnami/mariadb` sind eingestellt (→ `bitnamilegacy/*`, eingefroren ohne Updates). Stattdessen: **offizielles `moodlehq/moodle-docker`** + Moodle-Source-Checkout (`MOODLE_500_STABLE`) + `mariadb:10.11`. Das ist ohnehin besser für codechecker/PHPUnit/Behat (Phase 5).
2. **Plugin-Bind-Mount via `local.yml`-Override**, nicht direkt in `base.yml`: `/opt/moodle-docker/local.yml` fügt `/opt/local_ai_task_guide:/var/www/html/local/ai_task_guide` als zusätzliches Volume hinzu (Compose merged Volume-Listen über mehrere `-f`-Dateien).
3. **Direkter LAN-Zugriff statt SSH-Tunnel** (auf Matthias' Wunsch, Runbook sah SSH-Tunnel vor). Lief zunächst nicht — Ursache war ein **IP-Konflikt** (zwei Geräte mit `1.2.3.29`), gelöst durch DHCP-Renew → neue IP **`1.2.3.31`**. Falls die IP sich erneut ändert: `MOODLE_DOCKER_WEB_HOST` env var anpassen und `bin/moodle-docker-compose up -d` (recreated den Webserver-Container mit neuer wwwroot).
4. Die Performance-/Debug-Leiste auf der Startseite (Cache-Stats etc.) ist **gewollt** — `config.docker-template.php` setzt `DEBUG_DEVELOPER`. Kein Fehler.

## Stack starten/stoppen (immer mit diesen Env-Vars)

```bash
cd /opt/moodle-docker
export MOODLE_DOCKER_WWWROOT=/opt/moodle
export MOODLE_DOCKER_DB=mariadb
export MOODLE_DOCKER_WEB_PORT=0.0.0.0:8080
export MOODLE_DOCKER_WEB_HOST=1.2.3.31   # ggf. aktuelle LXC-IP prüfen: ip -4 -o addr show eth0
bin/moodle-docker-compose up -d      # hoch
bin/moodle-docker-compose ps         # Status
bin/moodle-docker-compose exec -T webserver <cmd>   # Befehle im Moodle-Container
bin/moodle-docker-compose down       # runter
```

## Zugang Moodle

- URL: `http://1.2.3.31:8080` (direkt im LAN erreichbar, **kein** SSH-Tunnel nötig)
- Sitename: „KI-Aufgabenbegleiter Testumgebung" (shortname `kiabtest`)
- Admin: `admin` / **[Initial-Passwort wurde Matthias mitgeteilt und soll bereits geändert worden sein — nicht hier dokumentiert]**

## Nächste Schritte (siehe Runbook für Details)

Offene Tasks (TaskList in dieser Session, ggf. mit `TaskList` neu erfassen):

- [ ] **Phase 3** — `local_ai_manager` installieren + AI-Connector mit OpenAI-Key konfigurieren. **Checkpoints:** Bezugsquelle für `local_ai_manager` mit Matthias klären (gleiche wie Nds-Prod), OpenAI-Key kommt aus `/etc/moo-gpt.env` der **moo-gpt-LXC** (Matthias überträgt manuell — niemals loggen/committen). Smoke-Test: einfacher Text-Request.
- [ ] **Phase 4** — Plugin deployen: `php admin/cli/upgrade.php --non-interactive` im Webserver-Container (Bind-Mount steht schon unter `local/ai_task_guide`). Verifizieren: Plugin sichtbar unter *Website-Administration → Plugins*, 4 Capabilities da. Deploy-Script ablegen (`git pull && … cli/upgrade.php`).
- [ ] **Phase 5** — `moodle-cs`/`local_codechecker` einrichten, gegen `local_ai_task_guide` laufen lassen, Lint-Baseline dokumentieren.
- [ ] **Abschluss** — Bericht nach `/tmp/report-moodle-testenv.md`: Versionen/Tags, Zugang, AI-Connector-Status, Plugin sichtbar?, codechecker-Baseline, offene Punkte, Deploy-Script-Pfad.
- [ ] **Danach:** AI-Manager-Bild-Spike (Spec kommt aus der Planungssession).

## Interaktive Checkpoints (auf Matthias warten)

1. Bezugsquelle `local_ai_manager` klären
2. OpenAI-Key (Secret, manuell übertragen)
3. ggf. AI-Manager-UI-Klicks im Browser

## Suggested skills

- `documentation-lookup` — `local_ai_manager`-Install/Connector-Konfiguration, XMLDB/CLI-Details für `cli/upgrade.php`, codechecker-Setup (nicht raten, nachschlagen).
- `handoff` — für den Abschlussbericht zurück an die Planungssession.
- Git/gh nur auf Matthias' Ansage; Push nur auf Aufforderung (gilt für `/opt/local_ai_task_guide`).
