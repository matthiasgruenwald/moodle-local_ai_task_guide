# Handoff — Moodle-5.0-Testumgebung aufsetzen (interaktiv)

**Für:** Claude-Session **innerhalb der neuen Moodle-Test-LXC** (frisch angelegt auf dem Proxmox-Host).
**Modus:** **interaktiv/geführt** — nicht autonom durchrasen. An den markierten Checkpoints **stoppen** und auf Matthias warten (Host-Eingriffe, Secrets, Auth, Moodle-UI).
**Sprache:** Deutsch, knapp.

> Diese Datei liegt auf der **moo-gpt-LXC** unter `/tmp/`. Sie kommt nicht automatisch in die neue LXC — Matthias paste sie als **erste Nachricht** in die neue Claude-Session (oder per scp rüber).

---

## Was hier gebaut wird & warum

Eine **wegwerfbare Moodle-5.0-Testumgebung**, in der das neue Plugin `local_ai_task_guide` (Anzeigename **KI-Aufgabenbegleiter**) entwickelt **und** kontinuierlich gegen echtes Moodle geprüft wird (Install + codechecker + späterer AI-Manager-Bild-Spike).

**Diese LXC wird ab jetzt das Dev- *und* Test-Zuhause des Plugins** (ein Ort: editieren → bind-mount → testen). Die Entscheidungen dazu stehen in der moo-gpt-Repo (via GitHub lesen, **nicht** lokal — diese LXC hat kein `/opt/moo-gpt`):
- PRD: `docs/plans/prd-local-ai-task-guide-aufgabenbot.md`
- `docs/adr/0009-…md` **inkl. Nachtrag 2026-06-07** (Referenz via GitHub, Plugin-Umzug auf diese LXC, kein Sibling-Read mehr)

## Leitplanken (aus ADR 0009)

- moo-gpt = **lebende Referenz, read-only via `git fetch origin/dev`** — nie schreiben. Diese LXC hat ohnehin keinen Schreibweg dorthin.
- `local_ai_manager` / `block_ai_chat` werden **genutzt/abgeschaut, nicht verändert**.
- V1-Scope = PRD, eingefroren.
- Secrets (OpenAI-Key, Moodle-Admin-PW) **nie** committen — env-Files/.gitignore.

---

## Voraussetzung am Host (DU, Matthias — vor/außerhalb dieser Session)

Claude im Container kann **keine** Host-/LXC-Config ändern — diese Schritte laufen auf der **Proxmox-Host-Shell**, nicht in der neuen LXC.

### Schritt 0 — LXC anlegen (am Proxmox-Host)

1. **Debian-Template sicherstellen** (Storage `local`, Tag prüfen — ggf. neuere 12.x/13.x-Version):
   ```bash
   pveam update
   pveam available | grep -i debian-12
   pveam download local debian-12-standard_12.7-1_amd64.tar.zst   # Tag ggf. anpassen
   ```
