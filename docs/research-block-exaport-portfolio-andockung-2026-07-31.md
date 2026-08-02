# Recherche: Wie `block_exaport` an die Portfolio-API andockt

> **Zurückgestellt am 2026-08-02.** Das Vorhaben, Aufgabenchats über die Portfolio-API
> zu exportieren, wurde gestoppt: exaport kann keine Anhänge empfangen, und ein Export
> ohne die im Chat benutzten Screenshots ist wertlos. Die Befunde unten bleiben gültig
> und sind der Beleg dafür — insbesondere Abschnitt 2 (nur `PORTFOLIO_FORMAT_FILE`).
> Begründung und Wiederaufnahmebedingung: [ADR 0013](adr/0013-portfolio-export-zurueckgestellt-exaport.md).

Bearbeitet für Wayfinder-Ticket #127, Karte #125. Stand 2026-07-31.

Primärquelle ist der Quellcode unter <https://github.com/gtn/exaport> (Stand 2026-07-10),
gelesen über die GitHub-API. Ergänzend der lokale Moodle-Kern `/opt/moodle` (5.0.8).

## Fragestellung

Auf welchem Weg dockt Exabis ePortfolio (`block_exaport`) an Moodles Portfolio-API an,
welche Formate nimmt es an, und was muss unser Exportpaket liefern?

## Antwort in einem Satz

Exaport bringt ein eigenes Portfolio-Ziel-Plugin `portfolio_exaport` mit, das
**ausschließlich `PORTFOLIO_FORMAT_FILE` unterstützt** — also keine ZIP-Pakete mit
Anhängen. Wer exaport erreichen will, muss eine **einzelne Datei** liefern.

## 1. Andockweg

Exaport liefert ein Portfolio-Ziel-Plugin mit. Im Repo liegt es doppelt:

- `portfolio_plugin/exaport/` — der Teil, der nach `<moodle>/portfolio/exaport/` installiert wird
- `lib/portfolio_plugin/` — die eigentliche Implementierung, die im Block-Verzeichnis bleibt

Die erste Datei ist nur eine Weiche
(`portfolio_plugin/exaport/lib.php`):

```php
if (!file_exists($CFG->dirroot . '/blocks/exaport/lib/portfolio_plugin/' . basename(__FILE__))) {
    die('Exabis Eportfolio not installed');
}
require($CFG->dirroot . '/blocks/exaport/lib/portfolio_plugin/' . basename(__FILE__));
```

Das heißt in der Praxis: **zwei Installationsschritte.** `block_exaport` allein reicht
nicht — das Ziel-Plugin muss zusätzlich nach `portfolio/exaport/` gelegt und unter
Website-Administration → Plugins → Portfolios aktiviert werden. Der Marketplace-Eintrag
liefert nur den Block; auf diesen Zusatzschritt weist das Repo hin, aber er ist leicht zu
übersehen. Für Ticket #128 ist das der entscheidende Punkt.

Der Andockpunkt ist also die reguläre Portfolio-API, kein Sonderweg. (Exaport hat daneben
eigene Importwege — `import_file.php`, `import_moodle.php`, `.epx`-Dateien im Verzeichnis
`epxfiles/` — die für uns aber nicht relevant sind.)

## 2. Akzeptierte Formate

Aus `lib/portfolio_plugin/lib.php`:

```php
class portfolio_plugin_exaport extends portfolio_plugin_push_base {

    public function supported_formats() {
        return array(PORTFOLIO_FORMAT_FILE);
    }
```

**Nur `PORTFOLIO_FORMAT_FILE`.** Kein `RICHHTML`, kein `LEAP2A`, kein `RICH`.

Was das konkret bedeutet, ergibt sich aus `portfolio_supported_formats_intersect()`
(`/opt/moodle/lib/portfoliolib.php`), die per `$callerformat instanceof $pluginformatclass`
prüft. Die Vererbung in `/opt/moodle/lib/portfolio/formats.php` ist:

