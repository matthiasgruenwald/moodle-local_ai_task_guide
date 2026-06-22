# Schüler-Auswahl im Aufgabenchatbot-Dashboard per Server-Reload statt AMD-JS

Das Aufgabenchatbot-Dashboard (vormals Lehreransicht) bekommt eine Liste-plus-Detail-Navigation für Schülerchats: eine sortierbare Schülerliste, daneben (breiter Viewport) bzw. darüber mit Zurück-Button (schmaler Viewport) der Chat des ausgewählten Schülers — angelehnt an moo-gpts Lehrkraft-Dashboard.

moo-gpt löst die Auswahl clientseitig per WebSocket/JS ohne Page-Reload. Hier wird bewusst stattdessen ein Moodle-typischer Server-Reload gewählt: Klick auf einen Schüler setzt einen URL-Parameter, die Seite lädt neu, und das responsive Umschalten zwischen Liste- und Detail-Ansicht läuft rein über CSS-Media-Queries. Grund: Die bestehende Tab-Navigation des Dashboards (Schülerchats/Zusammenfassung/Aufgabenprofil) wurde in Issue #6 bewusst ohne AMD-Modul gehalten, um die V1-Komplexität niedrig zu halten — diese Linie wird hier fortgeführt, da die Auswahl-Interaktion kein Live-Update-Bedürfnis hat (anders als moo-gpts WebSocket-getriebene Live-Badges).

## Considered Options

- AMD-JS-Modul mit clientseitiger Auswahl ohne Reload (wie moo-gpt) — verworfen, weil es die erste AMD-Komplexität ins Plugin einführen würde, ohne dass ein Live-Update-Bedarf das rechtfertigt.
