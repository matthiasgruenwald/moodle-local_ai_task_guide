# Handoff: V1.1-Backlog #28–#32 (AFK-Fortsetzung)

Stand: 2026-06-15. Issues #21–#27 sind erledigt (PRs #33–#39 offen, Suite grün,
Code-Review ohne CRITICAL/HIGH). Merge-Hinweis: #22s Gear-Icon muss nach #23s
`kurseinstellung::is_enabled_for_course`-Gate liegen (separat beim Mergen prüfen,
kein Blocker für #28ff).

## Pro-Issue-Workflow (TDD + karpathy-guidelines)

1. `git checkout main && git pull && git checkout -b feat/issue-N-<slug>`
2. Erst prüfen, ob die Acceptance Criteria ggf. schon erfüllt sind (Beispiel #27):
   Test schreiben, laufen lassen — falls sofort GREEN ohne Codeänderung, nur den
   Regressionstest committen und PR mit Begründung "bereits erfüllt durch #X" öffnen.
3. Sonst: ein Test pro Verhalten (RED → GREEN, vertical slice), minimaler Diff,
   keine Refactorings/Abstraktionen nebenbei.
4. `cd /opt/moodle-docker && ./mdc exec -T webserver php admin/tool/phpunit/cli/init.php`
   (nur falls "initialised for different version"), dann volle Suite:
   `./mdc exec -T webserver vendor/bin/phpunit --testsuite local_ai_task_guide_testsuite`
5. code-reviewer-Agent (general-purpose, read-only) auf den Diff ggü. `main`.
6. Commit (Conventional Commits, deutsche Botschaft), Push, `gh pr create ... Closes #N`.
7. Kurze deutsche Statusmeldung an den User.

## #28 — Validierung Aktivierung/Aufgabenprompt (bug)

- `classes/form/aufgabenprofil_form.php` / `classes/aufgabenprofil.php`: Speichern
  eines **aktiven** Profils mit leerem Prompt muss einen Validierungsfehler liefern
  (nicht stillschweigend speichern). `validate_status()` prüft das bereits beim
  Persistent-Save — zu klären, ob `extra_validation()` das beim Formular-Submit
  überhaupt erreicht (Pflichtfeld wird ggf. vorher von mform-Validierung übersprungen,
  da `prompt` selbst kein "required"-Feld ist).
- `draft` + leerer Prompt bleibt weiterhin erlaubt (kein Pflichtfeld für draft).
- `manage_profile.php`: "Aktivieren"-`single_button` ausgrauen (`disabled`), wenn
  `$profile->get('prompt')` leer ist — bestehender `error_activatewithoutprompt`-Pfad
  bleibt als Fallback.
- Tests: Speichern aktiv+leer → Fehler; draft+leer → ok; Aktivieren-Button disabled
  je nach Promptinhalt.

## #29 — Bot-Titel über statt hinter dem Platzhalter-Icon (bug)

- `templates/aufgabenbot.mustache` (`.aufgabenbot-launcher`): Titel/Hinweiszeile
  **oberhalb** des Icon-Kreises rendern, nicht dahinter/verdeckt. Keine
  Umschalt-Option "Titel statt Icon" (bewusst anders als `block_ai_chat`).
- Styles in `styles.css` anpassen (Layout, nicht die Akzentfarbe/Identität aus #21
  antasten).
- Tests: `tests/output/aufgabenbot_widget_test.php` — Titel-Markup vorhanden und
  vor dem Icon-Element im Output.

## #30 — Bild ohne Text senden (enhancement)

- `amd/src/aufgabenbot.js`: Submit/Senden-Button aktiv, wenn Text ODER Anhang
  vorhanden (nicht Text als Pflicht). Weder/noch bleibt blockiert.
- `classes/external/send_message.php`: Validierung "Text ODER Anhang" statt
  "Text erforderlich".
- Tests (`tests/external/send_message_test.php`): (a) Text+Anhang, (b) nur Anhang,
  (c) nur Text, (d) weder/noch (muss weiterhin scheitern).
- AMD-Build danach neu erzeugen (`amd/build/aufgabenbot.min.js` + `.map`), siehe
  #21/#22-Vorgehen für den Grunt-Build.

## #31 — Chatverlauf nach Seiten-Reload wiederherstellen (bug)

- Beim Init des Widgets (`amd/src/aufgabenbot.js` + `classes/output/aufgabenbot_widget.php`
  bzw. eine neue External-Function zum Laden) den gespeicherten Conversation-Verlauf
  für Nutzer+Aktivität laden und rendern, bevor neue Nachrichten möglich sind.
- Reihenfolge/Zuordnung (Schüler/Bot, inkl. Anhänge) muss korrekt sein — siehe
  `message`/`conversation`-Persistents aus #3.
- Tests: Verlauf wird aus dem Conversation-Store geladen und in korrekter
  Reihenfolge gerendert.
- AMD-Build danach neu erzeugen.

## #32 — Plenumsphase-Anzeige: nur Uhrzeit statt Datum+Uhrzeit (enhancement)

- `classes/output/plenumsphase_control.php`: `userdate($lockeduntil, ...)` mit
  einem reinen Zeit-Format statt des Default-Formats (z. B. eigenes
  `get_string('strftimetime', 'langconfig')` oder fester `"%H:%M"`-Format-String).
- lang-Strings `plenumsphase_status_locked_until` (de+en) ggf. anpassen, falls der
  Text selbst Datum/Wochentag referenziert.
- Tests: bestehende Plenumsphase-Anzeige-Tests (`tests/output/plenumsphase_control_test.php`
  u. a.) aktualisieren — Assertion auf Uhrzeit-Format statt Datum+Uhrzeit.

## Reihenfolge

#28 → #29 → #30 → #31 → #32, jeweils eigener Branch/PR. #30 und #31 sind die
aufwändigsten (JS + AMD-Build); bei Unklarheiten zu Design-Entscheidungen (z. B.
#28: Validierungsfehler vs. Auto-Deaktivierung) gilt der im Issue genannte Default,
sonst kurz beim User nachfragen.
