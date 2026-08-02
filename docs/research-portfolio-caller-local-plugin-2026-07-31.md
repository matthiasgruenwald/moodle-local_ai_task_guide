# Recherche: Portfolio-Caller aus einem `local`-Plugin (Moodle 5.0)

> **Zurückgestellt am 2026-08-02.** Das Vorhaben, Aufgabenchats über die Portfolio-API
> zu exportieren, wurde gestoppt — nicht an dieser Recherche: der Weg unten trägt und
> bleibt die Bauanleitung für eine Wiederaufnahme. Gestoppt wurde am Ziel `block_exaport`,
> das keine Anhänge empfangen kann. Begründung und Wiederaufnahmebedingung:
> [ADR 0013](adr/0013-portfolio-export-zurueckgestellt-exaport.md).

Bearbeitet für Wayfinder-Ticket #126, Karte #125. Stand 2026-07-31.

Primärquelle ist der lokal vorliegende Moodle-Kern unter `/opt/moodle` (Release 5.0.8,
Build 20260608, `version.php:33`). Zeilenangaben beziehen sich darauf.

## Fragestellung

Trägt Moodles Portfolio-API einen Aufruf aus einem `local`-Plugin, oder ist sie faktisch
auf `mod_*` zugeschnitten? Und wenn sie ihn trägt: mit welchen Klassen, Dateien und
Formaten?

## Antwort in einem Satz

**Ja, der Weg ist gangbar.** Die API prüft nirgends auf `mod_*`; sie prüft auf eine gültige
Komponente. Ein `local`-Plugin muss dafür eine `locallib.php` besitzen und von
`portfolio_caller_base` erben statt von `portfolio_module_caller_base`. Es gibt allerdings
**kein Vorbild im Kern** — alle sechs Kern-Caller sind `mod_*`.

## 1. Trägt die API ein `local`-Plugin?

Ja. Der Flaschenhals ist `portfolio_include_callback_file()`
(`lib/portfoliolib.php:1268`). Sie prüft ausschließlich:

```php
if (!get_component_version($component)) {           // lib/portfoliolib.php:1309
    throw new portfolio_button_exception('nocallbackcomponent', ...);
}
if (!$componentloc = core_component::get_component_directory($component)) {  // :1314
    throw new portfolio_button_exception('nocallbackcomponent', ...);
}
```

Beides trifft auf `local_ai_task_guide` zu. Danach wird eine von drei Dateien im
Plugin-Verzeichnis eingebunden (`lib/portfoliolib.php:1321-1333`):

| Datei | Verhalten |
|---|---|
| `locallib.php` | eingebunden, keine Warnung — **der vorgesehene Weg** |
| `portfoliolib.php` | eingebunden, aber `debugging(...)`-Warnung „Please standardise…" |
| `portfolio_callback.php` | eingebunden, dieselbe Warnung |

Existiert keine davon, fliegt `nocallbackfile` (`:1338`). **Das Plugin hat heute keine
`locallib.php`** — sie muss angelegt werden, und sei es nur als Einbindungspunkt.

Abschließend prüft die Funktion die Klasse (`:1341-1344`):

```php
if (!class_exists($class) || !is_subclass_of($class, 'portfolio_caller_base')) {
    throw new portfolio_button_exception('nocallbackclass', 'portfolio', '', $class);
}
```

Kein `mod`-Bezug an irgendeiner Stelle.

## 2. Welche Basisklasse?

**`portfolio_caller_base`** (`lib/portfolio/caller.php:39`), nicht
`portfolio_module_caller_base` (`:498`).

`portfolio_module_caller_base` ist reine Bequemlichkeit für Aktivitätsmodule und
implementiert drei Dinge auf `mod`-Annahmen:

- `get_navigation()` gibt `[$extranav, $this->cm]` zurück (`:516`)
- `get_return_url()` baut hart `$CFG->wwwroot . '/mod/' . $this->cm->modname . '/view.php?id=…'` (`:529`)
- `set_context($PAGE)` setzt den Modulkontext (`:569`)