```
portfolio_format_file            (:147)   ← exaport akzeptiert diesen Zweig
├── portfolio_format_plainhtml   (:237)   ← wird damit AKZEPTIERT
├── portfolio_format_image       (:194)
├── portfolio_format_pdf         (:531)
└── …

portfolio_format_rich                     ← exaport akzeptiert diesen Zweig NICHT
├── portfolio_format_richhtml    (:372)   ← wird ABGELEHNT
└── portfolio_format_leap2a      (:439)   ← wird ABGELEHNT
```

Damit gilt:

| Format | Kommt exaport in der Zielauswahl? |
|---|---|
| `PORTFOLIO_FORMAT_PLAINHTML` | **ja** (Unterklasse von `file`) |
| `PORTFOLIO_FORMAT_FILE` | ja |
| `PORTFOLIO_FORMAT_IMAGE`, `PDF` | ja |
| `PORTFOLIO_FORMAT_RICHHTML` | **nein** |
| `PORTFOLIO_FORMAT_LEAP2A` | nein |

Eine Mime-Beschränkung gibt es nicht: `portfolio_plugin_exaport` überschreibt
`file_mime_check()` nicht, die Basisimplementierung
(`/opt/moodle/lib/portfolio/plugin.php`) gibt immer `true` zurück.

**Das kollidiert mit der Kartenentscheidung „HTML mit eingebetteten Anhängen".** Diese
Entscheidung setzt `RICHHTML` voraus — und genau das nimmt exaport nicht. Siehe
Anforderungsliste unten.

## 3./4. Was aus dem Paket in exaport wird

`send_package()` in `lib/portfolio_plugin/lib.php` ist kurz und aufschlussreich:

```php
public function send_package() {
    global $USER, $DB;
    $files = $this->exporter->get_tempfiles();
    if (empty($files)) { return; }
    $fs = get_file_storage();
    $categoryid = 0;                       // "Save to main category (uncategorized)"

    foreach ($files as $file) {
        $item = new stdClass;
        $item->userid       = $USER->id;
        $item->timemodified = time();
        $item->courseid     = 0;
        $item->name         = $file->get_filename();
        $item->type         = 'file';
        $item->intro        = '';
        if ($item->id = $DB->insert_record('block_exaportitem', $item)) {
            $filerecord = new stdClass();
            $filerecord->contextid = context_user::instance($USER->id)->id;
            $filerecord->component = 'block_exaport';
            $filerecord->filearea  = 'item_file';
            $filerecord->itemid    = $item->id;
            $fs->create_file_from_storedfile($filerecord, $file);
            $this->lastitem = $item;
        }
    }
}
```

Daraus folgt für unsere Fragen:

- **Ein Artefakt je Datei.** Jede Datei im Paket wird ein eigener `block_exaportitem` vom
  Typ `file` — nicht ein Eintrag mit Anhängen. Mehrere Dateien ergäben mehrere lose
  Einträge ohne Bezug zueinander.
- **Der Titel ist der Dateiname.** `$item->name = $file->get_filename()`. Es gibt keinen
  Weg, aus dem Caller heraus einen anderen Titel zu setzen. Der Dateiname *ist* die
  Beschriftung im Portfolio.
- **Keine Beschreibung.** `$item->intro = ''` — fest. Ein Beschreibungstext aus dem
  Caller kommt nicht an.
- **Keine Kategorie.** `$categoryid = 0`, der Kategoriecode ist auskommentiert; alles
  landet in „Uncategorized". Die Person kann es danach selbst einsortieren:
  `get_interactive_continue_url()` führt direkt auf
  `blocks/exaport/item.php?...&action=edit`, also in die Bearbeitungsmaske des eben
  angelegten Eintrags. Dort lassen sich Name, Beschreibung und Kategorie nachziehen.
- **Dateien liegen im Nutzerkontext** (`context_user::instance($USER->id)`, Komponente
  `block_exaport`, Bereich `item_file`) — sie gehören ab dem Export der Person, nicht uns.
  Das entspricht genau der Argumentation, mit der #109 geschlossen wurde.

## 5. Grenzen bei Größe und Anzahl

