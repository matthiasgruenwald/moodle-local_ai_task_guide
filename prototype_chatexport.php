<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * PROTOTYP — Wegwerfcode zu Wayfinder-Ticket #129 (Karte #125).
 *
 * Runde 3: eine Gestalt, keine Varianten mehr. Eigener Exportbildschirm mit kompakten
 * Zeilen statt Blasen; Checkboxen sind raus, weil sie Einzelauswahl suggerieren, die es
 * nicht gibt. Stattdessen eine Zuschnitt-Leiste links mit zwei Griffen wie beim
 * Videoschnitt. Startzustand leer, dazu ein flacher Alles/Nichts-Schalter in der
 * Aktionsleiste. Gehoert NICHT nach main.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Gruenwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

require_login();

$PAGE->set_url(new moodle_url('/local/ai_task_guide/prototype_chatexport.php'));
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('standard');
$PAGE->set_title('PROTOTYP: Chatausschnitt-Export');
$PAGE->set_heading('PROTOTYP: Chatausschnitt-Export');

$fallbackicon = $OUTPUT->image_url('fallback1', 'local_ai_task_guide')->out(false);

$turns = [
    [true,  'Ich komme bei Aufgabe 3 nicht weiter. Wie rechne ich das Hebelgesetz aus?'],
    [false, '<p>Schauen wir es uns zusammen an. Das Hebelgesetz sagt: '
        . '<strong>Kraft &times; Kraftarm = Last &times; Lastarm</strong>.</p>'
        . '<p>Welche drei Groessen sind in deiner Aufgabe schon gegeben?</p>'],
    [true,  'Last ist 60 N und der Lastarm 0,4 m. Der Kraftarm ist 1,2 m.'],
    [false, '<p>Sehr gut. Dann kennst du drei von vier Groessen. '
        . 'Stell die Formel doch mal nach der gesuchten Kraft um.</p>'],
    [true,  'F = (60 N * 0,4 m) / 1,2 m?'],
    [false, '<p>Genau richtig umgestellt. Rechne es aus &mdash; was kommt heraus?</p>'],
    [true,  'Ich habe 20 N raus.'],
    [false, '<p>Stimmt. <strong>20 N</strong> &mdash; ein dreimal so langer Kraftarm '
        . 'braucht nur ein Drittel der Kraft. Genau dafuer baut man einen Hebel.</p>'],
    [true,  'Hier ist meine Skizze dazu, passt die so?'],
    [false, '<p>Die Kraftpfeile zeigen in die richtige Richtung. '
        . 'Beschrifte am Drehpunkt noch die beiden Armlaengen, dann ist sie vollstaendig.</p>'],
    [true,  'Und woher weiss ich, wo der Drehpunkt liegt?'],
    [false, '<p>Der Drehpunkt ist die Stelle, um die sich alles dreht &mdash; '
        . 'beim Wippen die Mitte, bei der Schubkarre das Rad. Wo waere er bei deiner Skizze?</p>'],
];

// Winziges graues Platzhalterbild fuer die eine Nachricht mit Anhang.
$fakeattachment = 'data:image/svg+xml;base64,' . base64_encode(
    '<svg xmlns="http://www.w3.org/2000/svg" width="220" height="130">'
    . '<rect width="220" height="130" fill="#dee2e6"/>'
    . '<text x="110" y="70" font-family="sans-serif" font-size="14" fill="#495057" '
    . 'text-anchor="middle">skizze-hebel.png</text></svg>'
);

$messages = [];
foreach ($turns as $i => [$isstudent, $text]) {
    $messages[] = [
        'id' => $i + 1,
        'message' => $text,
        'hasattachment' => ($i === 8),
        'attachment' => ($i === 8) ? $fakeattachment : '',
        'isstudent' => $isstudent,
        'isbot' => !$isstudent,
        'copytitle' => 'Nachricht kopieren',
    ];
}

