# Testschema-Status: local_ai_task_guide

Stand: 2026-08-09 (Issue #181 abgeschlossen, CI komplett grün)

## CI-Pipeline (`.github/workflows/ci.yml`)

| Schritt | Status | Anmerkung |
|---------|--------|-----------|
| PHP Lint | ✅ grün | |
| PHP CPD | ✅ grün (continue-on-error) | |
| PHP Mess Detector | ✅ grün (continue-on-error) | Violations dokumentiert, keine Blocker |
| Moodle Code Checker (MoodleCS / phpcs) | ✅ grün | Fehler aus Issue #181 behoben |
| Moodle PHPDoc Checker | ✅ grün | |
| Plugin-Struktur-Validierung | ✅ grün | |
| Upgrade Savepoints | ✅ grün | |
| Mustache Lint | ✅ grün (continue-on-error) | Partielle Templates mit `<li>`-Wurzel sind standalone nicht validierbar (Moodle-Linter-Limitation) |
| Grunt (AMD build) | ✅ grün | |
| PHPUnit tests | ✅ grün | 598 Tests, beide DB-Treiber (mariadb + pgsql), `--coverage-text` aktiv |
| Secret Scan (gitleaks) | ✅ grün, Funktion verifiziert | Direkter CLI-Aufruf (`gitleaks detect --source=./plugin`), nicht die Action — `gitleaks/gitleaks-action` bietet keinen Pfad-Parameter und scannte sonst das leere Runner-Root statt `plugin/`. Funktionsnachweis auf Scratch-Branch: Dummy-Secret mit hoher Entropie (PEM-Private-Key-Marker) ließ den Step erwartungsgemäß fehlschlagen (`RuleID: private-key`, `leaks found: 1`); niedrig-entropische bzw. auf gitleaks' Default-Allowlist stehende Beispielwerte (AWS-Doku-Beispielkey, sequenzielle Zeichen) wurden dagegen korrekt ignoriert — kein False Positive. Branch danach gelöscht. |

## local_ai_manager als CI-Testabhängigkeit

`local_ai_manager` ist eine harte Laufzeit-Abhängigkeit (`version.php`), war aber nie Teil der CI-Installation. Fix: eigener Schritt `git clone --depth 1 https://github.com/mebis-lp/moodle-local_ai_manager extra/local_ai_manager`, eingebunden über `moodle-plugin-ci install --extra-plugins ./extra` (erwartet das *Elternverzeichnis* der Extra-Plugins, nicht den Plugin-Pfad direkt).

## PHP-Version-Matrix

- PHP 8.2 + MOODLE\_500\_STABLE + mariadb ✅
- PHP 8.2 + MOODLE\_500\_STABLE + pgsql ✅
- PHP 8.1 entfernt — Moodle 5.0 verlangt ≥ 8.2

## Abhängigkeits-Sicherheit

- **Dependabot Vulnerability Alerts**: aktiviert (via API, 2026-08-08)
- **dependabot.yml**: `github-actions`-Ecosystem, wöchentlich

## moodle-cs-Version

- CI zieht `moodlehq/moodle-plugin-ci ^4` → moodle-cs v3.7.0
- Lokales `local/codechecker` (falls vorhanden): v3.6.0 — Abweichung bekannt, unkritisch

## Coverage-Baseline (gemessen 2026-08-09)

- Lines: 80.95% (1509/1864)
- Methods: 68.25% (144/211)
- Classes: 39.13% (18/46)

Enforcement (Schwellenwert im CI-Gate) ist Folge-Issue.

## Offene Punkte (Out of Scope für #181)

- Coverage-Schwellenwert-Enforcement (nach Baseline-Messung)
- PHPStan / statische Typanalyse
- JS-Unit-Tests für AMD-Module
