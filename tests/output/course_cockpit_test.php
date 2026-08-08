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
 * Unit tests for the course cockpit's exported template data.
 *
 * Covers issue #8's "kursweite Übersicht über alle unterstützten Aktivitäten
 * und deren Profilstatus" — the renderable must export the correct status
 * labels, edit URLs (only for manageprofile holders), and the hasitems flag.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\output;

use local_ai_task_guide\aufgabenprofil;


/**
 * Tests for {@see course_cockpit}.
 *
 * @covers \local_ai_task_guide\output\course_cockpit
 */
final class course_cockpit_test extends \advanced_testcase {
    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Build a minimal item array entry.
     *
     * @param int $cmid Course module id.
     * @param string|null $profilestatus null = no profile, 'draft', 'active'
     * @param bool $visible Activity visibility flag.
     * @return array
     */
    private function make_item(int $cmid, ?string $profilestatus, bool $visible = true): array {
        return [
            'cmid' => $cmid,
            'name' => 'Aktivität ' . $cmid,
            'modname' => 'page',
            'profilestatus' => $profilestatus,
            'visible' => $visible,
        ];
    }

    /**
     * When no items exist the exported data carries hasitems=false and the
     * empty label so the template can show the "no supported activities" notice
     * instead of an empty table — the handoff specifies no unsupported types
     * should be shown at all.
     */
    public function test_export_sets_hasitems_false_when_items_is_empty(): void {
        global $PAGE;

        $cockpit = new course_cockpit(1, [], false);
        $data = $cockpit->export_for_template($PAGE->get_renderer('core'));

        $this->assertFalse($data->hasitems);
        $this->assertNotSame('', $data->emptylabel);
        $this->assertSame([], $data->items);
    }

    /**
     * A non-empty items list sets hasitems=true so the template renders the table.
     */
    public function test_export_sets_hasitems_true_when_items_present(): void {
        global $PAGE;

        $cockpit = new course_cockpit(1, [$this->make_item(7, null)], false);
        $data = $cockpit->export_for_template($PAGE->get_renderer('core'));

        $this->assertTrue($data->hasitems);
        $this->assertCount(1, $data->items);
    }

    /**
     * An item with profilestatus=null exports isnoprofile=true and the localized
     * "no profile" label — the template uses these to show the secondary badge.
     */
    public function test_export_item_with_no_profile_exports_correct_status(): void {
        global $PAGE;

        $cockpit = new course_cockpit(1, [$this->make_item(7, null)], false);
        $data = $cockpit->export_for_template($PAGE->get_renderer('core'));

        $item = $data->items[0];
        $this->assertTrue($item->isnoprofile);
        $this->assertFalse($item->isdraft);
        $this->assertFalse($item->isactive);
        $this->assertSame(get_string('cockpit_status_noprofile', 'local_ai_task_guide'), $item->statuslabel);
    }

    /**
     * An item with profilestatus='draft' exports isdraft=true and the localized
     * draft label — the template shows the warning badge.
     */
    public function test_export_item_with_draft_profile_exports_correct_status(): void {
        global $PAGE;

        $cockpit = new course_cockpit(1, [$this->make_item(7, aufgabenprofil::STATUS_DRAFT)], false);
        $data = $cockpit->export_for_template($PAGE->get_renderer('core'));

        $item = $data->items[0];
        $this->assertFalse($item->isnoprofile);
        $this->assertTrue($item->isdraft);
        $this->assertFalse($item->isactive);
        $this->assertSame(get_string('profile_status_draft', 'local_ai_task_guide'), $item->statuslabel);
    }

    /**
     * An item with profilestatus='active' exports isactive=true and the localized
     * active label — the template shows the success badge.
     */
    public function test_export_item_with_active_profile_exports_correct_status(): void {
        global $PAGE;

        $cockpit = new course_cockpit(1, [$this->make_item(7, aufgabenprofil::STATUS_ACTIVE)], false);
        $data = $cockpit->export_for_template($PAGE->get_renderer('core'));

        $item = $data->items[0];
        $this->assertFalse($item->isnoprofile);
        $this->assertFalse($item->isdraft);
        $this->assertTrue($item->isactive);
        $this->assertSame(get_string('profile_status_active', 'local_ai_task_guide'), $item->statuslabel);
    }

    /**
     * When canmanageprofile=true every exported item carries an editurl pointing
     * to manage_profile.php?cmid=... so the teacher can jump directly to the editor.
     * The handoff specifies "derselbe Editor wie auf der Aktivitätsseite" — no second
     * config model, just a link.
     */
    public function test_export_items_carry_edit_url_when_can_manage_profile(): void {
        global $PAGE;

        $cockpit = new course_cockpit(1, [$this->make_item(7, null)], true);
        $data = $cockpit->export_for_template($PAGE->get_renderer('core'));

        $this->assertTrue($data->canmanageprofile);
        $item = $data->items[0];
        $this->assertNotEmpty($item->editurl);
        $this->assertStringContainsString('manage_profile.php', $item->editurl);
        $this->assertStringContainsString('cmid=7', $item->editurl);
    }

    /**
     * When canmanageprofile=false the exported items must NOT carry an editurl so
     * the template never renders an edit link for non-editing teachers.
     */
    public function test_export_items_have_no_edit_url_when_cannot_manage_profile(): void {
        global $PAGE;

        $cockpit = new course_cockpit(1, [$this->make_item(7, null)], false);
        $data = $cockpit->export_for_template($PAGE->get_renderer('core'));

        $this->assertFalse($data->canmanageprofile);
        $item = $data->items[0];
        $this->assertFalse(isset($item->editurl));
    }