Das erste und dritte passen für uns, das zweite nicht: Der Aufgabenbot lebt zwar auf einer
Aktivitätsseite mit `cmid`, die Rückkehr-URL ist aber die Aktivitätsseite selbst — die
lässt sich aus `$cm` sauber selbst bauen. Eine Vererbung von `portfolio_module_caller_base`
wäre technisch möglich (wir haben ja eine `cmid`), führt aber dazu, dass wir zwei der drei
geerbten Methoden wieder überschreiben. Sauberer: direkt von `portfolio_caller_base` erben
und die drei abstrakten Methoden selbst beantworten.

## 3. Registrierung und Button

Es gibt **keine Registrierung** in `db/*.php` — der Button wird an Ort und Stelle im
Ausgabecode gebaut (`lib/portfoliolib.php:63-68`):

```php
require_once($CFG->libdir . '/portfoliolib.php');

$button = new portfolio_add_button();
$button->set_callback_options(
    'local_ai_task_guide_portfolio_caller',   // Klassenname
    ['cmid' => $cm->id, 'fromid' => $from, 'toid' => $to],
    'local_ai_task_guide'                     // Komponente, NICHT der Dateipfad
);
$button->set_formats([PORTFOLIO_FORMAT_RICHHTML, PORTFOLIO_FORMAT_PLAINHTML]);
echo $button->to_html(PORTFOLIO_ADD_ICON_LINK);
```

`set_callback_options()` (`:152`) ruft intern `portfolio_include_callback_file()` auf,
lädt also die Klasse sofort. Wird als dritter Parameter ein Pfad statt eines
Komponentennamens übergeben, versucht Moodle ihn umzurechnen und gibt eine
`debugging()`-Warnung aus (`:1305`) — also immer `local_ai_task_guide` übergeben.

### Wo darf die Klasse liegen?

Zwei belegte Möglichkeiten:

1. **In `locallib.php` selbst.** So machen es `mod_forum`
   (`mod/forum/locallib.php:36`), `mod_assign` (`mod/assign/locallib.php:9891`),
   `mod_glossary` (`mod/glossary/locallib.php:33` und `:218`) und `mod_data`
   (`mod/data/locallib.php:33`).
2. **In `classes/portfolio_caller.php`**, mit dem Klassennamen
   `local_ai_task_guide_portfolio_caller` — so macht es `mod_workshop`
   (`mod/workshop/classes/portfolio_caller.php:36`). Das funktioniert, weil Moodles
   Autoloader für Klassen direkt in `classes/` zusätzlich die alte Unterstrich-Schreibweise
   registriert (`lib/classes/component.php:1130`):

   ```php
   if ($namespace === '') {
       // Legacy long frankenstyle class name.
       self::$classmap[$component . '_' . $classname] = "$fulldir/$filename";
   }
   ```

   **Achtung:** Auch in diesem Fall muss `locallib.php` existieren, sonst wirft
   `portfolio_include_callback_file()` vorher `nocallbackfile`. Workshop hat eine.

