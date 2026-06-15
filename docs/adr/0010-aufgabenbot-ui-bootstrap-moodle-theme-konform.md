# Aufgabenbot-Chat-Widget: Bootstrap/Moodle-Theme-konforme Innenansicht

Status: accepted

V1 (#3) verlangte, dass der Aufgabenbot "visuell unterscheidbar von `block_ai_chat`"
ist; daraus entstand vollständig eigenständiges custom CSS ohne Bootstrap-/
Moodle-Theme-Klassen. Das V1.1-HITL-Feedback (12.06.2026) bemängelt das Ergebnis
als "stumpfen Text", der nicht auf das Moodle-Theme reagiert — inkl. sichtbarem
Roh-HTML in Bot-Antworten, weil (anders als `block_ai_chat/reply.mustache` mit
`{{{text}}}`) HTML nicht ungeescaped gerendert wird.

**Klarstellung/Entscheidung**: Die eigene visuelle Identität aus #3 bezieht sich
nur auf den **Einstiegspunkt** — Launcher/Avatar mit Icon, Titel und Hinweiszeile
aus dem Aufgabenprofil, eigene Position, eigener Conversation-Store. Innerhalb
des geöffneten Chat-Panels orientiert sich die Darstellung an `block_ai_chat`:
Bootstrap-Klassen (`btn`, `form-control`, `card` etc.) statt custom CSS,
HTML-Rendering von Bot-Antworten via `{{{...}}}`. So funktioniert das Panel mit
jedem Moodle-Theme. Abgrenzung von `block_ai_chat` ggf. nur über Akzent-/
Hintergrundfarbe.