2. **Container anlegen** (VMID `<ID>` frei wählen, `local-lvm` ggf. an dein Storage-Layout anpassen):
   ```bash
   pct create <ID> local:vztmpl/debian-12-standard_12.7-1_amd64.tar.zst \
     --hostname moodle-test \
     --cores 2 \
     --memory 4096 \
     --swap 512 \
     --rootfs local-lvm:20 \
     --net0 name=eth0,bridge=vmbr0,ip=dhcp \
     --unprivileged 1 \
     --features nesting=1,keyctl=1 \
     --password
   ```
   (Web-UI geht genauso — beim Erstellen unter „Features" `nesting` + `keyctl` aktivieren.)
3. **Verifizieren, dass die Config sitzt** — `/etc/pve/lxc/<ID>.conf` muss enthalten:
   ```
   features: nesting=1,keyctl=1
   ```
   Falls nicht (z. B. weil per Web-UI ohne Häkchen erstellt) → manuell ergänzen, danach Container neu starten.
4. **Starten & betreten:**
   ```bash
   pct start <ID>
   pct enter <ID>
   ```

### Im Container (noch DU, bevor die Claude-Session startet)

- Basis-Pakete + Docker + gh + Claude Code installieren:
  ```bash
  apt update && apt install -y git curl ca-certificates gnupg
  curl -fsSL https://get.docker.com | sh
  # gh: https://github.com/cli/cli/blob/trunk/docs/install_linux.md
  # Claude Code: npm i -g @anthropic-ai/claude-code  (oder dein gewohnter Installationsweg)
  ```
- **Verifizieren:** `docker run --rm hello-world` läuft durch.
  - ❌ Schlägt es mit Kernel-/Namespace-Fehlern fehl → **STOPP**: zurück zu Schritt 0, Config in `/etc/pve/lxc/<ID>.conf` prüfen. Fallback: `unprivileged: 0` (privileged) oder zusätzlich `lxc.apparmor.profile: unconfined` setzen, Container neu starten. Nicht in der Claude-Session herumbasteln — das ist reine Host-Sache.
- Sizing-Hinweis: 2 vCPU / 4 GB RAM / 20 GB Disk ist der Startwert aus ADR 0010. Falls Moodle+MariaDB+Docker eng werden (Swapping, OOM), am Host nachjustieren: `pct set <ID> --memory 6144` (Container-Neustart nötig).

Erst wenn `docker run --rm hello-world` lokal läuft: diese Handoff-Datei in die Claude-Session **innerhalb** der LXC pasten und Phase 1 starten.

---

## Ablauf (CLAUDE, mit Checkpoints)

### Phase 0 — Host-Prereq-Gate
- Docker vorhanden? sonst installieren (offizielles `get.docker.com` / distro-Paket).
- **Verifizieren:** `docker run --rm hello-world` läuft.
- ❌ Schlägt es fehl (nesting/keyctl) → **STOPP, Checkpoint:** Matthias muss die LXC-Config am Host fixen. Nicht selbst herumbasteln.

### Phase 1 — Auth & Kontext
- **Checkpoint (interaktiv):** Matthias führt `gh auth login` aus (privater Zugriff nötig).
- moo-gpt + Plugin-Repo holen (privat):
  - `gh repo clone matthiasgruenwald/moo-gpt /opt/ref/moo-gpt -- --depth=1` *(reine Referenz, shallow)*
  - `gh repo clone matthiasgruenwald/local_ai_task_guide /opt/local_ai_task_guide`
- PRD + ADR 0009 (inkl. Nachtrag) aus `/opt/ref/moo-gpt` lesen, Scope verinnerlichen.

### Phase 2 — Moodle 5.0 + MariaDB via Docker Compose
- `docker-compose.yml`: `bitnami/moodle` + `bitnami/mariadb`. **Exakten 5.0-Image-Tag auf Docker Hub verifizieren** (nicht raten) — via `documentation-lookup`/Web.
- Persistente Volumes (Moodle-Data, DB). Port-Mapping (z. B. `8080:8080`).
- **Plugin-Bind-Mount** vorbereiten: `./local_ai_task_guide → <moodle>/local/ai_task_guide` (Code live, übersteht Image-Updates — **nicht** ins Image backen).
- Stack hoch, Moodle-Erstinstallation abschließen.
- **Checkpoint:** Matthias bestätigt/setzt **Admin-Passwort** + Sitename. Zugang per **SSH-Tunnel** (kein cloudflared für Test).

### Phase 3 — `local_ai_manager` + Connector
- Plugin aus **offizieller Quelle** installieren (dieselbe wie im Nds-Prod — Bezugsquelle/Repo mit Matthias klären; moodle.org/plugins bzw. ISB/mebis-GitHub). 5.0-kompatibel ist bestätigt.
- **Checkpoint (Secret):** AI-Connector mit **OpenAI-Key** konfigurieren. Key kommt aus `/etc/moo-gpt.env` der **moo-gpt-LXC** — Matthias überträgt ihn manuell, **nicht** loggen/committen.
- Smoke-Test: ein einfacher Text-Request über AI-Manager funktioniert.

### Phase 4 — Plugin deployen
- `local_ai_task_guide` ist via Bind-Mount schon an Ort. `php admin/cli/upgrade.php --non-interactive` im Moodle-Container.
- **Verifizieren:** Plugin erscheint unter *Website-Administration → Plugins*, sauber installiert (4 Capabilities da).
- Kleines **Deploy-Script** ablegen: `git pull && docker compose exec … cli/upgrade.php` → „kein manuelles Hochladen".

### Phase 5 — codechecker (laufende Prüfung)
- `moodle-cs`/`local_codechecker` einrichten, gegen `local_ai_task_guide` laufen lassen → **Lint-Baseline** dokumentieren. (Erfüllt Matthias' „von Anfang an prüfen".)

### `block_ai_chat`
- **Nur Muster-Referenz, keine Laufzeit-Abhängigkeit.** Quelle holen zum Abschauen; optional installieren, um „wir brechen es nicht" zu prüfen. Kein Blocker, wenn es fehlt.

---

## Interaktive Checkpoints (hier auf Matthias warten)
1. Host-Config-Fix, falls Docker scheitert (Phase 0)
2. `gh auth login` (Phase 1)
3. Moodle-Admin-PW + Sitename (Phase 2)
4. OpenAI-Key für AI-Connector (Phase 3) — Secret
5. ggf. AI-Manager-UI-Klicks, die nur am Browser gehen

## Abschluss
- **Bericht-Handoff** nach `/tmp/report-moodle-testenv.md`: was läuft (Versionen/Tags), Zugang (Tunnel/Port), AI-Manager-Connector-Status, Plugin sichtbar?, codechecker-Baseline, offene Punkte/Blocker, Deploy-Script-Pfad. Matthias trägt das zurück in die Planungssession.
- **Danach direkt: AI-Manager-Bild-Spike** — die Spike-Spec schreibt die Planungssession, ausgeführt wird sie hier. Ende-Zustand dieser Session sollte „spike-bereit" sein (Moodle grün, AI-Manager mit Bild-fähigem Connector).

## Suggested skills
- `documentation-lookup` — Bitnami-Moodle-Tag, AI-Manager-Install, XMLDB/CLI-Details (nicht aus dem Gedächtnis).
- `handoff` — für den Bericht zurück.
- Git-/gh-Befehle nur auf Matthias' Ansage ausführen; sonst Terminal-Block. Push nur auf Aufforderung.
