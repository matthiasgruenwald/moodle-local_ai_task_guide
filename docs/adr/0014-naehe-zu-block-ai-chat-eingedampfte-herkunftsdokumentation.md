# Nähe zu `block_ai_chat`: eine Fundstelle statt verstreuter Vergleichskommentare

Status: accepted

## Kontext

Die Aufgabenbot-Oberfläche lehnt sich visuell/verhaltenstechnisch an
`block_ai_chat` an (siehe README, Abschnitt „Chat-Oberfläche“). Über den
gesamten Baum verteilt erklärten rund hundert Kommentarzeilen einzeln, wie
sich dieses Plugin zu `block_ai_chat` verhält — im Stylesheet, in
Webservice-Klassendocs, in Templates und AMD-Quellen. Diese Vergleichskommentare
veralten unbemerkt, sobald eine der betroffenen Dateien aus anderen Gründen
umgeschrieben wird (siehe Issues #198, #200, #201).

## Audit (Issue #205)

- Die Templates (`templates/aufgabenbot.mustache`,
  `templates/aufgabenbot_message.mustache`, `styles.css`) sind strukturell
  eigenständig — kein gemeinsamer Code, nur visuelle/verhaltensbezogene
  Anlehnung an bekannte `block_ai_chat`-3.3-Muster.
- Die AMD-Module teilen im Maximum knapp dreißig Zeilen mit vergleichbaren
  `block_ai_chat`-Modulen, überwiegend Importe und schließende Klammern — kein
  kopierter Programmkern.
- Es gibt keinen Laufzeit-Import und keinen Laufzeit-Aufruf von `block_ai_chat`
  aus diesem Plugin (zugesichert durch
  `tests/output/aufgabenbot_message_test.php`).
- Beide Plugins stehen unter GPL v3 oder neuer. Selbst eine deutlich stärkere
  Anlehnung als die tatsächlich vorhandene wäre lizenzrechtlich unproblematisch.

## Entscheidung

Die Herkunftsdokumentation zu `block_ai_chat` lebt an genau zwei Stellen:

1. Diesem ADR — für die Einordnung, warum und wie stark sich das Plugin an
   `block_ai_chat` anlehnt, und warum das lizenzrechtlich unproblematisch ist.
2. Dem GPL-Herkunftsvermerk in `templates/aufgabenbot_message.mustache` — die
   rechtlich relevante Nennung (Copyright ISB Bayern, GNU GPL v3+) für die von
   `block_ai_chat` 3.3 informierte Nachrichten-Projektion. Unverändert und per
   `tests/output/aufgabenbot_message_test.php` abgesichert.

Einzelne Code-Kommentare, die lediglich erklären, dass eine bestimmte Stelle
„analog zu“ oder „mirrors“ `block_ai_chat` ist, ohne einen eigenen
rechtlichen oder technischen Zusatzwert zu tragen, werden entfernt — sie
gehören hierher statt an rund hundert Einzelstellen im Baum.

## Konsequenzen

- Ein Leser muss nur eine Stelle (dieses ADR) statt vieler Einzelkommentare
  konsultieren, um die Nähe zu `block_ai_chat` einzuordnen.
- Der GPL-Herkunftsvermerk und die ihn absichernden Tests bleiben unverändert
  bestehen — nur die zusätzlichen, nicht rechtlich relevanten
  Vergleichserklärungen entfallen.
- Künftige Refactorings der betroffenen Dateien reißen keine veralteten
  Vergleichskommentare mehr mit.
