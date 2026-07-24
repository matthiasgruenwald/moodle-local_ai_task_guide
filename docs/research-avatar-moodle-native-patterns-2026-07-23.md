# Moodle-native Muster für Bot-Avatare

Stand: 23. Juli 2026. Primärquellen: installierter Moodle-5.0-Stand `MOODLE_500_STABLE` (Commit `3087780dc4668773709ee064839a0ea2773cdf30`) und die entsprechenden offiziellen Core-Quellen.

## Ergebnis

Moodle Core hat **keine allgemeine, gemeinsam verwaltete Avatar-/Bildbibliothek** für Plugins. Profil- und Gruppenbilder sind jeweils Identitätsbilder ihrer eigenen Entität; sie dürfen nicht als Avatar eines Aufgabenprofils zweckentfremdet werden.

Die kleinste wiederverwendbare Lösung ist daher:

1. Eine kleine, versionierte Auswahl von **mit dem Plugin ausgelieferten** Bot-Illustrationen als String-Werte im bestehenden Feld `local_ai_task_guide_profile.icon`.
2. Optional genau **ein** eigenes Bild pro Aufgabenprofil über den Moodle-`filemanager`, gespeichert im Aktivitätskontext unter `local_ai_task_guide` / `avatar` / Item-ID des Aufgabenprofils.
3. Wiederverwendung ohne neue Bibliothek: Lehrkräfte legen persönliche Bilder einmal unter *Private Dateien* ab und wählen sie im normalen File Picker aus. Moodle kopiert die gewählte Datei in den Avatar-Bereich des Profils; es entsteht ausdrücklich keine fragile Referenz auf eine persönliche Datei.

Damit bleibt der Avatar Kurs-/Aktivitätskonfiguration und keine neue userbezogene Avatar-Domain.

## Vorbilder und Grenzen

| Bedarf | Moodle-Vorbild | Übertragbare Erkenntnis |
| --- | --- | --- |
| Eingebaute Auswahl | Kein Avatar-Katalog vorhanden. Core-Icons (`pix_icon`) sind benannte UI-Assets, keine auswählbare Medienbibliothek. | Für 6–12 Bot-Presets genügt eine feste Plugin-Liste mit lokalen Assets. Kein Schema und keine Administration nötig. |
| Persönliche, wiederverwendbare Bilder | Das Repository **Private Dateien** durchsucht `user/private` im Kontext der eingeloggten Person. | Der File Picker ist die vorhandene Bibliothek. Die Datei kann erneut ausgewählt werden, aber der Avatar erhält eine Kopie im Kurskontext. |
| Bild hochladen und auswählen | Das Datenbankfeld „Bild“ verwendet `form_filemanager` mit `maxfiles = 1`, `accepted_types = web_image`, `FILE_INTERNAL`, Draft-Area-Vorbereitung und dauerhaftem File-Area-Speichern. | Genau dieses Muster passt für einen einzelnen Avatar. |
| Avatar-Optimierung | Nutzer- und Gruppenbilder verwenden `process_new_icon()` zum quadratischen Zuschneiden und Erzeugen mehrerer Varianten. | Nur einsetzen, wenn die Produktentscheidung zwingend runde/mehrere Rastergrößen verlangt. Für ein Widget genügt das Original mit CSS; keine Bildpipeline bauen. |

### Private Dateien sind die vorhandene Benutzerbibliothek

