# ADR 0010 — Moodle-Testumgebung: dedizierte Proxmox-LXC mit Docker

**Status:** Akzeptiert
**Datum:** 2026-06-07
**Bezug:** PRD `prd-local-ai-task-guide-aufgabenbot.md`, ADR 0009 (inkl. Nachtrag), Setup-Runbook `/tmp/handoff-moodle-testenv-setup.md`

## Kontext

V1 soll **früh und laufend** gegen echtes Moodle 5.0 geprüft werden (Plugin-Install, `codechecker`, AI-Manager-Bild-Spike) statt Big-Bang am Ende. `codechecker`/`tool_pluginskel` und der Spike brauchen eine **laufende** Moodle-Instanz mit `local_ai_manager`. Der moo-gpt-Pilot läuft produktiv und darf nicht gefährdet werden. Für Moodle gibt es kein Proxmox-Helper-Script; Bitnami-Docker-Images sind verfügbar. Homeserver-Ressourcen sind knapp.

## Entscheidung

- **Dedizierte, wegwerfbare Proxmox-LXC** (nicht VM — VMs reservieren stur RAM; LXC teilt den Kernel), `features: nesting=1,keyctl=1`, darin **Docker Compose**: `bitnami/moodle` (5.0-Tag verifizieren) + `bitnami/mariadb`.
- **Getrennt vom Pilot** — Isolation, eigener Update-Zyklus, neu-baubar.
- Diese LXC ist zugleich **Dev- und Test-Heim** des Plugins (ein Ort: editieren → bind-mount → testen). Folgt aus dem ADR-0009-Nachtrag (moo-gpt-Referenz via GitHub, kein Sibling-Read mehr).
- Plugin-Code per **Bind-Mount** als Volume nach `local/ai_task_guide`, **nicht** ins Image gebacken — Änderungen live, übersteht Image-Updates. Deploy = `git pull` + `php admin/cli/upgrade.php`, scriptbar (kein manuelles Hochladen).
- **Update-Strategie:** versions-gepinnte Image-Tags → bump + `compose up -d` recreate; Daten in Volumes persistent.
- `local_ai_manager` = **harte Laufzeit-Abhängigkeit** (5.0-ready, in Nds-Prod erprobt), Connector mit OpenAI-Key. `block_ai_chat` = **nur Muster-Referenz, keine Laufzeit-Abhängigkeit**; seine Abwesenheit ist **kein** Blocker.
- `moodle-cs`/`codechecker` laufend gegen das Plugin.

## Alternativen verworfen

- **VM statt LXC:** reserviert Ressourcen stur — am Homeserver unerwünscht.
- **Natives LAMP-Moodle in LXC:** Updates manuell (kein Helper-Script); Image-Tags sind einfacher.
- **Docker auf der Pilot-LXC:** Risiko für den Produktiv-Pilot.
- **Plugin ins Image backen:** Rebuild pro Code-Änderung, killt die schnelle Iteration.

## Konsequenzen

- Plugin-Arbeitskopie zieht auf diese LXC; `/opt/local_ai_task_guide` auf der Pilot-LXC wird überflüssig.
- Spike + `codechecker` laufen hier; Voraussetzung für die V1-Bauphase.
- Zugang zur Test-Moodle-UI per SSH-Tunnel (kein cloudflared für Test).
