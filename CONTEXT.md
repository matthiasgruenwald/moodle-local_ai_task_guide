# local_ai_task_guide – Domain-Glossar

Kanonische Fachbegriffe für das Moodle-Plugin „KI-Aufgabenbegleiter" (`local_ai_task_guide`). Quelle der Wahrheit für Produkt-/Architekturentscheidungen ist das PRD (`/opt/ref/moo-gpt/docs/plans/prd-local-ai-task-guide-aufgabenbot.md`); dieses Glossar übernimmt dessen Begriffe für den täglichen Sprachgebrauch im Plugin-Repo. moo-gpt (`/opt/ref/moo-gpt`, lebende Referenz, read-only) prägt verwandte Begriffe für den geteilten didaktischen Kern — wo das neue Plugin bewusst andere Begriffe oder einen anderen Schnitt wählt, steht das unter `_Avoid_`.

---

## Kern

**Aufgabenbot**:
Der aktivitätsbezogene Chat-Bot, den das Plugin auf einer Moodle-Aktivitätsseite zeigt, sobald für diese Aktivität ein aktives Aufgabenprofil existiert. Fachlich getrennt vom allgemeinen Kursbot (`block_ai_chat`), eigene Identität, eigener Verlauf.
_Avoid_: Kursbot, MOOBOT, Chat-Widget (das ist der allgemeine `block_ai_chat`-Bot, nicht dieser)

**Aufgabenchat**:
Der eine fortlaufende Chat eines Schülers mit dem Aufgabenbot einer Aktivität. Er bleibt bis auf Weiteres erhalten; Schüler können ihn in V1 weder löschen noch zurücksetzen. Eine Lehrkraft-Lösch- oder Ausblendefunktion gehört nicht zum UI-Umbau; einzelne Nachrichten bleiben kopierbar.

**Aufgabenprofil**:
Die Konfiguration des Aufgabenbots für eine konkrete Moodle-Aktivität (Course Module / `cmid`): Status (`draft`/`active`), Aufgabenprompt, Anzeigetitel, Icon/Avatar, Opener, Upload-Modus. Ersetzt im neuen Plugin das Konzept der „Widget-Konfiguration" aus moo-gpt — kein dreistufiges Vererbungsmodell (System → Lehrer → Aktivität), sondern ein eigenständiges Profil pro Aktivität.
_Avoid_: Widget-Konfiguration, Aktivitätskonfiguration (moo-gpt-Begriffe mit Vererbungs-Semantik, die hier nicht gilt)

**Avatar-Bibliothek**:
Die systemweite Auswahl verfügbarer Avatare für Aufgabenprofile: zwei unveränderliche, mit dem Plugin ausgelieferte Fallback-Avatare sowie acht vom Administrator gepflegte Avatar-Slots. Ein Aufgabenprofil verweist auf genau einen Avatar-Slot; wird ein administrierter Avatar entfernt, verwendet das Profil einen ausgelieferten Fallback. Persönliche Avatar-Bibliotheken gehören nicht zu diesem Release.
_Avoid_: Persönliche Avatar-Bibliothek, Kurs-Avatar-Bibliothek

**KI-Aufgabenhilfe**:
UI-Branding für die lehrkraft-seitigen Einstiegspunkte zu einem Aufgabenprofil (z. B. „KI-Aufgabenhilfe: Einstellungen", „KI-Aufgabenhilfe: Übersicht"). Bezeichnet dieselbe zugrunde liegende Aufgabenprofil-Entität — nur die Außensicht für Lehrkräfte.
_Avoid_: Aufgabenchatbot, Aufgabenprofil (in UI-Texten/Menüs)

**Aufgabenprompt**:
Aktivitätsspezifischer Prompt, der das didaktische Verhalten des Aufgabenbots für genau diese Aufgabe steuert. Pflichtfeld für die Aktivierung eines Aufgabenprofils. Enthält Leitplanken zu Fach/Thema, Rolle des Bots, Lernziel, Antwortstil, Didaktik und Verboten.
_Avoid_: Erfahrungsprompt, hints (alte, inzwischen in moo-gpt selbst zusammengeführte Vorgänger-Begriffe)

**Opener**:
Die optionale Begrüßungsnachricht eines Aufgabenprofils. Sie erscheint als erste KI-Nachricht nur bei einem neuen, leeren Aufgabenchat; ein vorhandener Verlauf wird ohne erneuten Opener geöffnet.

