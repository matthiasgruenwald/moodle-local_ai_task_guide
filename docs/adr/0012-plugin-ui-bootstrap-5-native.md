# Plugin-UI: Bootstrap 5 nativ, keine Bootstrap-4-Kompatibilität

Status: accepted

Das Plugin läuft auf Moodle 5.0. Moodle 5.0 nutzt Bootstrap 5; Bootstrap-4-
Kompatibilität ist für dieses Projekt kein Ziel.

## Entscheidung

Alle Plugin-Oberflächen verwenden Moodle-/Bootstrap-5-native Strukturen und
Attribute. Das gilt nicht nur für das geöffnete Aufgabenbot-Chatfenster, sondern
auch für Aufgabenprofil-Seiten, Aufgabenchatbot-Dashboard, Unterrichts-
Zusammenfassung, Prompt-Werkzeuge und Kurs-Cockpit.

Für interaktive Bootstrap-Komponenten werden BS5-Attribute und APIs verwendet
(`data-bs-*`), nicht parallele BS4-Fallbacks (`data-toggle` usw.). Eigene CSS-
Regeln bleiben auf Plugin-spezifische Layout- und Identitätsfragen beschränkt;
Standardverhalten, Abstände, Buttons, Forms, Modals und responsive Layouts sollen
Moodle/Bootstrap übernehmen.

Der Aufgabenbot verwendet künftig eine echte Bootstrap-5-Modal-Hierarchie für
alle Ansichtsmodi. Die Modi werden über Klassen am Modal/Dialog bzw. am Body
abgebildet, nicht über eine separate Card-Architektur.

## Konsequenzen

- Weniger eigene UI-Architektur und weniger Theme-Drift.
- Kein doppelter BS4/BS5-Markup-Pfad.
- Bestehende Stellen mit gemischten `data-toggle`/`data-bs-toggle`-Attributen
  werden bei Berührung auf BS5 bereinigt.
- Die frühere Aufgabenbot-Card-Struktur wird nicht weiter ausgebaut.