$context = [
    'cmid' => 42,
    'title' => 'Aufgabe 3: Hebelgesetz',
    'hint' => 'Frag mich, wenn du nicht weiterkommst.',
    'icon' => null,
    'iconurl' => $fallbackicon,
    'opentitle' => 'Aufgabenbot oeffnen',
    'closetitle' => 'Schliessen',
    'sendtitle' => 'Senden',
    'copytitle' => 'Nachricht kopieren',
    'actionstitle' => 'Aktionen',
    'newchat' => 'Neuer Chat (spaeter verfuegbar)',
    'history' => 'Verlauf (spaeter verfuegbar)',
    'canmanagecontext' => false,
    'viewstitle' => 'Ansicht',
    'viewwindow' => 'Fenster',
    'viewopenfull' => 'Vollbild',
    'viewdockright' => 'Rechts andocken',
    'viewdockleft' => 'Links andocken',
    'messageplaceholder' => 'Deine Frage zur Aufgabe …',
    'uploadmode' => 'images',
    'showupload' => true,
    'uploadaccept' => 'image/*',
    'uploadtitle' => 'Bild anhaengen',
    'uploadallowspdf' => false,
    'attachmentremovetitle' => 'Anhang entfernen',
    'locked' => false,
    'lockedtitle' => 'Plenumsphase aktiv',
    'lockedmessage' => 'Die Lehrperson hat den Chat voruebergehend gesperrt.',
    'showusageinfo' => true,
    'dailyused' => 6,
    'dailylimit' => 20,
    'usageinfo' => '6/20 Nachrichten heute',
    'messages' => $messages,
];

echo $OUTPUT->header();
echo html_writer::tag('p', 'Wegwerf-Prototyp zu Ticket #129, Runde 3. Chat ueber „…" → '
    . '„Chat exportieren". Nachrichten sind erfunden.',
    ['class' => 'alert alert-warning']);
echo $OUTPUT->render_from_template('local_ai_task_guide/aufgabenbot', $context);
?>

<style>
/* PROTOTYP-only. Alles unter .proto- ist Wegwerf. */
/* Der Exportbildschirm darf breiter UND hoeher sein als das Chatfenster.
   Wichtig: das PANEL vergroessern, nicht den Dialog — im window-Modus ist das
   Panel fix 500x500 mit overflow:hidden, sonst wird die Aktionsleiste abgeschnitten.
   Die feste Hoehe ist Thema von #133, hier nur fuer diesen Bildschirm vorweggenommen. */
body.local-ai-task-guide-aufgabenbot-window .local-ai-task-guide-aufgabenbot .aufgabenbot-panel.proto-export {
    width: 46rem; max-width: calc(100vw - 2rem);
    height: 82vh; max-height: calc(100vh - 8rem);
}
.aufgabenbot-panel.proto-export .modal-dialog,
.aufgabenbot-panel.proto-export .modal-content { height: 100%; }
.aufgabenbot-panel.proto-export .modal-content { display: flex; flex-direction: column; }
.aufgabenbot-panel.proto-export .modal-body {
    flex: 1 1 auto; min-height: 0; display: flex; flex-direction: column; overflow: hidden;
}
/* Der KI-Hinweisstreifen gehoert zum Reden, nicht zum Exportieren. */
.aufgabenbot-panel.proto-export .aufgabenbot-infobox { display: none; }

.proto-screen { display: flex; flex-direction: column; min-height: 0; flex: 1 1 auto; padding: .25rem 0; }

/* Keine eigene Herkunftskarte mehr: der Panelkopf SELBST wird zur Herkunftsangabe.
   Das spart die ganze Kopfhoehe, die vorher als Abstand ueber der Karte dastand,
   und macht den Moduswechsel oben sofort sichtbar. */
.aufgabenbot-panel.proto-export .aufgabenbot-header {
    background: #f1f6fc; border-bottom: 1px solid #d6e3f2;
}
.proto-headtitle { display: flex; flex-direction: column; min-width: 0; line-height: 1.25; }
.proto-headtitle .proto-h { font-weight: 600; font-size: .95rem; }
.proto-headtitle .proto-sub {
    font-size: .75rem; color: #6c757d;
    overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}
