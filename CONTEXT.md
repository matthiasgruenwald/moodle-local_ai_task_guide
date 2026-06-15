# Aufgabenbot (local_ai_task_guide)

Moodle-Plugin, mit dem Lehrkräfte pro Aktivität ein KI-gestütztes Aufgabenprofil
konfigurieren und Lernenden einen Chat-Assistenten ("Aufgabenbot") bereitstellen.

## Language

**Kontextdiagnose**:
Automatische Ampel-Bewertung (Grün/Gelb/Rot) der Aktivitäts- und
Aufgabenprompt-Qualität für ein Aufgabenprofil. Bereits implementiert (#9,
`classes/local/context_diagnosis.php`).
_Avoid_: Bildverständnis-Check, Kontext-Check

**Kontext-Vorschau**:
Read-only Anzeige des aus der Aktivität extrahierten Kontexts (Titel,
Beschreibung, Materialien) neben der Kontextdiagnose. Bereits implementiert
(#9, `classes/output/context_preview.php`).
_Avoid_: Bildverständnis-Check

**Bildverständnis-Check**:
Optionales, noch nicht implementiertes KI-Diagnosewerkzeug (#11, Backlog/V1.x),
das beschreibt, wie die KI Aufgabenbilder im Verhältnis zur Aufgabe
interpretiert, und dabei Promptergänzungen vorschlägt. Vorschläge werden erst
nach Checkbox-Auswahl und Lehrkraft-Bestätigung übernommen; Text- und
Bildänderungen werden getrennt per Hash erkannt.
_Avoid_: Kontextdiagnose, Kontext-Vorschau

**Aufgabenprofil**:
Datensatz/State-Machine (draft/active) für die KI-Konfiguration einer
Aktivität — technischer Domänenbegriff im Code (`aufgabenprofil`-Klasse,
Tabelle, Capability `manageprofile`).
_Avoid_: Aufgabenchatbot (in UI-Texten/Menüs)

**Aufgabenchatbot**:
UI-Branding-Präfix für alle lehrkraft-seitigen Einstiegspunkte zu einem
Aufgabenprofil (z. B. "Aufgabenchatbot: Einstellungen", "Aufgabenchatbot:
Lehreransicht", "Aufgabenchatbot: Cockpit"). Bezeichnet dieselbe zugrunde
liegende Aufgabenprofil-Entität — nur die Außensicht für Lehrkräfte.
_Avoid_: Aufgabenprofil (in UI-Texten)
