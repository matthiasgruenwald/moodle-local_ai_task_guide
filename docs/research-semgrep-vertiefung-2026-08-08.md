# Research: semgrep – Vertiefung

Stand: 2026-08-08. Vertieft die semgrep-Einschätzung aus
[research-static-analysis-phpcbf-semgrep-moodle-plugin-ci-2026-08-07.md](research-static-analysis-phpcbf-semgrep-moodle-plugin-ci-2026-08-07.md)
(dort nur grobe Einordnung: „kein Moodle-Regelset, optional, niedrige Priorität“, ohne
Primärquellen). phpcbf und moodle-plugin-ci sind bereits umgesetzt (siehe AGENTS.md,
`.github/workflows/ci.yml`, `testschema-local-ai-task-guide-2026-08-07.md`) – hier keine
erneute Recherche dazu, nur als Vergleichsbasis für semgrep referenziert. Betrifft
`local_ai_task_guide` (dieses Repo, PHP + AMD-JS) und `local_coursepilot` (Mirror unter
`/opt/moodle/local/coursepilot`, Dev-Repo separat, hier nicht geprüft).

## 1. Was semgrep genau prüft – Engine, nicht Marketing

**Analyseprinzip:** AST-basiertes Pattern-Matching pro Sprache, kein Regex-Grep.
„Semgrep would match `x = 1; y = x + 1` when searching for `2`“ – semantisches Matching auf
dem Syntaxbaum ([github.com/semgrep/semgrep](https://github.com/semgrep/semgrep), README).
30+ Sprachen in Semgrep Code, darunter PHP und JavaScript.

**Taint/Dataflow – die oft ungenau dargestellte Stelle, hier geklärt:**

| Fähigkeit | Community Edition (frei, CLI) | Pro Engine (bezahlt) |
|---|---|---|
| Taint-Analyse grundsätzlich | Ja, `mode: taint` existiert und läuft in der freien CLI | Ja |
| Geltungsbereich der Taint-Verfolgung | Nur **intraprozedural** – „Taint propagators only work intraprocedurally, that is, within a function or method“ ([docs.semgrep.dev/writing-rules/data-flow/taint-mode](https://docs.semgrep.dev/writing-rules/data-flow/taint-mode)) | **Interprozedural** über Funktionsgrenzen hinweg über mehrere Dateien im selben File standardmäßig aktiv; explizit „Interprocedural taint analysis is a Semgrep Pro feature“ (gleiche Quelle) |
| Cross-File (mehrere Dateien) | Nein | Ja, optional zuschaltbar, inkl. „cross-file taint analysis, constant propagation, and type inference“ ([docs.semgrep.dev/semgrep-code/semgrep-pro-engine-intro](https://docs.semgrep.dev/semgrep-code/semgrep-pro-engine-intro)) |
| Secrets-Scanning (validierte, spezialisierte Secret-Erkennung) | Nein – „Semgrep Secrets“ ist Teil der kommerziellen AppSec Platform, nicht der Community Edition ([github.com/semgrep/semgrep](https://github.com/semgrep/semgrep) README) | Ja |

Praktische Konsequenz für uns: Ein Aufruf, der eine ungefilterte Nutzereingabe entgegennimmt
und *in derselben Funktion* an eine gefährliche Senke weiterreicht (z. B. `eval()`,
Shell-Aufruf, DB-Query), erkennt die freie CLI. Fließt der Wert über mehrere Funktionen oder
Dateien (z. B. Controller → Service-Klasse → externer API-Call), sieht die freie Version das
nicht – das ist Pro-Funktionalität. Für unsere Codebasis mit mehrschichtigen Aufrufen
(externe_ai_provider.php → http-Client → Response-Handling) ist das eine reale Einschränkung,
kein Randfall.

Einfache Secret-Muster (fest kodierte Strings, die wie API-Keys aussehen) lassen sich in der
freien CLI trotzdem per eigener `pattern-regex`-Regel erkennen – nur die gepflegte,
validierende „Semgrep Secrets“-Engine (Live-Validierung gegen Anbieter-APIs, Entropie-Scoring)
ist bezahlpflichtig.

**PHP/JS-Regelsets in der Registry** (`github.com/semgrep/semgrep-rules`, geprüft per
`gh api`/`gh search code` gegen den `develop`-Branch, Stand 2026-08-08):

- `php/` enthält die Unterverzeichnisse `lang` (generische PHP-Sprachregeln, u. a.
  `security/audit/{eval-use,exec-use,file-inclusion,unserialize-use,tainted-exec,
  php-ssrf,deserialization,...}.yaml`), `doctrine`, `laravel`, `symfony`,
  `wordpress-plugins` (mit `security/audit/{wp-ssrf,wp-csrf,wp-sql-injection,
  wp-open-redirect,wp-file-download}-audit.yaml`).
- **Kein Moodle-Verzeichnis, keine Moodle-Regel.** `gh search code "moodle" --repo
  semgrep/semgrep-rules` liefert 0 Treffer. Damit ist die frühere Vermutung („vermutlich
  kein Moodle-Regelset“) bestätigt, nicht nur angenommen.
- Es gibt ein WordPress-Plugin-Regelset (CMS-Plugin-Architektur, strukturell näher an
  Moodle-Plugins als generisches PHP) – aber nicht übertragbar, da es auf WordPress-API-
  Funktionen (`wp_safe_redirect`, `check_ajax_referer`, `$wpdb`) matched, die es in Moodle
  nicht gibt.
- JavaScript: 400+ Community-Regeln laut Semgrep-Blog (2021,
  [semgrep.dev/blog/javascript-static-analysis-comparison-eslint-semgrep](https://semgrep.dev/blog/2021/javascript-static-analysis-comparison-eslint-semgrep/)),
  u. a. `p/eslint-plugin-security` (portierte ESLint-Security-Regeln). Generisch für
  Browser-/Node-JS, kein AMD/RequireJS- oder Moodle-Modul-Bewusstsein.

## 2. Konkreter Mehrwert gegenüber dem, was wir schon haben

MoodleCS-Sniffs direkt im Quellcode geprüft (`moodlehq/moodle-cs`, `moodle/Sniffs/`,
Stand 2026-08-08):

| Sicherheitsthema | MoodleCS-Sniff vorhanden? | Befund |
|---|---|---|
| `eval()` | Ja | `PHP/ForbiddenTokensSniff.php`: „The use of function eval() is forbidden“ |
| `unserialize()`, `extract()` | Ja | `PHP/ForbiddenFunctionsSniff.php` verbietet beide |
| `exec()`, `system()`, `shell_exec()`, `passthru()`, Backticks | **Nein** | Keine Erwähnung in `ForbiddenFunctionsSniff`/`ForbiddenTokensSniff` |
| SQL-Injection (Rohsql, DML-Bypass) | **Nein** | `gh search code "SqlInjection" --repo moodlehq/moodle-cs` → 0 Treffer; kein Sniff mit diesem Fokus |
| XSS / fehlendes Escaping in Output | **Nein** | `gh search code "XSS" --repo moodlehq/moodle-cs` → 0 Treffer |
| `sesskey()`/CSRF-Check | **Nein** | `gh search code "sesskey" --repo moodlehq/moodle-cs` → 0 Treffer |
| `require_capability()`/Capability-Checks | **Nein** | `gh search code "require_capability" --repo moodlehq/moodle-cs` → 0 Treffer |

MoodleCS ist also im Kern ein **Stil- und API-Konventions-Checker** (Namenskonventionen,
verbotene Debug-Funktionen, Doc-Kommentare, Whitespace), kein Security-Linter. Die wenigen
Sicherheitsverbote, die es gibt (`eval`, `unserialize`, `extract`), sind statische
Blocklisten ohne Dataflow – sie greifen nur bei direktem Funktionsaufruf, nicht bei
Umwegen. Semgrep würde dieselben Fälle über Taint-Mode robuster fangen (auch wenn die
Nutzereingabe über eine Zwischenvariable läuft) und deckt zusätzlich Muster ab, die
MoodleCS gar nicht kennt: SQL-Injection-Muster, SSRF (`php-ssrf.yaml` – relevant, weil unsere
Plugins ausgehende HTTP-Aufrufe an KI-Backends machen), unsichere Deserialisierung über
Umwege, fehlendes `curl`-SSL-Verify (`curl-ssl-verifypeer-off.yaml`).

Abgrenzung zu den anderen bereits eingeführten/geprüften Tools:

- **phpmd/phpcpd** (via moodle-plugin-ci): Codequalität/Komplexität bzw. Duplizierung –
  keine Security-Semantik, keine Überlappung mit semgrep-Security-Regeln.
- **PHPUnit**: Funktionale Korrektheit für bekannte, von uns geschriebene Testfälle – prüft
  nicht „gibt es irgendwo im Code ein unsicheres Muster“, sondern nur das, was explizit
  getestet wurde. Kein SAST-Ersatz.
- **Playwright**: E2E/UI-Verhalten aus Nutzersicht – sieht nicht in den Quellcode, erkennt
  keine SQL-Injection-Stelle, die im Testlauf nicht ausgelöst wird.

Fazit Mehrwert: Die Lücke ist real, aber schmaler als in der Ersteinschätzung vom
2026-08-07 suggeriert – kein „Secrets-Scanning“ (das ist Pro-only), aber echte
Zusatzabdeckung bei generischen PHP-Gefahrmustern (SSRF, SQLi-Muster, unsichere
Deserialisierung über Umwege, riskante Funktionsnutzung) und generischen
JS-Sicherheitsmustern (ESLint-Security-Regeln portiert), die MoodleCS nicht abdeckt.

## 3. Ist das eine gute Herangehensweise für uns, speziell?

**Für dafür spricht:**

- Beide Plugins rufen externe KI-Backends mit Prompt-/Nutzerdaten und API-Keys auf – die
  SSRF- und unsichere-HTTP-Regeln (`php-ssrf`, `curl-ssl-verifypeer-off`) matchen genau auf
  solchen Code direkt, ohne kuratiertes Regelset nötig (Standard-`p/php`/`p/security-audit`
  reicht als Startpunkt).
- `local_coursepilot` exponiert Webservice-Funktionen für einen externen MCP-Client
  (`create_page`, `create_assign`, `update_section`, `get_sections` laut
  Vorgänger-Research) – klassische Eingabevalidierungs-/Injection-Angriffsfläche, wo
  generische SAST-Muster (Injection, unsichere Deserialisierung) zusätzlich zur
  MoodleCS-Prüfung sinnvoll sind.

**Was klar gegen volle Investition spricht:**

- Kein Moodle-Regelset (belegt, s. o.) – jede Moodle-Spezifik (capability-Checks,
  sesskey, DML-Layer-Bypass, `format_string`/`s()`-Escaping-Konventionen) müsste selbst als
  Custom-Regel geschrieben und gepflegt werden. Das ist der Kernaufwand, nicht die
  Tool-Installation.
- Die **freie** CLI kann wegen der intraprozeduralen Beschränkung genau die Fälle
  *nicht* zuverlässig finden, die in einer mehrschichtigen Plugin-Architektur (Controller
  → Service → HTTP-Client) am wahrscheinlichsten sind. Ohne Pro-Lizenz ist der reale
  Fang-Radius kleiner als die Marketing-Darstellung vermuten lässt.
- Generische PHP-Security-Regelsets aus der Registry sind nicht Moodle-bewusst und
  produzieren erfahrungsgemäß False Positives auf Moodle-eigene sichere Wrapper (z. B.
  `$DB->execute()` mit parametrisierten Platzhaltern sieht wie eine potenzielle
  SQL-Konkatenation aus, wenn die Regel den Moodle-DML-Layer nicht kennt) – das müsste vor
  Produktivbetrieb in der CI durch Tuning/Exclude-Listen abgefangen werden, sonst reißt es
  das CI-Gate ohne Sicherheitsgewinn.
- Semgrep versteht **keine Moodle-API-Semantik**: keine Kenntnis von Capabilities, Kontext-
  Objekten, `sesskey()`-Konventionen, Privacy-API. Es kann nicht prüfen, ob eine Funktion
  die *richtige* Capability für den Kontext verlangt – nur ob irgendein generisches
  Gefahrmuster im Code steht.

**Abwägung:** Aufwand (Regelset kuratieren, False-Positives gegen Moodle-DML/Output-Layer
austunen, CI-Integration, laufende Pflege) ist nicht trivial, aber einmalig und mit
`continue-on-error: true` (wie schon bei phpmd/phpcpd in `ci.yml` gehandhabt) risikoarm
einführbar. Nutzen ist real, aber eng: SSRF/unsichere-HTTP-Muster auf den KI-Backend-Aufrufen
sind der stärkste konkrete Treffer, generische Injection-Muster auf den Webservice-Endpunkten
von `local_coursepilot` der zweitstärkste. Alles andere (Stil, Moodle-API-Korrektheit) ist
bereits durch MoodleCS/moodle-plugin-ci abgedeckt.

## 4. Überlappung mit bereits Laufendem/Eingeführtem

| Bereich | Bereits abgedeckt durch | Semgrep redundant? |
|---|---|---|
| Stil, Namenskonventionen, Doc-Kommentare | MoodleCS (phpcs/phpcbf) | Ja, vollständig redundant |
| `eval`, `unserialize`, `extract` | MoodleCS (`ForbiddenTokensSniff`, `ForbiddenFunctionsSniff`) | Ja, für den direkten Aufruf; nein für Fälle über Zwischenvariable/Umweg (Taint) |
| Code-Duplizierung, Komplexität | phpcpd/phpmd via moodle-plugin-ci | Nein, anderer Fokus |
| Mustache-/AMD-Build-Syntax, Savepoints, Plugin-Struktur | moodle-plugin-ci (`mustache`, `grunt`, `savepoints`, `validate`) | Nein, keine Überlappung |
| Funktionale Korrektheit | PHPUnit | Nein, keine Überlappung |
| UI/E2E-Verhalten | Playwright | Nein, keine Überlappung |
| SQL-Injection-Muster, SSRF, unsichere Deserialisierung über Umwege, generische JS-Security | **Nichts vorhanden** | Nein – echte Lücke |
| Secrets im Code (validierte Erkennung) | **Nichts vorhanden**, aber auch semgrep frei deckt das nicht ab (Pro-only-Feature) | Teils – nur einfache Custom-Regex-Regeln möglich, kein Ersatz für dedizierte Secret-Scanner |

## Einordnung gegenüber der Ersteinschätzung vom 2026-08-07

Die damalige Kurzbewertung („kein Moodle-Regelset, optional, niedrige Priorität“) wird durch
diese Recherche bestätigt und geschärft: Kein Moodle-Regelset ist jetzt aktiv gegen die
Registry verifiziert (nicht nur vermutet). Neu und wichtig: Die freie Version kann nicht das,
was oft suggeriert wird (interprozedurale/cross-file Taint-Analyse) – das schränkt den
praktischen Nutzen in einer mehrschichtigen Plugin-Architektur stärker ein, als die
Ersteinschätzung nahelegt. Die Einordnung „optional, niedrige Priorität“ bleibt angemessen;
konkreter Ansatzpunkt bei Bedarf: `p/php` + `p/security-audit` + `p/eslint-plugin-security`
mit `continue-on-error: true` in `ci.yml`, gezielt auf KI-Backend-Aufrufe und
Webservice-Endpunkte von `local_coursepilot` fokussiert, nicht als Vollabdeckungsversuch.

## Nachtrag: Automatisierung vs. manuelle Prüfung

Frage: Muss man die interprozedurale/Cross-File-Analyse der Pro-Version manuell anstoßen,
oder läuft das automatisiert? Laut
[docs.semgrep.dev/semgrep-code/semgrep-pro-engine-intro](https://docs.semgrep.dev/semgrep-code/semgrep-pro-engine-intro):

- Cross-File-Analyse läuft **automatisch** als Teil eines **Full Scan**, sobald in der
  Semgrep AppSec Platform aktiviert – kein manueller Trigger nötig, auch nicht per CI-Cronjob
  o. ä. „Full scans now include cross-file analysis. You can trigger a full scan through
  your CI provider.“
- Wichtige Einschränkung: **Nicht** auf PR-/Diff-Scans – „cross-file analysis does not
  currently run on diff-aware (pull request or merge request) scans.“ Für uns relevant, weil
  unser Workflow (`.github/workflows/ci.yml`) auf `push`/`pull_request` triggert – die tiefe
  Analyse bräuchte also einen separaten, vollständigen Scan (z. B. periodisch auf dem
  Standard-Branch), nicht denselben PR-Gate-Lauf wie phplint/codechecker/phpunit.
- Die gefundenen Ergebnisse selbst werden **nicht automatisch** blockierend durchgesetzt,
  sondern landen in einem zentralen Dashboard zur Triage: „It enables you to view and triage
  your findings from a centralized location.“ Ob ein Fund ein echtes Problem ist, entscheidet
  weiterhin ein Mensch – die *Suche* läuft automatisiert, die *Bewertung* der Treffer nicht.

Kurzfassung: Die Scan-Ausführung ist Automatismus, nicht Handarbeit. Die Trefferbewertung
(False Positive vs. echter Fund) bleibt wie bei jedem SAST-Tool manuelle Prüfung – das ist
kein semgrep-spezifisches Manko, sondern gilt genauso für MoodleCS/phpmd/phpcpd bei uns.

## Korrektur: Die unterstellte Mehrschicht-Kette existiert so nicht im Code

Abschnitt 3 oben unterstellt eine Kette „Controller → Service → HTTP-Client an
KI-Backend" als Hauptargument für semgrep Pro. Im tatsächlichen Code geprüft
(Stand 2026-08-08) trifft das nicht zu:

- **`local_ai_task_guide` macht selbst kein `curl`/HTTP.** Jeder KI-Aufruf geht über
  `local_ai_manager::perform_request()`, z. B. `classes/external/send_message.php:199`
  (`$aimanager = new \local_ai_manager\manager('chat'); ... $aimanager->perform_request(...)`).
  Das eigentliche HTTP-/SSRF-Risiko (Curl, TLS-Verify, URL-Aufbau) liegt vollständig in
  `local_ai_manager` – einem fremden Plugin, das hier nicht mitgepflegt wird. Die in
  Abschnitt 3 angenommene mehrschichtige Aufrufkette im eigenen Code ist damit hypothetisch,
  nicht real. Die `php-ssrf`/`curl-ssl-verifypeer-off`-Regeln aus der Registry hätten in
  unserem Code schlicht keinen Treffer, weil der Curl-Aufruf nicht hier steht.
- **`local_coursepilot`s 35 `external/*.php`-Funktionen validieren zentral**, nicht verteilt:
  alle nutzen Moodles `external_api`/`execute_parameters()` mit typisierten `PARAM_*`-
  Strukturen – das ist ein einziger Prüfpunkt, an dem jede Eingabe geprüft wird, bevor der
  Handler-Code läuft. Genau dafür braucht es keine funktionsübergreifende Taint-Verfolgung:
  die Validierung ist strukturell an einer Stelle zentralisiert, nicht über mehrere Funktionen
  verteilt.

**Wie die als Lücke benannten Fälle (Capability-Korrektheit, „richtige" Berechtigung, s.
Abschnitt 3: „kann nicht prüfen, ob eine Funktion die richtige Capability... verlangt")
tatsächlich abgedeckt sind** – nicht durch ein SAST-Tool, sondern durch gezielte Tests:

- `tests/external/send_message_test.php`: `expectException(\required_capability_exception::class)`,
  `moodle_exception` bei ungültigen Parametern, `require_login_exception` bei verstecktem
  Kontext (Zeilen 144, 186f., 293f. u. a.).
- `tests/external/services_declaration_test.php`: struktureller Vertragstest – die in
  `db/services.php` deklarierte Capability muss exakt der zur Laufzeit tatsächlich
  geprüften entsprechen. Das ist genau die Frage, die Abschnitt 3 als von semgrep
  unbeantwortbar benennt, und die hier bereits automatisiert und laufend geprüft wird.

**Revidierte Einordnung:** Der stärkste in Abschnitt 3 genannte Treffer für semgrep
(SSRF/unsichere-HTTP-Muster auf KI-Backend-Aufrufen) entfällt für `local_ai_task_guide`
mangels eigenem HTTP-Code komplett. Für `local_coursepilot` bleibt die generische
Injection-Musterprüfung auf Handler-Körper (nach der Parameter-Validierung) als einziger
noch nicht anders abgedeckter Punkt übrig – schwächer begründet als ursprünglich
dargestellt. Ein Audit von `local_ai_manager` selbst (fremdes Plugin, SSRF/TLS-Risiko liegt
dort) wäre ein eigenständiges, hier nicht behandeltes Thema, kein Grund für semgrep in
diesen beiden Repos.

Keine Entscheidung getroffen, keine Config angelegt – reine Vertiefungsrecherche.
