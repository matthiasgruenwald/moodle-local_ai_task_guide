# Moodle Marketplace: Release-Anforderungen

Stand: 22. Juli 2026. Diese Checkliste fasst ausschließlich offizielle Moodle-Quellen zusammen. Sie ist ein Release-Gate, keine Aussage über den aktuellen Umsetzungsstand des Plugins.

## Veröffentlichung und Paket

- [ ] Der Frankenstyle-Name `local_ai_task_guide` ist im Marketplace eindeutig.
- [ ] Das Release ist **eine** ZIP-Datei mit genau einem Unterordner `ai_task_guide`, die direkt unter `local/` entpackt installiert werden kann.
- [ ] `version.php`, `lang/en/local_ai_task_guide.php` mit `pluginname` und `README.md` sind enthalten; `version.php` erklärt Version, Mindest-Moodle und alle Plugin-Abhängigkeiten.
- [ ] Beschreibung, Installationsanleitung, Abhängigkeiten, Nutzungs-/Datenschutzhinweise, öffentlicher Quellcode, Issue-Tracker und Screenshots sind für die Marketplace-Seite bereit. Das Plugin muss ohne einen vom Admin auszuführenden Composer-Schritt funktionieren.
- [ ] GPL v3 oder später, korrekte Copyright-Header und eine aktuelle, unterstützte Moodle-Version sind ausgewiesen.

