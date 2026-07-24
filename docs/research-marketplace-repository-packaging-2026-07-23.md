# Moodle Marketplace: Repository und Paketstruktur

Stand: 23. Juli 2026. Quellen sind offizielle Moodle-Entwicklerdokumentation; die ältere Validierungsseite ist weiterhin die präzise Beschreibung der automatischen ZIP-Prüfungen.

## Ergebnis für `local_ai_task_guide`

**Das Repository muss nicht intern umgeordnet werden.** Seine Wurzel ist bereits die Plugin-Wurzel: `version.php`, `lang/` und `classes/` liegen direkt dort. Moodle empfiehlt genau dieses Layout ([Plugin contribution](https://moodledev.io/general/community/plugincontribution)).

Der GitHub-Name `local_ai_task_guide` weicht jedoch von der **Empfehlung** `moodle-{plugintype}_{pluginname}` ab, hier also `moodle-local_ai_task_guide` ([Contribution checklist](https://moodledev.io/general/community/plugincontribution/checklist)). Das ist kein Paket- oder Komponentenfehler. Ein Umbenennen wäre eine separate GitHub-/URL-Entscheidung; die Plugin-Dateien bleiben dabei unverändert.

## Verbindliche Paketform

- Der Componentname folgt `<Plugintyp>_<Ordnername>`; der Ordnername ist klein geschrieben ([Frankenstyle component names](https://moodledev.io/general/development/policies/codingstyle/frankenstyle)). `local_ai_task_guide` und `ai_task_guide` stimmen daher korrekt zusammen.
- Der Name mit Frankenstyle-Präfix muss im Marketplace eindeutig sein; bei Namenskollision muss der neue Eintrag umbenannt werden ([Plugin validation – automatic validation](https://docs.moodle.org/dev/Plugin_validation#Automatic_validation)). Vor dem ersten Upload ist `local_ai_task_guide` dort zu prüfen.
- Das Release ist eine ZIP mit **genau einem** Top-Level-Ordner `ai_task_guide/`. Dessen Inhalt muss direkt nach `local/ai_task_guide/` entpackbar sein, inklusive `version.php`, `lang/en/local_ai_task_guide.php` mit `pluginname` und `README.md` ([Plugin validation – automatic validation](https://docs.moodle.org/dev/Plugin_validation#Automatic_validation)).
- Die ZIP, nicht das Quell-Repository, ist der Gegenstand der automatischen Prüfung. Moodle erwartet genau einen Extraktionsordner und verwendet dessen Namen als Plugin-Ordner ([`core_plugin_manager::get_plugin_zip_root_dir()`](https://phpdoc.moodledev.io/main/d3/dc6/classcore_1_1plugin__manager.html)).

## Ticket-Folge

Das bestehende Ticket **„Marketplace-Paket und Release-Metadaten vervollständigen“** deckt die erforderliche Arbeit ab, wenn seine Akzeptanzkriterien ausdrücklich enthalten:

- reproduzierbar eine ZIP mit `ai_task_guide/` als einziger Wurzel erstellen und validieren;
- Einzigartigkeit von `local_ai_task_guide` im Marketplace prüfen;
- entscheiden, ob die empfehlenswerte externe Repository-Umbenennung nach `moodle-local_ai_task_guide` erfolgt, und dann die öffentlichen URLs aktualisieren.

Ein eigenes Ticket ist nur sinnvoll, falls die GitHub-Umbenennung organisatorisch separat entschieden oder durchgeführt werden muss; sie blockiert die technische Paketstruktur nicht.