**Aktivitätskontext**:
Die serverseitig (Moodle DB-/File-API, kein DOM-Scraping) extrahierten Informationen einer Aktivität, die der Aufgabenbot als Grundlage nutzt: Titel, Instruktion/Beschreibung und eingebettete Moodle-Bilder. V1 kein Fallback auf DOM-Extraktion — was serverseitig nicht extrahierbar ist, gilt als (teilweise) nicht unterstützt.
_Avoid_: Aufgabenkontext-Übertragung, taskContext (moo-gpt-Begriffe für die DOM-/postMessage-basierte Variante)

## Lehrkraft-Werkzeuge

**Kurs-Cockpit**:
Kursweite Übersicht für Lehrkräfte über alle vom Plugin unterstützten Aktivitätsseiten: wo ein Aufgabenbot existiert, fehlt oder Aufmerksamkeit braucht. Zeigt nur unterstützte Aktivitätstypen — Text-/Medienfelder (`label`) und Blöcke sind keine V1-Cockpit-Oberflächen.

**Aufgabenchatbot-Dashboard**:
Die lehrkraft-seitige Seite eines einzelnen Aufgabenprofils, eine Ebene unter dem Kurs-Cockpit (pro Aktivität statt pro Kurs): Tabs für Schülerchats (Schülerliste mit Sortier- und Auswahlnavigation, daneben/darüber der Chat des ausgewählten Schülers), Unterrichts-Zusammenfassung und Aufgabenprofil.
_Avoid_: Lehreransicht (alter Name vor diesem Rename)

**Kursweite Chatübersicht**:
Eine schreibgeschützte Schüleransicht im allgemeinen Kursbot auf die eigenen Aufgabenbot-Chats aus anderen Aufgabenaktivitäten des aktuell geöffneten Kurses. Sie ist über dessen Seite „Verlauf“ erreichbar: getrennt vom Kursbot-Verlauf als Aktivitätskarten; eine Karte öffnet zunächst das schreibgeschützte Transkript und bietet „Zur Aufgabe“ für neue Nachrichten. Karte, Transkript und Button erscheinen nur, solange der Schüler die ursprüngliche Aktivität aktuell sehen darf. Die Übersicht liest live über einen vom Aufgabenbot autorisierten Lesevertrag aus dessen Speicher und führt weder Kopien noch eine Synchronisation. Lehrkräfte verwenden dafür weiterhin Aufgabenchatbot-Dashboard und Kurs-Cockpit. Die Aufgabenbot-Chats bleiben beim jeweiligen Aufgabenprofil und Aktivitätskontext; die Übersicht ist keine gemeinsame Unterhaltung und verschiebt weder Eigentümerschaft noch Sicherheitsregeln.
_Avoid_: Gemeinsamer Verlauf, kursübergreifender Chat (beides würde einen gemeinsamen schreibbaren Verlauf nahelegen)

**Kontextdiagnose**:
Teacher-only Bewertung der Aktivitätskontext-Qualität in den Stufen Grün/Gelb/Rot. „Keine Bilder gefunden" ist neutral (macht eine reine Textaufgabe nicht gelb); fehlender Prompt, fehlende Instruktion, unlesbare Bilder und nicht verfügbare Aktivitäten werden separat diagnostiziert.

**Kontext-Vorschau**:
Read-only, teacher-only Ansicht dessen, was die KI tatsächlich sieht: Aktivitätstitel, extrahierte Instruktion, Bild-Thumbnails, plus etwaige Extraktionsfehler. Dient dem Abgleich zwischen Moodle-Aufgabe und KI-Kontext — nicht editierbar, damit beide nicht auseinanderdriften.

**Bildverständnis-Check**:
Optionale, gespeicherte KI-Diagnose, die beschreibt, wie die KI die Aufgabenbilder im Verhältnis zur Aufgabe interpretiert, inkl. vorschlagbarer Promptergänzungen (nur per Checkbox-Auswahl und Lehrkraft-Bestätigung übernehmbar). Gespeichert mit Ersteller, Zeitstempel, Text-Hash, Bild-Hashes und Gesamtkontext-Hash; erkennt Text- und Bildänderungen getrennt und erlaubt das Markieren alter Checks als „weiterhin gültig".

**„Prüfen & verbessern"**:
Das einzige Prompt-Werkzeug der V1: verbessert einen bereits von der Lehrkraft geschriebenen Aufgabenprompt und stellt Original und Vorschlag zum bewussten Vergleich gegenüber. Setzt einen nicht-leeren Aufgabenprompt voraus.
_Avoid_: Prompt-Assistent, Interaktiv erstellen, Rückfragen-Modus (moo-gpts umfassenderer Workflow inkl. Direkterstellung und Rückfragen-Dialog — beides V1 explizit out of scope)