.proto-headtitle .proto-lock { color: #adb5bd; font-size: .7rem; margin-left: .3rem; }

/* Anweisung und Sammelaktionen teilen sich eine Zeile, direkt ueber der Liste:
   oben lesen was zu tun ist, dann durch den Chat, unten exportieren. */
.proto-toolrow {
    display: flex; align-items: flex-start; gap: .75rem;
    margin: 0 0 .35rem 0; flex: 0 0 auto;
}
.proto-hint { font-size: .78rem; color: #6c757d; margin: 0 auto 0 0; }
/* Sammelaktionen nebeneinander, solange die Breite reicht — und erst wenn es eng
   wird (Handy, iPad hochkant) umbrechen sie sauber untereinander statt zu quetschen. */
.proto-quick {
    display: flex; flex-wrap: wrap; justify-content: flex-end;
    column-gap: .8rem; row-gap: .1rem; flex: 0 1 auto;
}
.proto-quick button {
    background: none; border: 0; padding: 0; line-height: 1.3;
    color: var(--primary, #0f6cbf); text-decoration: underline;
    font-size: .78rem; white-space: nowrap;
}
.proto-quick button[disabled] { color: #ced4da; text-decoration: none; }

/* Zeilenliste. Die Zuschnittleiste ist die erste Spalte. */
/* padding oben/unten: die Griffe ragen ueber die erste/letzte Zeile hinaus und
   wurden sonst vom Scrollrand der Liste abgeschnitten — nicht mehr greifbar. */
.proto-rows {
    list-style: none; margin: 0; padding: .45rem 0;
    flex: 1 1 auto; min-height: 0; overflow-y: auto; user-select: none;
}
.proto-rows li {
    display: flex; align-items: stretch; gap: .5rem;
    border-bottom: 1px solid #f0f0f0; cursor: pointer;
}
.proto-rows li:hover .proto-text { text-decoration: underline dotted #adb5bd; }

.proto-rail { position: relative; flex: 0 0 1.15rem; }
.proto-rail::before {
    content: ''; position: absolute; left: 50%; transform: translateX(-50%);
    top: 0; bottom: 0; width: .3rem; background: #e9ecef; border-radius: .15rem;
}
.proto-in .proto-rail::before { background: #198754; }
.proto-first .proto-rail::before { border-radius: .5rem .5rem .15rem .15rem; }
.proto-last .proto-rail::before { border-radius: .15rem .15rem .5rem .5rem; }

.proto-handle {
    position: absolute; left: 50%; transform: translateX(-50%);
    width: 1.05rem; height: .6rem; border-radius: .3rem;
    background: #198754; box-shadow: 0 0 0 2px #fff;
    cursor: ns-resize; z-index: 2;
}
.proto-handle::after {
    content: ''; position: absolute; left: .22rem; right: .22rem; top: .24rem;
    height: .12rem; background: rgba(255,255,255,.85); border-radius: 1px;
}
.proto-handle-start { top: -.2rem; }
.proto-handle-end { bottom: -.2rem; }
.proto-dragging .proto-rows li { cursor: ns-resize; }

.proto-who {
    flex: 0 0 2.2rem; padding: .32rem 0; font-size: .72rem; color: #6c757d;
    text-transform: uppercase; letter-spacing: .03em;
}
/* Zwei Zeilen statt harter Abschnitt: der freie vertikale Platz geht in
   erkennbaren Text, sonst sieht man von jeder Nachricht nur den Anfang. */
.proto-text {
    flex: 1 1 auto; padding: .32rem .25rem .32rem 0; font-size: .84rem; line-height: 1.35;
    overflow: hidden; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical;
}
.proto-clip { flex: 0 0 auto; padding: .32rem .25rem; color: #6c757d; font-size: .78rem; }
.proto-out { opacity: .35; }
/* Gruen = kommt mit. Deutlicher als das blaue Panelblau und nicht mit den
   Fensterakzenten zu verwechseln. */
.proto-in { background: #e8f6ec; }

.proto-actionbar { display: flex; align-items: center; gap: .5rem; padding: .6rem 0 .1rem; flex: 0 0 auto; }
.proto-actionbar .proto-count { margin-right: auto; font-size: .78rem; color: #6c757d; }
</style>

<script>
(function() {
    var TITLE = 'Aufgabe 3: Hebelgesetz';
    var TOTAL = 41;   // so tut die Karte, als haenge noch mehr Chat dran
    var OFFSET = 29;  // sichtbare Zeile 1 == Nachricht 30 des Chats
    var HEUTE = '01.08.2026';

    var root = document.querySelector('.local-ai-task-guide-aufgabenbot');
    var panel = root.querySelector('[data-region="aufgabenbot-panel"]');
    var body = root.querySelector('.modal-body');
    var footer = root.querySelector('.modal-footer');
    var list = root.querySelector('[data-region="aufgabenbot-messages"]');
    var items = Array.prototype.slice.call(list.querySelectorAll('.aufgabenbot-message'));

    // Panel fest offen, damit man nicht erst klicken muss.
    panel.hidden = false;
    root.querySelector('.aufgabenbot-launcher').style.display = 'none';
    document.body.classList.add('local-ai-task-guide-aufgabenbot-active');
    document.body.classList.add('local-ai-task-guide-aufgabenbot-open');
    document.body.classList.add('local-ai-task-guide-aufgabenbot-window');

    var rows = items.map(function(li) {
        return {
            who: li.classList.contains('aufgabenbot-message-student') ? 'Ich' : 'KI',
            text: li.querySelector('.aufgabenbot-message-text').textContent.trim(),
            clip: !!li.querySelector('.aufgabenbot-message-attachment')
        };
    });

    function el(tag, cls, html) {
        var n = document.createElement(tag);
        if (cls) { n.className = cls; }
        if (html !== undefined) { n.innerHTML = html; }
        return n;
    }

    // ------------------------------------------------------------ Exportbildschirm
    var menu = root.querySelector('.dropdown-menu');
    var entry = el('button', 'dropdown-item',
        '<i class="icon fa fa-file-export" aria-hidden="true"></i>Chat exportieren');
    entry.type = 'button';
    entry.addEventListener('click', openExport);
    menu.appendChild(entry);

    function openExport() {
        // Nichts vorausgewaehlt — die Auswahl soll eine bewusste Handlung sein.
        var state = {from: null, to: null, phase: 'start'};

        panel.classList.add('proto-export');
        footer.style.display = 'none';

        // Der Panelkopf wird zur Herkunftsangabe: Ueberschrift, darunter Aufgabe + Spannweite.
        var headtitle = root.querySelector('.aufgabenbot-header-title');
        headtitle.classList.add('proto-headtitle');
        headtitle.innerHTML = '<span class="proto-h">Chatausschnitt exportieren</span>'
            + '<span class="proto-sub"><span class="proto-origin-meta"></span>'
            + '<i class="fa fa-lock proto-lock" title="Herkunftsangabe ist nicht abwaehlbar"></i></span>';

        var screen = el('div', 'proto-screen');
        screen.innerHTML =
            '<div class="proto-toolrow"><p class="proto-hint"></p>'
            + '<span class="proto-quick">'
            + '<button type="button" data-quick="all">alles auswaehlen</button>'
            + '<button type="button" data-quick="none">nichts auswaehlen</button>'
            + '</span></div>';

        screen.querySelector('.proto-quick').addEventListener('click', function(ev) {
            var b = ev.target.closest('button[data-quick]');
            if (!b) { return; }
            if (b.dataset.quick === 'all') {
                state.from = 0;
                state.to = rows.length - 1;
                state.phase = 'ready';
            } else {
                state.from = state.to = null;
                state.phase = 'start';
            }
            paint();
        });

        var ul = el('ul', 'proto-rows');
        rows.forEach(function(r, i) {
            var li = el('li');
            li.dataset.idx = i;
            li.innerHTML = '<span class="proto-rail"></span>'
                + '<span class="proto-who">' + r.who + '</span>'
                + '<span class="proto-text"></span>'
                + (r.clip ? '<span class="proto-clip"><i class="fa fa-paperclip"></i></span>' : '');
            li.querySelector('.proto-text').textContent = r.text;
            ul.appendChild(li);
        });
        screen.appendChild(ul);

        var bar = el('div', 'proto-actionbar');
        bar.innerHTML = '<span class="proto-count"></span>'
            + '<button type="button" class="btn btn-sm btn-outline-secondary proto-cancel">Zurueck zum Chat</button>'
            + '<button type="button" class="btn btn-sm btn-primary proto-go">Exportieren</button>';
        screen.appendChild(bar);

        body.innerHTML = '';
        body.appendChild(screen);

        bar.querySelector('.proto-cancel').addEventListener('click', function() {
            window.location.reload();
        });
        bar.querySelector('.proto-go').addEventListener('click', function() {
            alert('Weiter zur Portfolio-Zielauswahl mit:\n\n' + metaLine());
        });

        var lis = Array.prototype.slice.call(ul.querySelectorAll('li'));

        function span() { return state.from === null ? 0 : (state.to - state.from + 1); }

        function metaLine() {
            if (state.from === null) { return TITLE + ' · noch nichts ausgewaehlt'; }
            var a = state.from + 1 + OFFSET, b = state.to + 1 + OFFSET;
            var range = (a === b) ? ('Nachricht ' + a) : ('Nachrichten ' + a + '–' + b);
            return TITLE + ' · ' + range + ' von ' + TOTAL + ' · ' + HEUTE;
        }

        function hintText() {
            if (state.phase === 'start') { return 'Erste Nachricht anklicken.'; }
            if (state.phase === 'end') { return 'Jetzt die letzte.'; }
            return 'Griffe ziehen zum Aendern.';
        }

        function paint() {
            lis.forEach(function(li, i) {
                var inRange = state.from !== null && i >= state.from && i <= state.to;
                li.classList.toggle('proto-in', inRange);
                li.classList.toggle('proto-out', state.from !== null && !inRange);
                li.classList.toggle('proto-first', inRange && i === state.from);
                li.classList.toggle('proto-last', inRange && i === state.to);
                var rail = li.querySelector('.proto-rail');
                rail.innerHTML = '';
                if (inRange && i === state.from) {
                    rail.appendChild(el('span', 'proto-handle proto-handle-start'));
                }
                if (inRange && i === state.to) {
                    rail.appendChild(el('span', 'proto-handle proto-handle-end'));
                }
            });
            headtitle.querySelector('.proto-origin-meta').textContent = metaLine();
            screen.querySelector('.proto-hint').textContent = hintText();
            bar.querySelector('.proto-count').textContent = span()
                ? (span() + ' von ' + rows.length + ' angezeigten Nachrichten')
                : 'Nichts ausgewaehlt';
            bar.querySelector('.proto-go').disabled = !span();
            screen.querySelector('[data-quick="all"]').disabled = (span() === rows.length);
            screen.querySelector('[data-quick="none"]').disabled = !span();
        }

        // Klick: setzt Anfang/Ende (Phase) bzw. zieht den naeheren Griff nach.
        ul.addEventListener('click', function(ev) {
            var li = ev.target.closest('li');
            if (!li || dragging) { return; }
            var i = parseInt(li.dataset.idx, 10);
            if (state.phase === 'start') {
                state.from = state.to = i;
                state.phase = 'end';
            } else if (state.phase === 'end') {
                state.from = Math.min(state.from, i);
                state.to = Math.max(state.to, i);
                state.phase = 'ready';
            } else {
                moveNearest(i);
            }
            paint();
        });

        function moveNearest(i) {
            if (i < state.from) { state.from = i; return; }
            if (i > state.to) { state.to = i; return; }
            if ((i - state.from) <= (state.to - i)) { state.from = i; } else { state.to = i; }
        }

        // Griffe ziehen.
        var dragging = null;
        ul.addEventListener('mousedown', function(ev) {
            var h = ev.target.closest('.proto-handle');
            if (!h) { return; }
            dragging = h.classList.contains('proto-handle-start') ? 'from' : 'to';
            document.body.classList.add('proto-dragging');
            ev.preventDefault();
        });
        document.addEventListener('mousemove', function(ev) {
            if (!dragging) { return; }
            var li = ev.target.closest ? ev.target.closest('.proto-rows li') : null;
            if (!li) { return; }
            var i = parseInt(li.dataset.idx, 10);
            if (dragging === 'from') { state.from = Math.min(i, state.to); }
            else { state.to = Math.max(i, state.from); }
            paint();
        });
        document.addEventListener('mouseup', function() {
            if (!dragging) { return; }
            dragging = null;
            document.body.classList.remove('proto-dragging');
            setTimeout(function() { dragging = null; }, 0);
        });

        paint();
    }
})();
</script>

<?php
echo $OUTPUT->footer();