Im exaport-Code **keine**: weder Größen- noch Anzahlprüfung in `send_package()`. Wirksam
sind damit nur die Grenzen von Moodle selbst (`$CFG->maxbytes`, `$CFG->userquota` auf dem
Nutzerkontext, PHP-Limits). Belastbar geprüft ist das nicht — es ist ein Rückschluss aus
der Abwesenheit von Prüfcode, keine positive Quelle.

## 6. Moodle-5.0-Kompatibilität

Aus `version.php` von `gtn/exaport` (Stand 2026-07-10):

```php
$plugin->component = 'block_exaport';
$plugin->release   = '5.1';
$plugin->version   = 2026071003;
$plugin->requires  = 2023042400; // moodle 4.2
$plugin->maturity  = MATURITY_STABLE;
```

`requires` ist eine Untergrenze (Moodle 4.2), keine Obergrenze — formal steht Moodle 5.0
nichts im Weg. **Nicht belegt** ist, ob die aktuelle Version tatsächlich gegen Moodle 5.0
getestet wurde; die Marketplace-Seite wurde für diese Recherche nicht abgerufen. Das klärt
Ticket #128 durch Installation.

## Anforderungsliste an unser Exportpaket

Damit ein Chatausschnitt in exaport brauchbar ankommt:

1. **Ein `PORTFOLIO_FORMAT_PLAINHTML`-Zweig ist Pflicht**, sonst erscheint exaport gar
   nicht in der Zielauswahl. `RICHHTML` allein reicht nicht.
2. **Genau eine Datei ausliefern.** Zwei Dateien ergäben zwei zusammenhanglose Einträge.
3. **Anhänge müssen in diese eine Datei hinein**, also als `data:`-URI im `<img>`-Tag
   eingebettet. Das ist der einzige Weg, Screenshots und Transkript in exaport als *einen*
   Eintrag zu halten — und die Karte fordert Screenshots ausdrücklich.
4. **Der Dateiname trägt die ganze Beschriftung**, weil er zum Eintragstitel wird. Also
   sprechend bilden, z. B. `Aufgabenchat-Bruchrechnen-Station-3-2026-07-31.html`, durch
   `clean_filename()` gedreht. Gehashte oder generische Namen (`chat.html`) wären im
   Portfolio unbrauchbar.
5. **Die Herkunftsangabe muss im HTML stehen**, nicht in Metadaten — `intro` kommt nicht
   an, es gibt keinen anderen Transportweg.
6. **Beide Zweige parallel anbieten**: `add_format(PORTFOLIO_FORMAT_RICHHTML)` *und*
   `add_format(PORTFOLIO_FORMAT_PLAINHTML)`. Vom Caller gesetzte Formate überleben die
   Konfliktauflösung in `portfolio_most_specific_formats()` vollständig — die Konflikte
   werden nur aus der allgemeinen Liste entfernt. So bekommt Download/Google Docs das
   saubere ZIP mit echten Dateien, exaport die eingebettete Einzeldatei.

## Restrisiken

1. **Data-URI-Größe.** Ein eingebettetes PNG wächst um rund ein Drittel. Mehrere
   Screenshots in einer HTML-Datei können schnell mehrere Megabyte ergeben — gegen
   `$CFG->maxbytes` und die Nutzerquote ungeprüft.
2. **Rendert exaport die Datei oder bietet es nur Download an?** Nicht geprüft. Falls
   exaport HTML-Einträge nur zum Herunterladen anbietet, ist die eingebettete Variante
   trotzdem richtig, aber weniger komfortabel als erhofft.
3. **Zwei Installationsschritte** (Block plus Ziel-Plugin) sind eine Hürde für fremde
   Admins. Wenn unser Export ohne exaport-Ziel nur „Download" anbietet, muss das im UI
   verständlich bleiben.
4. **`portfolio_plugin_push_base`** bedeutet: exaport wird beim Export direkt beschrieben,
   ohne Zwischenschritt. Fehler beim Schreiben landen im Exportvorgang, nicht bei uns.
   Verhalten bei vollem Nutzerkontingent ungeprüft.
5. **Marktstand nicht verifiziert.** Der gelesene Code ist der `master` von `gtn/exaport`,
   nicht zwingend das, was der Marketplace als stabile Version für Moodle 5.0 ausliefert.
