# local_ai_task_guide — KI-Aufgabenbegleiter

Moodle-Zusatzplugin (Component `local_ai_task_guide`), das echte Moodle-Aktivitätsseiten
um einen aufgabenbezogenen Aufgabenbot ergänzt — auf Basis von `local_ai_manager` und im
visuellen Anschluss an `block_ai_chat`.

**Status:** Alpha / Skeleton. Zielversion: Moodle 5.0 (5.1 in Sicht).

## Verbindliche Produktentscheidungen

- PRD: `../moo-gpt/docs/plans/prd-local-ai-task-guide-aufgabenbot.md`
- ADR 0009 (Repo-/Referenz-Entscheidung): `docs/adr/0009-local-ai-task-guide-eigenes-repo-moo-gpt-lebende-referenz.md`
  (gespiegelt aus `../moo-gpt/docs/adr/`)

`moo-gpt` (Sibling-Repo `../moo-gpt`) ist die **lebende Referenz** für Prompts,
Algorithmen und Verhalten des geteilten didaktischen Kerns — read-only, niemals
verändert oder kopiert (siehe ADR 0009).

## Was dieses Plugin NICHT neu baut

Auth/Caps, DB-Zugriff, AI-Connector/Logging, Chat-UI-Muster und Kontextzugriff kommen
aus Moodle-Core, `local_ai_manager` und `block_ai_chat`. Siehe ADR 0009, Abschnitt
„Was Moodle/Plugins liefern".

## Sprachen

Moodles Plugin-Richtlinie empfiehlt, nur `lang/en` mitzuliefern und Übersetzungen über
lang.moodle.org zu pflegen. `lang/de` wird hier bewusst trotzdem mitgeliefert: Zielgruppe
sind deutsche Schulen, PRD und CONTEXT.md sind vollständig deutsch, und eine Lücke bis zur
ersten lang.moodle.org-Synchronisation wäre für den praktischen Einsatz nicht akzeptabel.

## Entwicklung

Branch: `dev`. Commits nach Conventional Commits (`feat/fix/docs/chore/refactor`).
Push/Remote nur auf explizite Aufforderung.