**Unterrichts-Zusammenfassung**:
Gespeicherte, manuell aktualisierte KI-Zusammenfassung der Schülerchats einer Aktivität für Lehrkräfte (mit/ohne Bearbeitungsrechte), inkl. Zeitstempel und Ersteller. Anders als moo-gpts Pendant kein automatischer Refresh — Lehrkraft löst AI-Kosten bewusst aus.
_Avoid_: Live-Unterrichts-Überblick (moo-gpt-Begriff mit Live-/Auto-Refresh-Semantik, die hier nicht gilt)

**Zusammenfassungs-Schwerpunkt**:
Optionaler Freitext-Hinweis, der die Gewichtung der Unterrichts-Zusammenfassung steuert (z. B. mehr Gewicht auf Schüleräußerungen, ohne KI-Antworten ganz auszublenden). Ergänzt die feste Zusammenfassungs-Instruktion, ersetzt sie nicht. Liegt als Default im Aufgabenprofil (analog zum Aufgabenprompt) und ist pro Generierung überschreibbar; der Override ist rein einmalig — er ändert den gespeicherten Default nicht — und an die `generatesummary`-Capability gekoppelt, nicht an Profil-Bearbeitungsrechte, sodass auch Lehrkräfte ohne Editierrechte (PRD Story 38) ihn für ihren Lauf setzen können. Ein leeres Override-Feld bedeutet explizit "kein Schwerpunkt für diesen Lauf", nicht "Default verwenden". Der tatsächlich verwendete Schwerpunkt (Default oder Override) wird zusammen mit der generierten Zusammenfassung gespeichert und angezeigt. Das „Prüfen & verbessern"-Werkzeug gilt dafür nicht (V1 out of scope).
_Avoid_: Fokus-Prompt, Summary Prompt (unspezifische Vorgänger-Bezeichnungen aus der Feature-Diskussion)

## Zustände & Steuerung

**Profilstatus**:
`draft` oder `active`. Draft darf unvollständig sein; Aktivierung erfordert einen nicht-leeren Aufgabenprompt (mit sichtbarer Warnung bei sonst unvollständigem Kontext möglich). Rückstufung auf `draft` versteckt/stoppt den Aufgabenbot für Schüler und blendet dessen Chats aus der Kursweiten Chatübersicht aus; sie löscht aber keine Chats, Zusammenfassungen oder Profildaten.

