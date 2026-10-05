# local_ai_task_guide — KI-Aufgabenbegleiter

Moodle-Zusatzplugin (Component `local_ai_task_guide`), das echte Moodle-Aktivitätsseiten
um einen aufgabenbezogenen Aufgabenbot ergänzt — auf Basis von `local_ai_manager` und im
visuellen Anschluss an `block_ai_chat`.

**Status:** Beta (v0.2.0). Zielversion: Moodle 5.0 oder neuer (siehe `version.php`).

## Verbindliche Produktentscheidungen

- PRD: `docs/plans/prd-local-ai-task-guide-aufgabenbot.md` (Master hier seit 2026-06-07;
  Kopie in `moo-gpt` ist veraltet/nicht mehr Source of Truth)
- ADR 0009 (Repo-/Referenz-Entscheidung): `docs/adr/0009-local-ai-task-guide-eigenes-repo-moo-gpt-lebende-referenz.md`
  (Master hier — die ursprünglich angenommene Spiegelung aus `moo-gpt` fand nie statt)
- Domain-Glossar: `GLOSSARY.md`

`moo-gpt` (`/opt/ref/moo-gpt` auf der `moodle-dev`-LXC) ist die **lebende Referenz**
für Prompts, Algorithmen und Verhalten des geteilten didaktischen Kerns — read-only,
niemals verändert oder kopiert (siehe ADR 0009). Produkt-/Architekturentscheidungen
für `local_ai_task_guide` selbst (PRD, ADRs) leben dagegen hier, nicht dort.

## Was dieses Plugin NICHT neu baut

Auth/Caps, DB-Zugriff, AI-Connector/Logging, Chat-UI-Muster und Kontextzugriff kommen
aus Moodle-Core, `local_ai_manager` und `block_ai_chat`. Siehe ADR 0009, Abschnitt
„Was Moodle/Plugins liefern".

## Chat-Oberfläche

Die Oberfläche der KI-Aufgabenhilfe übernimmt bewusst Aufbau und Stil von
`block_ai_chat`, bleibt aber ein eigenes Widget mit eigenem Verlauf und Aufgabenprofil.
`block_ai_chat` ist keine Plugin-Abhängigkeit: Bei dessen Updates wird die lokale
Oberfläche manuell gegen die aktuelle Referenz abgeglichen und bei Bedarf angepasst.

Die lokale Aufgabenchat-UI-Naht (Issue #102): Launcher, Header,
Aufgabenprofil-Identität, View-Shell und lokale Domänregeln bleiben lokal; die
Naht besitzt nur die Chat-Oberfläche. Deren einzelne Nachrichten-Projektion
`templates/aufgabenbot_message.mustache` rendert gespeicherte Nachrichten beim
Reload und ankommende Nachrichten live clientseitig (AMD `core/templates`)
identisch. Die Projektion ist visuell/verhaltenstechnisch von `block_ai_chat`
3.3 informiert (`templates/components/message.mustache`,
`amd/src/components/message.js`, `amd/src/components/chat.js`, Copyright 2024
ISB Bayern, GNU GPL v3+); die GPL-Provenance steht im Template. Es gibt weder
Laufzeit-Import noch -Aufruf von `block_ai_chat`.

## Sprachen

Moodles Plugin-Richtlinie empfiehlt, nur `lang/en` mitzuliefern und Übersetzungen über
lang.moodle.org zu pflegen. `lang/de` wird hier bewusst trotzdem mitgeliefert: Zielgruppe
sind deutsche Schulen, PRD und GLOSSARY.md sind vollständig deutsch, und eine Lücke bis zur
ersten lang.moodle.org-Synchronisation wäre für den praktischen Einsatz nicht akzeptabel.

## Anforderungen

- Moodle 5.0 oder neuer
- `local_ai_manager` (KI-Backend-Anbindung)

## Installation

Plugin-Verzeichnis: `local/ai_task_guide`. Das Marketplace-Paket enthält den
Top-Level-Ordner `ai_task_guide` zur direkten Installation in `local/`.

## Datenschutz

Das Plugin implementiert die Moodle-Privacy-API (`classes/privacy/provider.php`).
Gespeichert werden Conversation- und Nachrichtendaten der Schüler:innen pro Aktivität.
Nachrichteninhalte werden zur Beantwortung an einen externen KI-Dienst übermittelt
(siehe Privacy-Metadaten). Avatar-Dateien sind Administrationskonfiguration und
enthalten keine personenbezogenen Daten.

## Lizenz

GNU GPL v3 oder neuer — siehe [LICENSE](LICENSE).

## Quellcode und Issue-Tracker

- Repository: https://github.com/matthiasgruenwald/moodle-local_ai_task_guide
- Issues: https://github.com/matthiasgruenwald/moodle-local_ai_task_guide/issues

## Screenshots

Screenshots für den Marketplace-Eintrag werden vor dem ersten Release ergänzt.

## Entwicklung

Branch: `dev`. Commits nach Conventional Commits (`feat/fix/docs/chore/refactor`).
Push/Remote nur auf explizite Aufforderung.

### AMD-Build in der Moodle-Testumgebung

Der Webserver-Container enthält keinen Node-Builder. AMD-Dateien werden deshalb im
Host-Checkout `/opt/moodle` gebaut. Moodle 5.0 verlangt Node 22; ohne eine globale
Installation genügt der folgende Einmal-Builder. Vor dem ersten Lauf die Moodle-
Dependencies mit `npm ci` in `/opt/moodle` installieren.

Der Plugin-Quellbaum muss dabei als **Bind-Mount**, nicht als Symlink, im
Moodle-Checkout liegen: Ein Symlink lässt ESLint die Moodle-Konfiguration für
AMD-Module nicht finden.

```bash
cd /opt/moodle/local
[ ! -L ai_task_guide ] || rm ai_task_guide
mkdir -p ai_task_guide
mountpoint -q ai_task_guide || mount --bind /opt/local_ai_task_guide ai_task_guide

cd /opt/moodle
npx --yes --package=node@22 node ./node_modules/grunt/bin/grunt amd \
  --root=local/ai_task_guide
```

`npm audit fix` und `browserslist --update-db` nicht ausführen: Sie ändern
Moodles Entwicklungsabhängigkeiten, nicht den Plugin-Build. Der Bind-Mount gilt
bis zum Neustart und kann mit `umount /opt/moodle/local/ai_task_guide` entfernt
werden.