Quellen: [Plugin contribution checklist](https://moodledev.io/general/community/plugincontribution/checklist), [Plugin validation](https://docs.moodle.org/dev/Plugin_validation), [Plugin files](https://docs.moodle.org/dev/Plugin_files).

## Code, Sicherheit und automatische Prüfungen

- [ ] PHP folgt Moodle/PSR-12-Stil: GPL-Header, PHPDoc mit `@package local_ai_task_guide`, englische Namen/Kommentare, typisierte neue APIs, Klassen in `classes/` und keine unpräfixierten globalen Symbole.
- [ ] Jede Einstellung liegt in `config_plugins`, wird über `get_config()`/`set_config()` gelesen/geschrieben und ist in `settings.php` als `local_ai_task_guide/settingname` benannt.
- [ ] UI-Texte kommen aus `lang/en`; CSS-Selektoren sind auf das Plugin beschränkt.
- [ ] Eingaben nutzen Moodle-Parameterfunktionen mit Typ; SQL nutzt DML und Platzhalter; schreibende Browser-Aktionen prüfen `sesskey`; Anzeige **und** Aktion prüfen `require_login()` und passende Capabilities.
- [ ] Release-ZIP vorab durch die Directory-Prechecks führen: PHP-Lint, PHP_CodeSniffer, JavaScript-, CSS- und PHPDoc-Check sowie Upgrade-Savepoints. Diese Checks ersetzen keinen Funktions- oder Sicherheitsreview.

Quellen: [Coding style](https://docs.moodle.org/dev/Coding_Style), [Plugin contribution checklist](https://moodledev.io/general/community/plugincontribution/checklist), [Plugin code prechecks](https://moodledev.io/general/community/plugincontribution/codeprechecks).

## Datenschutz und externe KI

- [ ] Der Chatbot erhält `classes/privacy/provider.php`. Ein `null_provider` ist nur zulässig, wenn das Plugin keinerlei personenbezogene Daten verarbeitet oder weitergibt.
- [ ] Für Prompt-/Antwortdaten, Nutzerbezüge, Einstellungen mit Personenbezug, Avatar-Dateien und die Übermittlung an ein externes KI-System implementiert der Provider die Metadaten- und Request-Schnittstellen: Speicherorte erklären, Daten exportieren und löschen; bei Request-Providern außerdem die betroffenen Nutzer im Kontext auffinden und Sammellöschung unterstützen.
- [ ] Metadata beschreibt alle lokalen Tabellen, Felder, Nutzerpräferenzen und das Filesystem/den externen Dienst mit Sprachstrings. Die Marketplace-Beschreibung erklärt dieselben Datenflüsse verständlich.
- [ ] Vor Freigabe werden Export und Löschung mit echten Chat- und Avatar-Daten getestet.

Die Privacy API verlangt für personenbezogene Daten einen Metadata Provider sowie Export und Löschung; die Contributor-Checkliste nennt eine korrekte Privacy API bei externen Systemen ausdrücklich als Freigabevoraussetzung.

Quelle: [Privacy API](https://moodledev.io/docs/5.0/apis/subsystems/privacy), [Plugin contribution checklist – Privacy](https://moodledev.io/general/community/plugincontribution/checklist).

## Avatar-Dateien: Moodle File API statt Serverpfade

- [ ] Avatare nicht als eigene Dateien im Server-Dateisystem speichern. Sie gehören in Moodle File Storage.
- [ ] Eine Datei ist über `contextid`, Component `local_ai_task_guide`, Filearea (etwa `avatar`) und `itemid` eindeutig. Für genau einen Avatar pro Nutzer ist der User-Kontext mit `itemid` `0` die kleinste passende Modellierung; bei mehreren Avatar-Datensätzen wird deren Datenbank-ID als `itemid` genutzt.
- [ ] URLs entstehen mit `moodle_url::make_pluginfile_url()`. `local_ai_task_guide_pluginfile()` in `lib.php` whitelistet Kontext und Filearea und prüft Login, Capability und Eigentümerschaft, bevor sie `send_stored_file()` aufruft.
- [ ] Der Privacy Provider deklariert die Filesystem-Nutzung und exportiert/löscht Avatar-Dateien zusammen mit den übrigen Nutzerdaten.

Quelle: [File API](https://moodledev.io/docs/5.0/apis/subsystems/files), [Privacy API](https://moodledev.io/docs/5.0/apis/subsystems/privacy).

## Datenbank, Installation und Upgrade

- [ ] `db/install.xml` enthält stets das vollständige aktuelle Schema und wird mit dem XMLDB Editor erzeugt/gepflegt.
- [ ] Jede Änderung nach einer veröffentlichten Version hat einen monotonen Versionsschritt in `db/upgrade.php`, einen erfolgreichen `upgrade_plugin_savepoint()` und eine höhere `version.php`; `install.xml` wird gleichzeitig auf den neuen Zielstand gebracht.
- [ ] Tabellen tragen das Präfix `local_ai_task_guide_`; Datenzugriffe verwenden die Moodle DML API, nicht datenbankspezifisches SQL.
- [ ] Einstellungen liegen nicht in der globalen Tabelle `config`.

Quellen: [Plugin upgrades](https://moodledev.io/docs/5.0/guides/upgrade), [Plugin files](https://docs.moodle.org/dev/Plugin_files), [Plugin contribution checklist](https://moodledev.io/general/community/plugincontribution/checklist).

## Test-Gate vor dem ersten öffentlichen Release

- [ ] PHPUnit-Tests für neue Datenschutz- und Avatar-Pfade: nur Eigentümer/berechtigte Personen erhalten die Datei; unberechtigte Zugriffe scheitern; Export und Nutzer-/Kontextlöschung enthalten bzw. entfernen Avatar und Chatdaten.
- [ ] Installations- und Upgrade-Pfad von einer veröffentlichten Version testen, sobald Schema oder gespeicherte Daten hinzukommen.
- [ ] Plugin mit aktivem Developer Debugging testen: keine Warnings, Notices oder Fehler.
- [ ] Mindestens MySQL und PostgreSQL testen oder eine technisch begründete Einschränkung transparent in README und Marketplace-Beschreibung erklären.
- [ ] UI-Menüs manuell in einer echten Moodle-Instanz testen; bei dauerhafter kritischer Navigation zusätzlich ein Behat-Szenario erwägen.

Quellen: [Plugin contribution checklist](https://moodledev.io/general/community/plugincontribution/checklist), [Writing PHPUnit tests](https://moodledev.io/docs/5.1/guides/testing), [Plugin code prechecks](https://moodledev.io/general/community/plugincontribution/codeprechecks).
