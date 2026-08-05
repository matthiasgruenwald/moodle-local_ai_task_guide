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
 * Exportable template data for the Aufgabenchatbot-Dashboard's Schuelerchats tab.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\output;

use local_ai_task_guide\local\anhangablage;
use local_ai_task_guide\local\schuelerchat_overview;
use local_ai_task_guide\message;
use moodle_url;
use renderable;
use templatable;
use stdClass;

/**
 * dashboard_chats: exportable template data for the Schuelerchats master-detail view.
 *
 * Renders the groups resolved by {@see \local_ai_task_guide\local\schuelerchat_overview}
 * as a sidebar (one entry per student: name, last activity, sent-message count)
 * plus exactly one student's chat in the detail area — text, image and
 * PDF-as-image messages alike (Issue #6 acceptance criterion: "inkl. aller
 * Nachrichtentypen", carried over unchanged).
 *
 * Selection is a `studentid` URL parameter resolved via a server-side reload,
 * deliberately not AMD-JS (ADR 0011): clicking a sidebar entry links to
 * `$baseurl` plus `studentid`, the page reloads, and CSS alone decides — based
 * on whether `studentid` was present in the URL — what a narrow viewport shows
 * (list vs. detail-with-back-button). On a wide viewport both are always shown
 * side by side regardless. When no `studentid` is given, the topmost group
 * (caller-supplied order — {@see \local_ai_task_guide\local\schuelerchat_overview::for_cmid()}
 * sorts by `lastactivity` descending) is auto-selected, so a wide viewport
 * always has something to show in the detail area on first load.
 *
 * Issue #56 adds three sort controls (Vorname/Nachname/letzte Aktivität) above
 * the sidebar: clicking the already-active key reverses its direction,
 * clicking another key switches to it with a sensible default direction
 * (alphabetical asc for names, most-recent-first desc for last activity).
 * `$sortby`/`$sortdir` are carried in `$baseurl` (see {@see dashboard.php}) so
 * every link generated here — sort controls, student selection, back link —
 * preserves the active sort across the server reload a click causes.
 *
 * Issue #136: bot messages are exported through {@see message::format_for_display()}
 * (the same formatting path as the Aufgabenchat widget) so the dashboard shows
 * styled text instead of raw Markdown/HTML; student messages stay raw text,
 * escaped by the template on output.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dashboard_chats implements renderable, templatable {
    /**
     * Create the exportable.
     *
     * @param stdClass[] $groups Schuelerchat groups, see {@see schuelerchat_overview::for_cmid()},
     *                           already sorted by `$sortby`/`$sortdir`.
     * @param int|null $selectedstudentid The `studentid` URL parameter, or null if absent.
     * @param moodle_url $baseurl The Schuelerchats tab's base URL (carries `cmid`, `tab`, and the
     *                            active `sortby`/`sortdir` so selection/back links preserve the
     *                            active sort across a reload), used to build per-student selection
     *                            links and the back link. Sort control links override `sortby`/
     *                            `sortdir` on top of this.
     * @param \context $context The activity's Moodle context (drives {@see message::format_for_display()}
     *                          for bot messages, Issue #136).
     * @param string $sortby The active `schuelerchat_overview::SORTBY_*` sort key.
     * @param string $sortdir The active `schuelerchat_overview::SORTDIR_*` sort direction.
     */
    public function __construct(
        /** @var stdClass[] The Schuelerchat groups to display. */
        private readonly array $groups,
        /** @var int|null The `studentid` URL parameter, or null if absent. */
        private readonly ?int $selectedstudentid,
        /** @var moodle_url The Schuelerchats tab's base URL. */
        private readonly moodle_url $baseurl,
        /** @var \context The activity's Moodle context for bot-message display formatting. */
        private readonly \context $context,
        /** @var string The active sort key. */
        private readonly string $sortby = schuelerchat_overview::SORTBY_LASTACTIVITY,
        /** @var string The active sort direction. */
        private readonly string $sortdir = schuelerchat_overview::SORTDIR_DESC
    ) {
    }

    #[\Override]
    public function export_for_template(\renderer_base $output): stdClass {
        $data = new stdClass();
        $data->hasgroups = !empty($this->groups);
        $data->emptylabel = get_string('dashboard_chats_empty', 'local_ai_task_guide');
        $data->noselectionlabel = get_string('dashboard_chats_noselection', 'local_ai_task_guide');

        $studentidexplicit = $this->selectedstudentid !== null;
        $selectedgroup = $this->resolve_selected_group();

        $data->sortcontrols = [
            $this->export_sort_control(schuelerchat_overview::SORTBY_FIRSTNAME, 'dashboard_chats_sortby_firstname'),
            $this->export_sort_control(schuelerchat_overview::SORTBY_LASTNAME, 'dashboard_chats_sortby_lastname'),
            $this->export_sort_control(schuelerchat_overview::SORTBY_LASTACTIVITY, 'dashboard_chats_sortby_lastactivity'),
        ];
        $data->students = array_map(
            fn(stdClass $group) => $this->export_sidebar_entry($group, $selectedgroup),
            $this->groups
        );
        $data->hasselection = $selectedgroup !== null;
        $data->studentidexplicit = $studentidexplicit;
        $data->selectedgroup = $selectedgroup === null ? null : $this->export_selected_group($selectedgroup);

        return $data;
    }

    /**
     * Export one sort control (Issue #56): a link toggling/switching to the
     * given sort key, plus the indicator state the template needs to highlight
     * the active key and its direction.
     *
     * Clicking the already-active key's link reverses the current direction;
     * clicking any other key's link switches to that key using its sensible
     * default direction ({@see schuelerchat_overview::default_sortdir_for()}).
     *
     * @param string $sortby One of the `schuelerchat_overview::SORTBY_*` constants.
     * @param string $labelstring The language string key for this control's label.
     * @return stdClass `{label, url, isactive, isascending}`
     */
    private function export_sort_control(string $sortby, string $labelstring): stdClass {
        $isactive = $sortby === $this->sortby;
        $nextdir = $isactive
            ? $this->opposite_direction($this->sortdir)
            : schuelerchat_overview::default_sortdir_for($sortby);

        $data = new stdClass();
        $data->label = get_string($labelstring, 'local_ai_task_guide');
        $data->url = (new moodle_url($this->baseurl, ['sortby' => $sortby, 'sortdir' => $nextdir]))->out(false);
        $data->isactive = $isactive;
        $data->isascending = $isactive && $this->sortdir === schuelerchat_overview::SORTDIR_ASC;

        return $data;
    }

    /**
     * The direction opposite to the given one.
     *
     * @param string $sortdir One of the `schuelerchat_overview::SORTDIR_*` constants.
     * @return string The opposite direction.
     */
    private function opposite_direction(string $sortdir): string {
        return $sortdir === schuelerchat_overview::SORTDIR_ASC
            ? schuelerchat_overview::SORTDIR_DESC
            : schuelerchat_overview::SORTDIR_ASC;
    }

    /**
     * Resolve which group is selected: the explicit `studentid` if it matches
     * one of the groups, the topmost group if no `studentid` was given, or null
     * (no groups at all, or a `studentid` that matches nothing — e.g. a stale
     * link to a student no longer in the overview).
     *
     * @return stdClass|null
     */
    private function resolve_selected_group(): ?stdClass {
        if ($this->selectedstudentid === null) {
            return $this->groups[0] ?? null;
        }

        foreach ($this->groups as $group) {
            if ((int) $group->user->id === $this->selectedstudentid) {
                return $group;
            }
        }

        return null;
    }

    /**
     * Export one sidebar entry.
     *
     * @param stdClass $group `{user, conversation, messages, lastactivity, studentmessagecount}`.
     * @param stdClass|null $selectedgroup The currently selected group, if any.
     * @return stdClass
     */
    private function export_sidebar_entry(stdClass $group, ?stdClass $selectedgroup): stdClass {
        $data = new stdClass();
        $data->firstname = $group->user->firstname;
        $data->lastname = $group->user->lastname;
        $data->lastactivity = userdate($group->lastactivity);
        $data->studentmessagecount = $group->studentmessagecount;
        $data->selecturl = (new moodle_url($this->baseurl, ['studentid' => $group->user->id]))->out(false);
        $data->isselected = $selectedgroup !== null && (int) $selectedgroup->user->id === (int) $group->user->id;

        return $data;
    }

    /**
     * Export the selected group's detail data.
     *
     * The "KI-Antwort ausgeblieben" note (issue #169) is derived on read from the
     * chronological message list — no stored flag — and handed to each message
     * export alongside the message itself.
     *
     * @param stdClass $group `{user, conversation, messages, lastactivity, studentmessagecount}`.
     * @return stdClass
     */
    private function export_selected_group(stdClass $group): stdClass {
        $data = new stdClass();
        $data->studentname = fullname($group->user);
        $data->messagecount = get_string('dashboard_chats_messagecount', 'local_ai_task_guide', count($group->messages));

        $messages = array_values($group->messages);
        $data->messages = array_map(
            fn(message $message, bool $orphaned) => $this->export_message($message, $orphaned),
            $messages,
            message::orphaned_flags($messages)
        );

        $data->backurl = $this->baseurl->out(false);

        return $data;
    }

    /**
     * Export a single message, including its attachment if present.
     *
     * Bot messages are pre-formatted display HTML via {@see message::format_for_display()}
     * (exported as `formattedtext`, rendered unescaped — same path as the Aufgabenchat
     * widget, Issue #136); student messages stay raw text (`text`, escaped by the
     * template on output). An orphaned student message — no bot reply follows it —
     * additionally carries the localized "KI-Antwort ausgeblieben" note (issue #169).
     *
     * @param message $message The message to export.
     * @param bool $orphaned Whether the message is an orphaned student message ({@see message::orphaned_flags()}).
     * @return stdClass The exported message.
     */
    private function export_message(message $message, bool $orphaned): stdClass {
        $isbot = $message->get('sender') === message::SENDER_BOT;

        $data = new stdClass();
        $data->isbot = $isbot;
        $data->senderlabel = $isbot
            ? get_string('aufgabenbot_turnlabel_bot', 'local_ai_task_guide')
            : get_string('aufgabenbot_turnlabel_student', 'local_ai_task_guide');
        if ($isbot) {
            $data->formattedtext = message::format_for_display((string) $message->get('message'), $this->context);
        } else {
            $data->text = (string) $message->get('message');
        }
        if ($orphaned) {
            $data->orphanednote = get_string('aufgabenbot_orphanednote', 'local_ai_task_guide');
        }

        $attachmenttype = (string) $message->get('attachmenttype');
        $data->hasattachment = $attachmenttype !== '';
        if ($data->hasattachment) {
            $data->attachment = anhangablage::data_uri_for_message($message);
            $data->attachmentlabel = $attachmenttype === message::ATTACHMENTTYPE_PDF
                ? get_string('aufgabenbot_attachment_label_pdf', 'local_ai_task_guide')
                : get_string('aufgabenbot_attachment_label_image', 'local_ai_task_guide');
        }

        return $data;
    }
}