Empfehlung für unser Plugin: Klasse nach `classes/portfolio_caller.php` (passt zur
Repo-Regel „viele kleine Dateien"), plus eine schlanke `locallib.php`, die nur existiert,
damit die API zufrieden ist. Das ist genau das Workshop-Muster.

## 4. Pflichtmethoden

Abstrakt in `portfolio_caller_base` und damit zwingend:

| Methode | Zeile | Aufgabe |
|---|---|---|
| `expected_time()` | `caller.php:121` | Laufzeitschätzung, `PORTFOLIO_TIME_LOW/MODERATE/HIGH`. Für ein Transkript mit wenigen Bildern: `PORTFOLIO_TIME_LOW`, bei Anhängen `expected_time_file()` (`:128`) verwenden. |
| `get_navigation()` | `:141` | Zusätzliche Breadcrumb-Einträge plus `$cm`. |
| `get_sha1()` | `:146` | Prüfsumme des Inhalts; erkennt Doppel-Exporte. Muster aus `mod/glossary/locallib.php:369`: `sha1(serialize($daten) . $this->get_sha1_file())`, wenn Dateien dabei sind. |
| `prepare_package()` | `:284` | Baut das Paket (siehe unten). |
| `get_return_url()` | `:334` | Wohin nach Export/Abbruch — bei uns die Aktivitätsseite. |
| `check_permissions()` | `:340` | Eigene Rechteprüfung. Hier gehört `has_capability('local/ai_task_guide:export', context_module::instance($cm->id))` hin **plus** die Eigentümerprüfung und die Sperren (Plenumsphase, `draft`, Sichtbarkeit). |
| `load_data()` | `:362` | Lädt Daten aus der DB, setzt `$this->singlefile`/`$this->multifiles`, ruft `add_format()`. |
| `set_context($PAGE)` | `:482` | Setzt den Seitenkontext; bei uns `$PAGE->set_context(context_module::instance($cm->id))`. |
| `base_supported_formats()` | `:327` | **statisch**, muss überschrieben werden, sonst `coding_exception`. |

Zusätzlich üblich, aber nicht abstrakt: `expected_callbackargs()` (deklariert Pflicht- und
Optionalargumente, Beispiel `mod/glossary/locallib.php:231`) und `display_name()`
(`caller.php`-Umfeld, Beispiel `mod/glossary/locallib.php:309`).

## 5. Formate und Dateiübergabe

Die Konstanten stehen in `lib/portfolio/constants.php:80-142`. Relevant sind vier:

| Konstant | Klasse | Erbt von | Bedeutung |
|---|---|---|---|
| `PORTFOLIO_FORMAT_FILE` | `portfolio_format_file` (`formats.php:147`) | — | eine einzelne Datei |
| `PORTFOLIO_FORMAT_PLAINHTML` | `portfolio_format_plainhtml` (`:237`) | `portfolio_format_file` | **eine** HTML-Datei, keine Anhänge |
| `PORTFOLIO_FORMAT_RICHHTML` | `portfolio_format_richhtml` (`:372`) | `portfolio_format_rich` | HTML **plus** Anhänge, als ZIP |
| `PORTFOLIO_FORMAT_LEAP2A` | `portfolio_format_leap2a` (`:439`) | `portfolio_format_rich` | LEAP2A-Manifest plus Dateien |

**Nur `RICHHTML` trägt HTML und mehrere Anhänge in einem Paket.** Die Anhänge landen im
ZIP unter `site_files/` (`formats.php:381`), und `portfolio_format_richhtml::file_output()`
(`:389`) erzeugt das passende Markup für den Verweis aus dem HTML heraus.

Wichtig: `PLAINHTML` und `RICHHTML` sind **kein** gemeinsamer Zweig.
`portfolio_format_plainhtml extends portfolio_format_file`, `portfolio_format_richhtml
extends portfolio_format_rich`. Beide erklären einander ausdrücklich für unverträglich
(`formats.php:264` bzw. `:425`). Ein Caller darf sie trotzdem **beide** anbieten: In
`portfolio_most_specific_formats()` (`lib/portfoliolib.php`) werden Konflikte nur aus der
*allgemeinen* Liste entfernt, die vom Caller gesetzten *spezifischen* Formate bleiben
vollständig erhalten. Das ist der Hebel, um gleichzeitig ZIP-fähige und nur-Datei-fähige
Ziele zu bedienen — siehe die Exaport-Recherche.

### Dateien übergeben

Zwei Wege, beide über den Exporter:

```php
public function prepare_package() {
    $format = $this->exporter->get('formatclass');

    if ($format === PORTFOLIO_FORMAT_RICHHTML) {
        foreach ($this->multifiles as $file) {
            $this->exporter->copy_existing_file($file);       // exporter.php:765
        }
        $this->exporter->write_new_file($html, 'chat.html');  // exporter.php:793
    } else if ($format === PORTFOLIO_FORMAT_PLAINHTML) {
        $this->exporter->write_new_file($html, 'chat.html');
    } else {
        throw new portfolio_caller_exception('unexpected_format_class', 'local_ai_task_guide');
    }
}
```

Die Dateien werden in `load_data()` gesetzt und bestimmen dort auch das Format —
Vorbild `mod/glossary/locallib.php:353-364`:

```php
$fs = get_file_storage();
$this->multifiles = $fs->get_area_files($context->id, 'local_ai_task_guide',
    'attachment', $itemid, 'timemodified', false);

if (!empty($this->multifiles)) {
    $this->add_format(PORTFOLIO_FORMAT_RICHHTML);
} else {
    $this->add_format(PORTFOLIO_FORMAT_PLAINHTML);
}
```

Wer `$this->singlefile`/`$this->multifiles` setzt, bekommt mit `prepare_package_file()`
(`caller.php:292`) eine fertige Standardimplementierung geschenkt — die taugt aber nur für
reine Dateiexporte ohne eigenes HTML.

## 6. Vorbilder außerhalb von `mod_*`

**Es gibt keine im Moodle-Kern.** Vollständige Liste der Caller in `/opt/moodle`:

```
mod/data/locallib.php:33          data_portfolio_caller
mod/assign/locallib.php:9891      assign_portfolio_caller
mod/glossary/locallib.php:33      glossary_full_portfolio_caller
mod/glossary/locallib.php:218     glossary_entry_portfolio_caller
mod/forum/locallib.php:36         forum_portfolio_caller
mod/workshop/classes/portfolio_caller.php:36   mod_workshop_portfolio_caller
```

Alle sechs erben von `portfolio_module_caller_base`. Auch `portfolio_add_button` wird im
Kern außerhalb von `mod/` nirgends verwendet (Treffer nur in `lang/en/*.php` und
`lib/db/caches.php`).

Das ist ein Risiko, aber ein kalkulierbares: Der Mechanismus selbst ist nachweislich
komponentenagnostisch (Abschnitt 1), es fehlt lediglich der Beweis durch fremden Code.
**Wir sind vermutlich die Ersten** — entsprechend früh sollte ein echter Testexport laufen
(Ticket #128).

## 7. Absicherung

- **Globaler Schalter:** `$CFG->enableportfolios`. Ist er aus, liefert
  `portfolio_instances()` nichts und der Button rendert nicht. Vor dem Buildaufwand also
  `portfolio_instances(true, false)` prüfen und den Button sonst weglassen.
- **Capability:** Es gibt keine automatische Prüfung. `check_permissions()` ist der
  einzige Ort, an dem wir sie erzwingen — sie wird während des Exportvorgangs vom Exporter
  gerufen, nicht beim Rendern des Buttons. **Beides ist nötig:** beim Rendern für die
  Sichtbarkeit, in `check_permissions()` für die Sicherheit.
- **Sesskey:** Übernimmt `portfolio/add.php`, nicht der Caller.
- Die Sperren aus der Karte (Plenumsphase, `draft`, Aktivitätssichtbarkeit) gehören in
  `check_permissions()`, nicht nur in die Button-Sichtbarkeit — sonst ist eine bereits
  geöffnete Exportseite ein Umgehungsweg.

## Restrisiken

1. **Kein Präzedenzfall.** Kein `local_*`- oder `block_*`-Plugin im Kern nutzt die API.
   Unbelegt bleibt, ob es in freier Wildbahn Stolpersteine gibt, die erst beim echten
   Export auftreten (z. B. rund um `set_context()` oder die Rückkehr-URL).
2. **`locallib.php` als Pflichtdatei** ist eine Eigenart der API, keine Konvention für
   `local`-Plugins. Sie muss angelegt werden, auch wenn sie fast leer bleibt.
3. **Formatwahl trifft die Person, nicht wir.** Welches Format zum Zug kommt, entscheidet
   sich erst aus der Schnittmenge Caller × gewähltes Ziel. `prepare_package()` muss daher
   jeden angebotenen Formatzweig sauber bedienen — sonst fliegt die Ausnahme erst beim
   Anwender.
4. **Nicht geprüft:** Verhalten bei sehr großen Paketen, Queue-Export
   (`PORTFOLIO_TIME_HIGH` schiebt den Export in einen Cron-Lauf) und die Interaktion mit
   `$CFG->maxbytes`. Steht als Nebel auf der Karte.
