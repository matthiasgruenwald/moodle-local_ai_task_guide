## Parent

#188

## What to build

Der Aufgabenchat geht ab jetzt über die KI-Naht statt direkt ans Fremdsystem — für beide Pfade: die reine Textantwort und die Antwort zu einem hochgeladenen Bild. Für Schüler ändert sich nichts: dieselbe Antwort, derselbe Gesprächskontext, dieselbe Fehlermeldung, wenn die KI ausfällt.

Der Aufbau der Gesprächskontext-Struktur bleibt beim bestehenden Prompt-Bau-Modul; die Naht nimmt ihn als Parameter entgegen.

Die beiden Testdateien, die diesen Pfad abdecken, verlieren ihren rund 70-zeiligen Connector-Mock-Stack und setzen stattdessen den Test-Fake über den DI-Container. Ihre Aussagen bleiben inhaltlich dieselben.

## Acceptance criteria

- [x] Text- und Bildpfad der Aufgabenchat-Antwort laufen über `ki_anfrage`; keine direkte Instanziierung des Fremdsystems mehr in diesem Modul
- [x] Die Fehler-Kennung des Aufgabenbots bleibt unverändert, Schüler sehen dieselbe Meldung wie vorher
- [x] Der Gesprächskontext wird weiterhin vom Prompt-Bau-Modul erzeugt und unverändert an die Naht gereicht
- [x] Der Test der Aufgabenchat-Antwort nutzt den Fake statt des Connector-Stacks
- [x] Der Webservice-Test zum Nachrichtenversand nutzt den Fake statt des Connector-Stacks; seine Aussagen bleiben inhaltlich unverändert
- [ ] Manuell verifizierbar: Schüler sendet eine Nachricht und erhält eine Antwort; Schüler lädt ein Bild hoch und erhält eine bildbezogene Antwort
- [ ] Zeilen-Coverage bleibt über dem gesetzten Gate

## Blocked by

- #189


## CI-Gates (Definition of Done für jedes Ticket)

Das Testschema aus #181 (`docs/testschema-local-ai-task-guide-2026-08-07.md`) gilt vollständig. Diese Gates sind blockierend und gehören zur Abnahme:

- [ ] **Coverage-Gate (Lines ≥ 80 %).** Die Baseline liegt bei **80,95 %** — nur 0,95 Punkte Puffer. Neue Module müssen von Anfang an mit abgedeckt sein; gut abgedeckten Code zu löschen senkt die Quote. Vor dem Abschluss die Zeile `Lines:` aus dem PHPUnit-Coverage-Output prüfen.
- [ ] **`@covers`-Annotationen stimmen.** PHPUnit läuft mit `--fail-on-warning`. Eine `@covers`-Annotation auf eine gelöschte oder umbenannte Klasse macht die CI rot. Wichtiger noch: `@covers` **begrenzt** die Coverage-Zählung — wandert Logik in ein neues Modul, muss die Annotation der abdeckenden Testdatei mitwandern bzw. erweitert werden, sonst zählt das neue Modul als ungedeckt.
- [ ] **Moodle Code Checker (phpcs)** grün — blockierend.
- [ ] **Moodle PHPDoc Checker** grün — blockierend. Neue Klassen und Methoden brauchen vollständige Docblocks inkl. `@param`/`@return`.
- [ ] **Plugin-Struktur-Validierung** und **Upgrade Savepoints** grün.
- [ ] **PHPUnit grün auf beiden DB-Treibern** (mariadb und pgsql).
- [ ] **Secret Scan (gitleaks)** grün.
- [ ] Nicht angefasst und deshalb ohne Nachweis: AMD-Build (Grunt) und Mustache-Lint — falls doch ein AMD- oder Template-Teil berührt wird, müssen die neu erzeugten Bundles mitcommittet werden.

Nicht Teil dieser Arbeit: JS-Unit-Tests für AMD-Module (im Testschema als Out of Scope geführt) und PHPStan (in #187 zurückgestellt).

