# Portfolio-Export von Aufgabenchats zurückgestellt: exaport empfängt keine Anhänge

Status: deferred

Datum: 2026-08-02. Wayfinder-Karte
[#125](https://github.com/matthiasgruenwald/moodle-local_ai_task_guide/issues/125),
auflösendes Ticket
[#132](https://github.com/matthiasgruenwald/moodle-local_ai_task_guide/issues/132).

Schüler:innen sollten lückenlose Ausschnitte ihres Aufgabenchats samt Anhängen über
Moodles Portfolio-API exportieren können. Zielort war Exabis ePortfolio
(`block_exaport`) — Mahara ist kostenpflichtig geworden, exaport ist damit das
Portfolio der Wahl. Als Format war „HTML mit Anhängen" gesetzt, weil Schüler:innen
sehr viel per Screenshot belegen; ohne Anhänge wäre der Export wertlos.

## Entscheidung

Das Vorhaben wird **zurückgestellt, nicht verworfen**. Es wird kein Portfolio-Caller
gebaut, solange kein Ziel existiert, das Anhänge empfangen kann.

Insbesondere wird der Defekt von exaport **nicht umgangen**. Geprüft und verworfen
wurden: `data:`-URIs im HTML, ZIP- oder PDF-Verpackung als `PORTFOLIO_FORMAT_FILE`,
`https://`-Hotlinks auf unser `pluginfile.php`, sowie eine eigene Export-Ablage mit
unlisted Token-URL. Jede Variante liefert entweder keinen ansehbaren Eintrag oder
einen, der später still zerfällt.

## Begründung

Der Kern trägt den Weg — das Ziel nicht.

- Ein `local`-Plugin kann Portfolio-Caller sein; die API prüft auf eine gültige
  Komponente, nicht auf `mod_*`. Siehe
  [Recherche zum Portfolio-Caller](../research-portfolio-caller-local-plugin-2026-07-31.md).
- Für Anhänge kennt der Kern `PORTFOLIO_FORMAT_RICHHTML` (ZIP mit echten Dateien) und
  `LEAP2A`. `PORTFOLIO_FORMAT_PLAINHTML` ist in `lib/portfolio/constants.php:96`
  wörtlich als *„a single html representation — no attachments"* definiert; der
  ursprüngliche Plan, dort `data:`-URIs unterzubringen, war eine Zweckentfremdung.
- `block_exaport` meldet ausschließlich `PORTFOLIO_FORMAT_FILE` — im Kern als
  *„the most basic fallback format"* dokumentiert — und legt je übergebener Datei ein
  eigenes Item an. Siehe
  [Recherche zur exaport-Andockung](../research-block-exaport-portfolio-andockung-2026-07-31.md).
- Ein Testexport in der Testumgebung (Moodle 5.0.8, `block_exaport` 2026071003) hat den
  Rest gezeigt: exaport rendert HTML inline, jagt es aber durch `clean_text()`.
  `URI.AllowedSchemes` (`lib/weblib.php:1118`) kennt kein `data` — eingebettete Anhänge
  werden ersatzlos entfernt. Der Zweig endet mit `die` vor `send_stored_file()`, die
  Rohdatei ist über `portfoliofile.php` also gar nicht zu bekommen.
- Ausweichformate scheitern an der Anzeige: exaport rendert im Item **nur Bilder**
  inline (`item.php:326`), alles andere ist ein Popup-Link ohne `download`-Parameter,
  und dort gilt `optional_param('download', true)` (`portfoliofile.php:55`). ZIP und PDF
  kommen also als Download an, nicht als ansehbarer Eintrag. Ein Portfolio dient dem
  Vorzeigen.
- Hotlinks scheitern an der Haltbarkeit: `local_ai_task_guide_pluginfile()`
  (`lib.php:42`) verlangt `require_login()` und `anhangablage::can_access_message()`.
  exaport teilt Views und seit 07/2026 auch Kategorien öffentlich per Hash-URL — dort
  ohne Login. Der Beleg zerfiele später und unbemerkt.

Die verbleibenden Ziele mit `RICHHTML` sind **Download** (ZIP auf den Rechner) und
**Google Docs** (Ablage, kein Portfolio). Beides trägt den Aufwand nicht.

## Warum Warten allein nicht hilft

Der Portfolio-Empfang von exaport ist der tote Winkel des Plugins:
`lib/portfolio_plugin/lib.php` wurde am 2012-12-27 angelegt und hat seither **keine
funktionale Änderung** erfahren; alles seit 2020 waren Fremdeingriffe (Codestyle 2022
und 2024, Security-Sweep 2025-11, Kategorien-Refactor 2026-05). In `portfoliofile.php`
war der letzte fachliche Eingriff am 2024-03-13.

Der Rest des Plugins wird dagegen stark weiterentwickelt: Kategorien von 1:m auf m:n,
Flat-View mit Echtzeitsuche und Filtern, Kategorie-Distribution an Klassen, öffentliches
Kategorien-Sharing, Moodle-5.2-Kompatibilität, mehrere XSS-Fixes. An der Empfangsseite
arbeitet nur niemand.

## Konsequenzen

- Kein Portfolio-Caller, kein zweiter Formatzweig, kein `PLAINHTML` im Plugin.
- Die Vorarbeit bleibt verwertbar und liegt hier im Repo: die beiden Recherchen oben,
  der Prototyp der Auswahl-UI auf Branch `prototype/chatexport-auswahl-ui`, und die
  Entscheidungen der Karte in den geschlossenen Tickets #126–#132.
- [#109](https://github.com/matthiasgruenwald/moodle-local_ai_task_guide/issues/109)
  (Chat-Anhänge in den privaten Dateien ablegen) war zugunsten des Portfolio-Wegs
  abgelöst und geschlossen worden. Es ist damit wieder der naheliegende Ersatzweg —
  drückt der Bedarf, bevor exaport nachzieht, gehört es reopened.
- Wiederaufnahmebedingung: `block_exaport` empfängt `PORTFOLIO_FORMAT_RICHHTML` und legt
  daraus **ein** Item mit HTML-`intro` plus Anhangdateien an. Die Bausteine liegen im
  Plugin bereits ungenutzt bereit (Items haben ein HTML-`intro` mit eigener
  Editor-Filearea, `block_exaport_multiple_files_in_item` erlaubt bis zu 10 Dateien pro
  Item). Der Ort für den Upstream-PR an [`gtn/exaport`](https://github.com/gtn/exaport)
  ist [#134](https://github.com/matthiasgruenwald/moodle-local_ai_task_guide/issues/134).
- Ist das erfüllt: Karte #125 samt #130 und #131 **reopen**, nicht neu kartieren. Der
  Caller dockt dann ohne Sonderweg an.