    /**
     * The exported data includes the courseid so the template can build any
     * course-level links it needs.
     */
    public function test_export_carries_courseid(): void {
        global $PAGE;

        $cockpit = new course_cockpit(42, [], false);
        $data = $cockpit->export_for_template($PAGE->get_renderer('core'));

        $this->assertSame(42, $data->courseid);
    }

    /**
     * The rendered template must show the edit link's label text, not just an
     * empty anchor — issue #19 UAT Phase 7 found the "Aktionen" column rendered
     * with an empty `<a href="...manage_profile.php?cmid=...">` because the
     * template referenced `{{../editlabel}}`, which does not resolve to the
     * root context from inside the `{{#canmanageprofile}}` boolean section.
     */
    public function test_rendered_template_shows_edit_label_text_when_can_manage_profile(): void {
        global $PAGE;

        $renderer = $PAGE->get_renderer('local_ai_task_guide');
        $html = $renderer->render_course_cockpit(1, [$this->make_item(7, null)], true);

        $editlabel = get_string('cockpit_editprofile', 'local_ai_task_guide');
        $this->assertStringContainsString($editlabel, $html);
        $this->assertMatchesRegularExpression(
            '/<a href="[^"]*manage_profile\.php\?cmid=7"[^>]*>\s*' . preg_quote($editlabel, '/') . '\s*<\/a>/',
            $html
        );
    }

    /**
     * Status badges must use BS5 text-bg-* classes, not BS4 badge-* classes.
     */
    public function test_rendered_template_uses_bs5_badge_classes(): void {
        global $PAGE;

        $renderer = $PAGE->get_renderer('local_ai_task_guide');
        $items = [
            $this->make_item(1, null),
            $this->make_item(2, aufgabenprofil::STATUS_DRAFT),
            $this->make_item(3, aufgabenprofil::STATUS_ACTIVE),
        ];
        $html = $renderer->render_course_cockpit(1, $items, false);

        $this->assertStringNotContainsString('badge-secondary', $html);
        $this->assertStringNotContainsString('badge-warning', $html);
        $this->assertStringNotContainsString('badge-success', $html);
        $this->assertStringContainsString('text-bg-secondary', $html);
        $this->assertStringContainsString('text-bg-warning', $html);
        $this->assertStringContainsString('text-bg-success', $html);
    }

    /**
     * All three status levels can appear in a single export — multi-activity
     * courses will have a mix of no-profile, draft, and active items.
     */
    public function test_export_handles_mixed_status_items(): void {
        global $PAGE;

        $items = [
            $this->make_item(1, null),
            $this->make_item(2, aufgabenprofil::STATUS_DRAFT),
            $this->make_item(3, aufgabenprofil::STATUS_ACTIVE),
        ];
        $cockpit = new course_cockpit(1, $items, true);
        $data = $cockpit->export_for_template($PAGE->get_renderer('core'));

        $this->assertCount(3, $data->items);
        $this->assertTrue($data->items[0]->isnoprofile);
        $this->assertTrue($data->items[1]->isdraft);
        $this->assertTrue($data->items[2]->isactive);
    }

    /**
     * An active profile on a hidden activity exports ishidden=true and a
     * localized hidden label so the template can show the info badge.
     */
    public function test_export_item_active_and_hidden_exports_ishidden_true(): void {
        global $PAGE;

        $cockpit = new course_cockpit(1, [$this->make_item(7, aufgabenprofil::STATUS_ACTIVE, false)], false);
        $data = $cockpit->export_for_template($PAGE->get_renderer('core'));

        $item = $data->items[0];
        $this->assertTrue($item->isactive);
        $this->assertTrue($item->ishidden);
        $this->assertSame(get_string('cockpit_status_hidden', 'local_ai_task_guide'), $item->hiddenlabel);
    }

    /**
     * A visible active activity must NOT carry the hidden badge.
     */
    public function test_export_item_active_and_visible_exports_ishidden_false(): void {
        global $PAGE;

        $cockpit = new course_cockpit(1, [$this->make_item(7, aufgabenprofil::STATUS_ACTIVE, true)], false);
        $data = $cockpit->export_for_template($PAGE->get_renderer('core'));

        $this->assertFalse($data->items[0]->ishidden);
    }

    /**
     * A hidden draft activity must NOT carry the hidden badge — the hint is
     * only relevant when the bot is already active.
     */
    public function test_export_item_draft_and_hidden_exports_ishidden_false(): void {
        global $PAGE;

        $cockpit = new course_cockpit(1, [$this->make_item(7, aufgabenprofil::STATUS_DRAFT, false)], false);
        $data = $cockpit->export_for_template($PAGE->get_renderer('core'));

        $this->assertFalse($data->items[0]->ishidden);
    }

    /**
     * The rendered template shows the hidden badge for a hidden active activity.
     */
    public function test_rendered_template_shows_hidden_badge_for_hidden_active_activity(): void {
        global $PAGE;

        $renderer = $PAGE->get_renderer('local_ai_task_guide');
        $html = $renderer->render_course_cockpit(1, [$this->make_item(7, aufgabenprofil::STATUS_ACTIVE, false)], false);

        $this->assertStringContainsString(get_string('cockpit_status_hidden', 'local_ai_task_guide'), $html);
        $this->assertStringContainsString('text-bg-info', $html);
    }
}