`repository_user` listet ausschließlich `user/private` im User-Kontext auf und liefert für Bilder Vorschaubilder; seine erlaubten Rückgabetypen sind `FILE_INTERNAL | FILE_REFERENCE` ([Core-Quelle](https://github.com/moodle/moodle/blob/3087780dc4668773709ee064839a0ea2773cdf30/repository/user/lib.php#L36-L151)). Ein `filemanager` mit `FILE_INTERNAL` speichert die gewählte Datei anschließend in der File-Area des Plugins. Das ist die gewünschte Ownership-Grenze: Private Dateien bleiben private Quelle; der ausgewählte Avatar wird Kursinhalt.

### Auswahl plus Upload: das passende Form-Muster

Das Bildfeld der Datenbankaktivität setzt genau die sinnvollen Grenzen: `maxfiles = 1`, `accepted_types = web_image`, `return_types = FILE_INTERNAL` und den aktuellen Kontext; zuvor wird mit `file_prepare_draft_area()` geladen ([Core-Quelle](https://github.com/moodle/moodle/blob/3087780dc4668773709ee064839a0ea2773cdf30/mod/data/field/picture/field.class.php#L38-L133)). Auf Speichern folgt `file_save_draft_area_files()` in eine komponenteneigene Area ([ebenda](https://github.com/moodle/moodle/blob/3087780dc4668773709ee064839a0ea2773cdf30/mod/data/field/picture/field.class.php#L280-L295)).

Für `local_ai_task_guide` heißt das konkret: Beim Laden des Aufgabenprofil-Formulars Draft Area aus `context_module(cmid)`, Komponente `local_ai_task_guide`, Filearea `avatar`, Item-ID `profile.id` vorbereiten; beim Speichern in genau diese Area übertragen. Die vorhandene 1:1-Beziehung Profil–`cmid` ist bereits der passende stabile Item-ID-Anker. Zugriff auf die ausgelieferte Datei gehört in eine enge `local_ai_task_guide_pluginfile()`-Prüfung; Upload/Änderung bleibt bei `local/ai_task_guide:manageprofile`.

### Warum Profil- und Gruppenbilder keine Lösung sind

Der Core speichert Profilbilder im User-Kontext als `user/icon` und koppelt sie an `user.picture`; die Bearbeitung nutzt ebenfalls einen Filemanager und anschließend `process_new_icon()` ([Profilformular](https://github.com/moodle/moodle/blob/3087780dc4668773709ee064839a0ea2773cdf30/user/editlib.php#L350-L369), [Speichern](https://github.com/moodle/moodle/blob/3087780dc4668773709ee064839a0ea2773cdf30/lib/classes/user.php#L647-L704)). Gruppenbilder folgen analog `group/icon` im Kurskontext, Item-ID Gruppen-ID ([Core-Quelle](https://github.com/moodle/moodle/blob/3087780dc4668773709ee064839a0ea2773cdf30/group/lib.php#L398-L448)). Beide haben eigene Identität, Berechtigungen und Löschsemantik — für einen Bot im Aufgabenprofil die falsche Domain.

`process_new_icon()` schneidet zentriert quadratisch zu und erzeugt 35×35, 100×100 und 512×512 Pixel ([Core-Quelle](https://github.com/moodle/moodle/blob/3087780dc4668773709ee064839a0ea2773cdf30/lib/gdlib.php#L27-L174)). Das ist gute Referenz, aber unnötig für die erste Avatar-Version: Der Widget-Avatar kann das eine Original responsiv anzeigen.

## Datenschutz, Löschen und Kopieren

* Das Profil ist vorhandene Aktivitätskonfiguration mit `usermodified`, keine personenbezogene Lernendendatenhaltung. Ein Bild in dessen Filearea sollte daher als gemeinsam sichtbarer Kursinhalt behandelt werden; beim Ersetzen oder Löschen des Profils muss die `avatar`-Area gelöscht werden.
* Die vorhandene Privacy-Begründung des Plugins behandelt `local_ai_task_guide_profile` bewusst als Konfiguration und nicht als personenbezogenen Datensatz ([provider.php](../classes/privacy/provider.php)). Dieses Modell bleibt nur sauber, wenn keine „meine Avatar-Bibliothek“-Tabelle oder personenbezogene Referenz ergänzt wird. Die persönliche Originaldatei bleibt in *Private Dateien* und fällt unter deren Core-Privacy-Handling.
* Falls ein hochgeladenes Bild selbst personenbezogene Daten enthält oder die Lehrkraft dessen Export verlangt, muss die Produktentscheidung festlegen, ob Kurskonfigurationsdateien im Export des `usermodified` erscheinen. Das ist eine Datenschutz-/Produktfrage, keine automatische Eigenschaft von File API; keine neue personenbezogene Bibliothek zu bauen vermeidet sie weitgehend.
* Dateien in einer Aktivitäts-Filearea werden nicht automatisch durch Kurskopie/Backup mitgenommen. Moodle-Activity-Backups annotieren ihre Areas explizit (`annotate_files`) und Restores fügen sie explizit wieder hinzu (`add_related_files`), z. B. bei Datenbankbildern ([Backup](https://github.com/moodle/moodle/blob/3087780dc4668773709ee064839a0ea2773cdf30/mod/data/backup/moodle2/backup_data_stepslib.php#L129-L138), [Restore](https://github.com/moodle/moodle/blob/3087780dc4668773709ee064839a0ea2773cdf30/mod/data/backup/moodle2/restore_data_stepslib.php#L168-L180)). `local_ai_task_guide` besitzt derzeit keine Backup-/Restore-Integration. Avatar und Profil müssen deshalb gemeinsam mit der bereits offenen Entscheidung zu Profil-/Kurskopie implementiert werden; sie sind kein kostenloser Nebeneffekt der File API.

## Empfehlung für den ersten Release

Umsetzen: feste Presets plus ein optionaler `filemanager`-Upload in die Profil-Filearea, mit `web_image`, einer Datei, kontextbezogener Capability und Pluginfile-Zugriff. Private Dateien liefern die gewünschte Wiederverwendung ohne Datenmodell.

Nicht umsetzen: globale Avatar-Galerie, pro Nutzer verwaltete Kopien, Bildreferenzen über Kontexte hinweg oder automatische Bildvarianten. Das erst rechtfertigen, wenn Lehrkräfte zentral freigegebene Avatare organisationsweit kuratieren müssen.
