# Changes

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
