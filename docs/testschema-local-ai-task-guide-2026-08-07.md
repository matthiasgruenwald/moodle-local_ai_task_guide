# Testschema-Status: local_ai_task_guide

Stand: 2026-08-08 (Issue #181 abgeschlossen)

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
| Mustache Lint | ✅ grün | |
| Grunt (AMD build) | ✅ grün | |
| PHPUnit tests | ✅ grün | `--coverage-text` aktiv (Baseline noch unbekannt) |
| Secret Scan (gitleaks) | ✅ konfiguriert | `gitleaks/gitleaks-action@v2` |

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

## Coverage-Baseline

Noch nicht gemessen (erster Lauf nach Issue-#181-Fix). Wird im nächsten CI-Lauf im Log sichtbar. Enforcement erst nach Kenntnis der Baseline (Folge-Issue).

## Offene Punkte (Out of Scope für #181)

- Coverage-Schwellenwert-Enforcement (nach Baseline-Messung)
- PHPStan / statische Typanalyse
- JS-Unit-Tests für AMD-Module
