# Changes

## 0.2.1 (beta)

Version-Bump, damit die `db/`-Änderungen der letzten Runde bestehende
Installationen überhaupt erreichen. Ohne Bump führt Moodle kein Upgrade aus und
leert die Caches nicht — der Purpose-Usage-Hook aus #202 blieb dadurch inaktiv,
obwohl der Code korrekt war (#209).

- Serverseitig durchgesetztes Tageslimit (#199).
- Degraded Path des Aufgabenchat-Widgets auf einen Codepfad zusammengeführt
  (#200), Aufgabenbot-Fassade auf ihre Invariante zurückgeschnitten (#201).
- Fehlerschott als benannter Helfer, Schreibpfad der Kurseinstellung von der
  Fehlerunterdrückung ausgenommen, Purpose-Usage-Hook registriert (#202).
- Paket- und Sprachpaket-Hygiene für den Marketplace-Release (#203).
- CI-Matrix auf die Moodle-Nachfolgeversionen erweitert (#204) und auf PHP 8.4
  gehoben, passend zu den Produktivinstanzen (#206).
- `deploy.sh` leert die Caches nach dem Upgrade (#209).

## 0.2.0 (beta)

Maturity auf `MATURITY_BETA` angehoben (siehe `version.php`). Grundlage: der
Thermo-Nuclear-Audit (#157) ist vollständig abgearbeitet — Rendering-Bug der
Kontext-Vorschau, Anhang-Validierung (Größe + Mimetype) und die
Code-Judo-Slices sind umgesetzt, die Testsuite bleibt als Invarianzbeweis grün.

- Kontext-Vorschau rendert Befunde genau einmal statt N×N (#158).
- Anhang-Policy erzwingt Größenlimit und Mimetype-Erlaubnisliste vor der
  Persistenz (#159).
- Geteilte Infrastruktur für External-Funktionen: `cm_resolver` (#160) und
  `ai_result_guard` (#164).
- Bildverständnis-Check als eine Domänen-Operation (#167), Kontextlänge-Regeln
  im Gesprächsspeicher (#168).
- Vermerk „KI-Antwort ausgeblieben“ an verwaisten Schülernachrichten (#169).
- A11y: `aria-modal`-Vertrag des Aufgabenbot-Panels (Fokusfalle, Escape) und
  lesbarer Lade-Indikator-Text (#170).
- Aufräumen: tote Widget-Attribute (#161), Service-Capabilities am Gate (#162),
  eindeutige Prompt-Werkzeug-Modulnamen (#163), Tages-Nutzung-Endpunkt ohne
  Consumer entfernt (#165), Anhang-Komponente aus der Chat-Komponente gelöst
  (#166), veraltete Docblocks berichtigt (#171).

## 0.1.0 (alpha)

Erste Veröffentlichung. Das Plugin ist noch in aktiver Feature-Entwicklung —
Maturity bewusst `MATURITY_ALPHA` (siehe `version.php`), kein Sprung auf Beta
in dieser Runde.

- Aufgabenbot: aktivitätsbezogener KI-Chat mit eigenständigem Conversation-Store,
  Aufgabenprofil-Editor, Bild-/PDF-Uploads, Plenumsphase-Sperre und
  Lehrkraft-Übersicht (Schülerchats, Zusammenfassung, Kurs-Cockpit).
- Privacy-API-Provider für Conversation/Message-Daten.