**Plenumsphase**:
Vom Lehrer auslösbarer Zustand, der den Aufgabenbot für Schüler einer Aktivität vollständig sperrt — inklusive Lesen alter Aufgabenbot-Chats und deren Anzeige in der Kursweiten Chatübersicht. Optionale automatische Entsperrung nach konfigurierbarer Minutenzahl, jederzeit auch manuell vorzeitig entsperrbar. Steuerbar sowohl direkt am Aufgabenbot als auch in der Lehreransicht. Verhalten 1:1 aus moo-gpt übernommen — keine Verschärfung, sondern Bestandsverhalten.
_Avoid_: Plenumsmodus (frühere PRD-Schreibweise, durch „Plenumsphase" ersetzt, um Begriff und Verhalten mit moo-gpt deckungsgleich zu halten)

**Upload-Modus**:
Pro Aufgabenprofil konfigurierbare Stufe, was Schüler dem Aufgabenbot anhängen dürfen: `off` (nichts), `images` (Bilder), `files` (Bilder + einseitige PDFs, clientseitig zu Bild gerendert). Maximal ein Anhang pro Schülernachricht in V1. Die bestehende Upload-Oberfläche mit Vorschau, Einfügen und Drag-and-drop bleibt beim UI-Umbau erhalten.

**Math-Modus** _(entfernt, Issue #90)_:
Ehemaliger Schalter pro Aufgabenprofil, ob der Aufgabenbot Formeln in LaTeX darstellt. Entfernt — LaTeX-Formatierung läuft jetzt über den `local_ai_manager`-System-Prompt und den Moodle-MathJax-Filter.

## Architektur

**Anhangablage**:
Das Modul, das neue Aufgabenchat-Anhänge als Dateien in der Moodle File API ablegt und umgekehrt zu einer Nachricht wieder eine `data:`-URI liefert — denn `local_ai_manager` erwartet dieses Format, an der KI-Schnittstelle ändert sich nichts. Ein eintreffender Anhang kommt als `data:`-URI herein und wird als Datei in der eigenen Komponente in einem eigenen Dateibereich im Modul-Kontext der Aktivität abgelegt, sodass die Deinstallation des Plugins die Dateien mitnimmt; der Datenbestand entfernt sie beim Löschen von Aktivität, Kurs und Person. Zugriff auf die Auslieferung hat nur, wer den Aufgabenchat ohnehin sehen darf — die Person selbst sowie Lehrkräfte mit dem Recht, Schülerchats zu sehen. Bestandsdaten in der TEXT-Spalte der Nachrichtentabelle bleiben über einen zweiten Lesepfad erreichbar, bis #115 beide Pfade auflöst. Die Anhangregel (ein Anhang pro Nachricht, erlaubte Typen je Upload-Modus) und die Spalte für den Originaltyp liegen nicht hier, sondern bleiben an ihrer bisherigen Stelle.
_Avoid_: Anhang-Speicher, Datei-Upload (unspezifische Bezeichnungen)

**Datenbestand**:
Das einzige Modul im Plugin, das weiß, welche Daten zu einer Aktivität, einem Kurs oder einer Person gehören, und sie entfernt oder als SQL-Stücke für Privacy-Abfragen bereitstellt. Es hat genau vier Schreib-Eingänge — Aktivität, Kurs, Person, Person × Aktivität — und wird an die entsprechenden Moodle-Löschaktionen angeschlossen (Event-Observer für Kursmodul- und Nutzer-Löschung, Hook für die Kurs-Löschung; der Privacy-Provider nutzt alle vier). Zuordnung: Aktivität → Aufgabenprofil, Aufgabenchats samt Nachrichten, Unterrichts-Zusammenfassung, Bildverständnis-Check. Kurs → alle Aktivitäten des Kurses plus die Kurseinstellung. Person → deren Aufgabenchats samt Nachrichten in allen Aktivitäten; Bildverständnis-Checks dieser Person werden anonymisiert statt gelöscht, weil sie zur Aufgabe gehören und nicht zur Person. Person × Aktivität → wie Person, aber auf genau eine Aktivität beschränkt (Privacy-Scope: eine für Aktivität A genehmigte Löschung soll nicht Aktivität B treffen). Jeder Schreib-Eingang ist idempotent (mehrfach aufrufbar, ohne zu scheitern) und löscht in einer Transaktion. Das Modul löst keine eigenen Ereignisse aus und schreibt keine Protokolleinträge. Drei Lese-Ausgänge für den Privacy-Provider (Issue #179, #180): `get_imagechecks_for_user_in_activity()` liefert Bildverständnis-Check-Datensätze für den Export; `get_context_sql_for_user()` liefert SQL-Stücke für die Kontextfindung; `get_user_sql_in_context()` liefert SQL-Stücke für die Nutzerfindung — so kennt der Provider keine Plugin-Tabellennamen außerhalb der Metadaten-Deklaration.
_Avoid_: Plugin-Tabellennamen direkt im Privacy-Provider (der Datenbestand zentralisiert Tabellenwissen; der Provider delegiert)

**Aufgabenchat-Antwort** (Domänenoperation):
Die Domain-Operation für die zentrale Aufgabe des Plugins: eine Schülernachricht beantworten. Nimmt den bereits aktivierten Profil-Gate-Entscheid entgegen und prüft selbst keine Capabilities. Enthält: Lock-Prüfung, Eingabe-Guards (leer/zu lang), Anhang-Validierung vor jedem Persist, Gesprächs-Verlauf, Schülernachricht speichern, Aktivitätskontext extrahieren, Wahl zwischen Text- und bildfähigem Weg, KI-Aufruf, Fehler-Guard, Bot-Nachricht speichern. Gibt beide gespeicherten Nachrichten in Domänenform zurück — die Umwandlung in die Webservice-Rückgabestruktur bleibt beim Adapter. Der eigentliche Gewinn: Text-, Bildweg und Persistenz der Bot-Nachricht sind erstmals über den KI-Mock testbar.
_Avoid_: Capabilities in der Operation prüfen (bleibt beim Adapter)

**zusammenfassung_erzeugen** (Domänenoperation):
Die Domain-Operation zum Erzeugen der Unterrichts-Zusammenfassung. Nimmt die bereits aufgelöste Aktivität (`$cmid`, `$activityname`) und den bereits geprüften Kontext entgegen und prüft selbst keine Capabilities — Rechteprüfung bleibt beim Adapter. Enthält die vollständige Logik: Schülerchats sammeln, Schwerpunkt auflösen, Prompt bauen, KI aufrufen, Fehler abfangen, Zusammenfassung speichern. Webservice (`generate_summary`) und Dashboard sind zwei Adapter auf diese Schnittstelle. Schwerpunkt-Auflösung: Override schlägt Profil-Standard, leerer Override heißt „kein Schwerpunkt für diesen Lauf", fehlender Override (null) fällt auf den Profil-Standard zurück. Diese Auflösung liegt in der Operation, nicht beim Adapter.
_Avoid_: Webservice direkt vom Dashboard aus aufrufen (setzt PAGE-Status zurück)

**Aufgabenchat-Lesevertrag**:
Das einzige Modul im Plugin, das autorisierte Lesezugriffe auf den Aufgabenchat einer Person bündelt. Beantwortet genau eine Frage: „Gib mir die Nachrichten dieser Person in dieser Aktivität, in kanonischer Anzeigeform, sofern die anfragende Person sie sehen darf." Wer fragt (`$requesterid`) und wessen Chat gefragt wird (`$ownerid`) sind zwei getrennte Parameter — Schüler fragen nach dem eigenen Chat, Lehrkräfte nach fremden Chats. Die Berechtigungsentscheidung (`local/ai_task_guide:viewstudentchats`) liegt im Vertrag, nicht beim Aufrufer. Ein nicht vorhandener Aufgabenchat liefert eine leere Liste, keinen Fehler. Der Vermerk „KI-Antwort ausgeblieben" (Issue #169) wird beim Lesen abgeleitet und ist nicht Teil der kanonischen Nachrichtenform — der Sendepfad trägt ihn nicht. Erster Adapter: der Startzustand-Webservice (Issue #174). Zweiter Adapter: die Schülerchat-Übersicht für Lehrkräfte (Issue #178).
_Avoid_: direktes SQL auf Nachrichten-Tabellen an mehreren Stellen (Berechtigungsentscheidung duplizieren)

**CM-Auflöser** (`cm_resolver`):
Der einzige Ort im Plugin, der eine `cmid` in `cm_info` + `context_module` auflöst. Zwei Eingänge, weil Webservices und Seiten-Controller grundlegend verschiedene Zugangsschienen haben: `resolve()` ruft `external_api::validate_context()` (Webservice-Protokoll, erzwingt Login, lehnt verborgene Aktivitäten mit HTTP-Fehler ab), `resolve_for_page()` ruft `require_login()` (Seiten-Controller-Protokoll, leitet unangemeldete Nutzende weiter und prüft Kurs/Modul-Verfügbarkeit). Beide Pfade prüfen anschließend eine optionale Capability und liefern dasselbe Paar `[cm_info, context_module]`. Das Trennprinzip: jede External Function nutzt ausschließlich `resolve()`, jeder Seiten-Controller ausschließlich `resolve_for_page()` — kein gegenseitiges Borrowing, keine dritte Zugangsschiene. Extrahiert aus fünf External Functions (Issue #160) und vier Seiten-Controllern (Issue #177).
_Avoid_: direktes `validate_context()` in External Functions (Bypass des Resolvers), direktes `context_module::instance()` ohne Zentralisierung, `resolve()` in Seiten-Controllern (falsches Zugangsprotokoll)

**Seitenentscheid**:
Die eine Sichtbarkeitsentscheidung pro Seitenaufbau: ein Modul (`local_ai_task_guide\local\seitenentscheid`), das für ein Paar aus Kursmodul und Person genau einmal beantwortet, welche Oberflächen der KI-Aufgabenhilfe erscheinen — Aufgabenbot, Zahnrad-Einstieg, Plenumsphase-Shortcut — und das dafür geladene Aufgabenprofil bereithält. Footer-Hook und beide Navigations-Callbacks lesen dasselbe Ergebnis. Zwischengespeichert ausschließlich request-statisch nach Kursmodul und Person; kein MUC, keine kursübergreifende Zwischenspeicherung.
_Avoid_: Visibility-Check, Anzeigen-Entscheidung (unspezifische Bezeichnungen)

**Fehlerschott**:
Grenze in jedem öffentlichen Hook- und Navigations-Callback des Plugins, die jeden Fehler abfängt, ihn über `debugging()` meldet und die Moodle-Seite normal weiterlaufen lässt. Entweder die Aufgabenbot-Oberfläche erscheint vollständig, oder sie fehlt und die Seite rendert trotzdem. Die External Functions (Web-Service-API) haben bewusst kein Fehlerschott — dort soll ein Fehler als API-Antwort sichtbar sein, nicht still verschluckt werden.
_Avoid_: Error-Suppression, try-catch ohne debugging() (stilles Verschlucken)
