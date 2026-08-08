# Research: phpcbf, semgrep, moodle-plugin-ci

Stand: 2026-08-07. Auslöser: Admin-Gespräch zur Veröffentlichung, drei Tools genannt.
Betrifft beide Plugins: `local_ai_task_guide` (dieses Repo) und `local_coursepilot`
(Entwicklung in `matthiasgruenwald/moodle-coursepilot`, hier nur als Mirror unter
`/opt/moodle/local/coursepilot` vorhanden, kein lokales Dev-Repo geprüft).

## Ist-Stand

| Tool | Bei uns im Einsatz? | Befund |
|---|---|---|
| **phpcbf** | Nein | `vendor/bin/phpcbf` liegt bereits in `local/codechecker/vendor/` (gleiches Package `moodlehq/moodle-cs` wie der genutzte Checker). Nur der reine Check (`local/codechecker/run.php`, entspricht `phpcs`) läuft im Pre-Commit-Gate laut `AGENTS.md`; der Auto-Fixer `phpcbf` wird nicht aufgerufen. |
| **semgrep** | Nein | Kein Binary, keine Config, keine Erwähnung im Repo oder auf dem System gefunden. |
| **moodle-plugin-ci** (moodlehq) | Nein | Kein `.github/workflows`, kein `composer.json` mit dem Paket, keine lokale Installation. `docs/marketplace-release-requirements.md` listet dieselben Einzelchecks (PHP-Lint, PHPCS, JS/CSS, PHPDoc, Savepoints) als manuelle Checkliste – das ist inhaltlich das, was `moodle-plugin-ci` automatisiert, aber ohne das Tool selbst. |

Aktuelles Gate laut `AGENTS.md`: PHPUnit-Testsuite, `local/codechecker/run.php` (= phpcs mit MoodleCS-Standard), `php -l` je geänderter Datei. Kein Mustache-Lint, kein PHPMD/PHPCPD, kein Savepoint-Check, kein Behat, kein SAST.

## Allgemeine Einordnung

**phpcbf** – Auto-Fix-Zwilling von phpcs, gleicher Standard, gleiches Regelwerk wie der
bereits genutzte Checker. Kein neues Werkzeug, keine neue Abhängigkeit, kein Lernaufwand.
Sinnvoll, weil es reine Stil-Nacharbeit (Whitespace, Klammern, Zeilenlänge) automatisch
erledigt statt sie manuell nach jedem Checker-Lauf zu fixen. Kein Sicherheits- oder
Logik-Gewinn, nur Zeitersparnis.

**semgrep** – Generisches SAST-Tool, regelbasiert, sprachagnostisch (PHP *und* JS/Node).
Es gibt kein offizielles Moodle-Regelset; MoodleCS deckt Stil und einige Moodle-API-Fehler
ab (z. B. fehlende Parameter-Typisierung), aber keine Dataflow-Sicherheitsanalyse (Secrets,
SSRF, unsichere Deserialisierung, injizierte Strings über mehrere Funktionsgrenzen). Semgrep
ergänzt das, deckt sich aber teilweise mit Dingen, die Moodle-Reviewer/Marketplace-Checks
sowieso händisch prüfen (sesskey, capability-Checks, DML statt Rohsql). Sinnvoll als
zusätzliches Sicherheitsnetz, kein Ersatz für die Moodle-spezifischen Checks.

**moodle-plugin-ci** – Offizielles Moodle-Tooling (moodlehq), bündelt genau die Checks, die
die Marketplace-Checkliste manuell auflistet: phplint, MoodleCS/phpcs, phpmd, phpcpd,
Mustache-Lint, Grunt/AMD-Build-Check, Savepoints-Validierung, PHPUnit, optional Behat.
Läuft typischerweise in GitHub Actions gegen einen frischen Moodle-Checkout + DB. Das ist
der De-facto-Standard, den auch Moodle-Core-Plugins und die meisten Marketplace-Plugins
nutzen; die Marketplace-Validierung selbst prüft inhaltlich dasselbe. Aufwand: eigene CI-
Pipeline (DB-Service, Moodle-Checkout, Composer), höher als phpcbf/semgrep, aber einmalig.

## Speziell für unsere Plugins

**`local_ai_task_guide`**
- Hat bereits Mustache-Templates (`templates/`), AMD-Build (`amd/`), `db/upgrade.php` mit
  Savepoints, PHPUnit-Suite – exakt die Bereiche, die moodle-plugin-ci zusätzlich zum
  jetzigen Gate abdecken würde (Mustache-Lint, Grunt-Check, Savepoint-Validierung fehlen
  aktuell komplett).
- Verarbeitet personenbezogene Daten + Prompts an externe KI-Systeme (siehe
  `marketplace-release-requirements.md`, Privacy-Abschnitt) → semgrep-Regeln für
  Secrets/Log-Leaks von Prompt-/Nutzerdaten wären hier konkret nützlich, nicht nur
  theoretisch.
- Vor Marketplace-Release ohnehin verlangt: PHP-Lint, PHPCS, JS/CSS/PHPDoc-Check,
  Savepoints. moodle-plugin-ci liefert genau das automatisiert und reproduzierbar statt
  als manuelle Checkliste.

**`local_coursepilot`**
- Stellt Webservice-Funktionen für einen externen MCP-Server bereit (`create_page`,
  `create_assign`, `update_section`, `get_sections`) – das ist die klassische Angriffsfläche
  für Capability-/Parameter-Fehler, die MoodleCS nur teilweise, semgrep-SAST aber besser
  über Dataflow erfassen kann.
- Dev-Repo liegt separat (`matthiasgruenwald/moodle-coursepilot`), hier nicht eingesehen –
  Ist-Stand-Aussage zu Tests/CI dort kann ich von hier aus nicht verifizieren, nur die
  read-only-Mirror-Kopie unter `/opt/moodle/local/coursepilot`.

## Empfehlung

1. **phpcbf sofort nutzbar machen** – kein Zusatzaufwand, ergänzt bestehendes Codechecker-
   Gate um Auto-Fix. Kleinster Hebel.
2. **moodle-plugin-ci einführen** – deckt die in `marketplace-release-requirements.md`
   bereits geforderten, aber nur manuell gepflegten Checks ab (Mustache, Grunt, Savepoints,
   phpmd/phpcpd) und ist Moodle-Standard vor einer Marketplace-Einreichung. Größter Nutzen
   pro Aufwand für den Release-Zweck.
3. **semgrep optional/ergänzend** – sinnvoll wegen externer KI-Anbindung und Webservice-
   Fläche, aber kein Moodle-Regelset vorhanden, müsste selbst kuratiert werden (Startpunkt:
   generic PHP + JS Security-Ruleset von semgrep registry). Niedrigere Priorität als 1./2.

Keine Entscheidung getroffen, keine Config angelegt – reine Bestandsaufnahme und Bewertung.
