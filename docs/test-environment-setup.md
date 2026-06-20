# Moodle-5.0-Testumgebung aufsetzen (interaktiver Runbook)

**Für:** Claude-Session **innerhalb der dedizierten Moodle-Test-LXC**.
**Modus:** **interaktiv/geführt** — nicht autonom durchrasen. An den markierten Checkpoints **stoppen** und auf Matthias warten (Host-Eingriffe, Secrets, Auth, Moodle-UI).
**Sprache:** Deutsch, knapp.

> Dieser Runbook liegt im Plugin-Repo (`docs/`) — die neue Session liest ihn aus dem Klon, kein Paste über Hosts nötig.

Entscheidungsgrundlage: ADR 0010 (dieses Repo, `docs/adr/`), ADR 0009 inkl. Nachtrag (moo-gpt-Repo) und PRD (`moo-gpt:docs/plans/prd-local-ai-task-guide-aufgabenbot.md`).

---

## Was hier gebaut wird & warum

Eine **wegwerfbare Moodle-5.0-Testumgebung**, in der das Plugin `local_ai_task_guide` (Anzeigename **KI-Aufgabenbegleiter**) entwickelt **und** kontinuierlich gegen echtes Moodle geprüft wird (Install + codechecker + AI-Manager-Bild-Spike).

**Diese LXC ist ab jetzt Dev- *und* Test-Heim des Plugins** (ein Ort: editieren → bind-mount → testen). moo-gpt-Referenz wird **read-only via `git fetch origin/dev` aus GitHub** gelesen (kein `/opt/moo-gpt` hier, kein Sibling-Read — ADR-0009-Nachtrag).

## Leitplanken (aus ADR 0009/0010)

- moo-gpt = lebende Referenz, **read-only via GitHub** — nie schreiben.
- `local_ai_manager` / `block_ai_chat` werden **genutzt/abgeschaut, nicht verändert**.
- V1-Scope = PRD, eingefroren.
- Secrets (OpenAI-Key, Moodle-Admin-PW) **nie** committen — env-Files/.gitignore.

---

## Voraussetzung am Host (Matthias — vor/außerhalb dieser Session)

Claude im Container kann **keine** Host-/LXC-Config ändern. Vor dem Start sicherstellen:
- LXC: Debian 12/13, **unprivileged ok**, Sizing ~**2 vCPU / 3–4 GB / 20 GB**.
- In `/etc/pve/lxc/<id>.conf`: **`features: nesting=1,keyctl=1`** (Docker braucht das). Fallback bei Zicken: privileged oder `lxc.apparmor.profile: unconfined`.
- Im Container vorinstalliert: `git`, `gh`, `curl`, **Claude Code**. Dann Session starten.

---

## Ablauf (Claude, mit Checkpoints)

### Phase 0 — Host-Prereq-Gate
- Docker vorhanden? sonst installieren. **Verifizieren:** `docker run --rm hello-world`.
- ❌ Fehlschlag (nesting/keyctl) → **STOPP, Checkpoint:** Matthias fixt die LXC-Config am Host.

### Phase 1 — Auth & Kontext
- **Checkpoint:** Matthias führt `gh auth login` aus (privater Zugriff nötig).
- Repos holen: `gh repo clone matthiasgruenwald/moo-gpt /opt/ref/moo-gpt` (Referenz) und `gh repo clone matthiasgruenwald/local_ai_task_guide` (Arbeitskopie).
- PRD + ADR 0009 (inkl. Nachtrag) aus `/opt/ref/moo-gpt` lesen.

### Phase 2 — Moodle 5.0 + MariaDB via Docker Compose
- `docker-compose.yml`: `bitnami/moodle` + `bitnami/mariadb`. **Exakten 5.0-Image-Tag auf Docker Hub verifizieren** (nicht raten).
- Persistente Volumes; Port-Mapping (z. B. `8080:8080`).
- **Plugin-Bind-Mount:** `./local_ai_task_guide → <moodle>/local/ai_task_guide` (**nicht** ins Image backen).
- Stack hoch, Moodle-Erstinstallation abschließen.
- **Checkpoint:** Matthias bestätigt **Admin-PW** + Sitename. Zugang per **SSH-Tunnel**.

### Phase 3 — `local_ai_manager` + Connector
- Aus **offizieller Quelle** installieren (dieselbe wie Nds-Prod — Bezug mit Matthias klären). 5.0-kompatibel bestätigt.
- **Checkpoint (Secret):** AI-Connector mit **OpenAI-Key** (aus `/etc/moo-gpt.env` der moo-gpt-LXC, von Matthias übertragen — nicht loggen/committen).
- Smoke-Test: einfacher Text-Request über AI-Manager läuft.

### Phase 4 — Plugin deployen
- Bind-Mount steht → `php admin/cli/upgrade.php --non-interactive`.
- **Verifizieren:** Plugin unter *Plugins* sichtbar, 4 Capabilities da.
- **Deploy-Script** ablegen: `git pull && … cli/upgrade.php`.

### Phase 5 — codechecker
- `moodle-cs`/`local_codechecker` einrichten, gegen `local_ai_task_guide` laufen lassen → **Lint-Baseline** dokumentieren.

### `block_ai_chat`
- Nur Muster-Referenz, keine Laufzeit-Abhängigkeit. Quelle zum Abschauen holen; optional installieren. Kein Blocker.

---

## Interaktive Checkpoints (auf Matthias warten)
1. Host-Config-Fix, falls Docker scheitert (Phase 0)
2. `gh auth login` (Phase 1)
3. Moodle-Admin-PW + Sitename (Phase 2)
4. OpenAI-Key für AI-Connector (Phase 3) — Secret
5. ggf. AI-Manager-UI-Klicks im Browser

## Abschluss
- **Bericht-Handoff** nach `/tmp/report-moodle-testenv.md`: Versionen/Tags, Zugang, AI-Connector-Status, Plugin sichtbar?, codechecker-Baseline, offene Punkte, Deploy-Script-Pfad. Matthias trägt das zurück in die Planungssession.
- **Danach: AI-Manager-Bild-Spike** — Spec aus der Planungssession, Ausführung hier. Ende-Zustand: „spike-bereit" (Moodle grün, AI-Manager mit bild-fähigem Connector).

## Suggested skills
- `documentation-lookup` — Bitnami-Moodle-Tag, AI-Manager-Install, XMLDB/CLI-Details.
- `handoff` — für den Bericht zurück.
- Git-/gh nur auf Matthias' Ansage; Push nur auf Aufforderung.
