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
 * Unit tests for the Aufgabenprofil state machine and persistent CRUD.
 *
 * Covers the acceptance criterion "Zustandswechsel sind unit-getestet: kein
 * Profil -> draft -> active -> Aktivierung ohne Prompt blockiert -> active ->
 * draft behaelt Daten" from issue #2.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide;


/**
 * Tests for {@see aufgabenprofil}.
 *
 * @covers \local_ai_task_guide\aufgabenprofil
 */
final class aufgabenprofil_test extends \advanced_testcase {
    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Build a minimal valid draft record for the given cmid.
     *
     * @param int $cmid
     * @param array $overrides Additional/overriding property values.
     * @return \stdClass
     */
    private function draft_record(int $cmid, array $overrides = []): \stdClass {
        $record = (object) array_merge([
            'cmid' => $cmid,
            'title' => 'Testaufgabe',
        ], $overrides);

        return $record;
    }

    /**
     * No Aufgabenprofil exists yet for an activity that was never configured.
     */
    public function test_no_profile_exists_for_unconfigured_activity(): void {
        $this->assertNull(aufgabenprofil::get_for_cmid(123));
    }

    /**
     * Saving a brand new profile defaults to draft and may be incomplete (no prompt).
     */
    public function test_new_profile_defaults_to_draft_and_may_be_incomplete(): void {
        $profile = new aufgabenprofil(0, $this->draft_record(101));
        $profile->save();

        $this->assertTrue($profile->get('id') > 0);
        $this->assertSame(aufgabenprofil::STATUS_DRAFT, $profile->get('status'));
        $this->assertFalse($profile->is_active());
        $this->assertSame('', $profile->get('prompt'));

        $reloaded = new aufgabenprofil($profile->get('id'));
        $this->assertSame(aufgabenprofil::STATUS_DRAFT, $reloaded->get('status'));
        $this->assertSame('Testaufgabe', $reloaded->get('title'));
    }

    /**
     * A draft can be edited repeatedly while remaining a draft (PRD story 16).
     */
    public function test_draft_can_be_saved_and_edited_repeatedly(): void {
        $profile = new aufgabenprofil(0, $this->draft_record(102));
        $profile->save();

        $profile->set('title', 'Neuer Titel');
        $profile->set('opener', 'Hallo, lass uns starten!');
        $profile->save();

        $reloaded = new aufgabenprofil($profile->get('id'));
        $this->assertSame(aufgabenprofil::STATUS_DRAFT, $reloaded->get('status'));
        $this->assertSame('Neuer Titel', $reloaded->get('title'));
        $this->assertSame('Hallo, lass uns starten!', $reloaded->get('opener'));
    }

    /**
     * The Zusammenfassungs-Schwerpunkt persists like `opener`: optional, defaults
     * to empty, has no effect on activation (Issue #62 acceptance criterion).
     */
    public function test_summaryfocus_persists_and_defaults_empty_without_affecting_activation(): void {
        $profile = new aufgabenprofil(0, $this->draft_record(109, [
            'prompt' => 'Erklaere Bruchrechnen.',
        ]));
        $profile->save();

        $this->assertSame('', $profile->get('summaryfocus'));
        $this->assertTrue($profile->can_activate());

        $profile->set('summaryfocus', 'Schüleräußerungen stärker gewichten');
        $profile->save();
        $profile->activate();

        $reloaded = new aufgabenprofil($profile->get('id'));
        $this->assertSame('Schüleräußerungen stärker gewichten', $reloaded->get('summaryfocus'));
        $this->assertTrue($reloaded->is_active());
    }

    /**
     * Activation without an Aufgabenprompt is blocked with a clear error (PRD story 17).
     */
    public function test_activation_without_prompt_is_blocked(): void {
        $profile = new aufgabenprofil(0, $this->draft_record(103));
        $profile->save();

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error_activatewithoutprompt', 'local_ai_task_guide'));
        $profile->activate();
    }

    /**
     * Activation without an Aufgabenprompt does not change the persisted status.
     */
    public function test_activation_without_prompt_does_not_change_persisted_status(): void {
        $profile = new aufgabenprofil(0, $this->draft_record(104));
        $profile->save();

        try {
            $profile->activate();
        } catch (\moodle_exception $e) {
            // Expected — assert the persisted state was not changed.
            $this->assertNotEmpty($e->getMessage());
        }

        $reloaded = new aufgabenprofil($profile->get('id'));
        $this->assertSame(aufgabenprofil::STATUS_DRAFT, $reloaded->get('status'));
    }

    /**
     * Directly persisting status=active with an empty prompt is rejected by validation
     * (defence in depth — the rule must hold regardless of how status is set).
     */
    public function test_persisting_active_status_without_prompt_is_rejected_by_validation(): void {
        $this->expectException(\core\invalid_persistent_exception::class);

        $profile = new aufgabenprofil(0, $this->draft_record(105, [
            'status' => aufgabenprofil::STATUS_ACTIVE,
            'prompt' => '',
        ]));
        $profile->save();
    }

    /**
     * A profile with a non-empty Aufgabenprompt can be activated, even if other
     * context is incomplete (PRD story 17 / acceptance criterion).
     */
    public function test_profile_with_prompt_can_be_activated(): void {
        $profile = new aufgabenprofil(0, $this->draft_record(106, [
            'prompt' => 'Du bist ein freundlicher Mathe-Tutor fuer Bruchrechnung.',
        ]));
        $profile->save();

        $profile->activate();

        $this->assertSame(aufgabenprofil::STATUS_ACTIVE, $profile->get('status'));
        $this->assertTrue($profile->is_active());

        $reloaded = new aufgabenprofil($profile->get('id'));
        $this->assertTrue($reloaded->is_active());
    }

    /**
     * Returning an active profile to draft hides/stops the bot but keeps all data
     * (PRD story 18, CONTEXT.md "Profilstatus").
     */
    public function test_deactivating_active_profile_returns_to_draft_and_keeps_data(): void {
        $profile = new aufgabenprofil(0, $this->draft_record(107, [
            'prompt' => 'Erklaere Photosynthese kindgerecht.',
            'opener' => 'Worum geht es in deiner Aufgabe?',
            'icon' => 'leaf',
        ]));
        $profile->save();
        $profile->activate();
        $this->assertTrue($profile->is_active());

        $profile->deactivate();

        $this->assertSame(aufgabenprofil::STATUS_DRAFT, $profile->get('status'));
        $this->assertFalse($profile->is_active());

        // Profile data (prompt, opener, icon, ...) must remain untouched.
        $reloaded = new aufgabenprofil($profile->get('id'));
        $this->assertSame(aufgabenprofil::STATUS_DRAFT, $reloaded->get('status'));
        $this->assertSame('Erklaere Photosynthese kindgerecht.', $reloaded->get('prompt'));
        $this->assertSame('Worum geht es in deiner Aufgabe?', $reloaded->get('opener'));
        $this->assertSame('leaf', $reloaded->get('icon'));
    }

    /**
     * A deactivated profile can be activated again once a prompt exists, completing
     * the full lifecycle described in the issue's acceptance criterion.
     */
    public function test_full_lifecycle_no_profile_draft_active_blocked_active_draft(): void {
        $cmid = 108;

        // State: no profile.
        $this->assertNull(aufgabenprofil::get_for_cmid($cmid));

        // State: draft (incomplete, no prompt yet).
        $profile = new aufgabenprofil(0, $this->draft_record($cmid));
        $profile->save();
        $this->assertSame(aufgabenprofil::STATUS_DRAFT, $profile->get('status'));

        // Activation blocked without prompt.
        try {
            $profile->activate();
            $this->fail('Activation without Aufgabenprompt should have thrown.');
        } catch (\moodle_exception $e) {
            $this->assertNotEmpty($e->getMessage());
            $this->assertSame(aufgabenprofil::STATUS_DRAFT, $profile->get('status'));
        }

        // Add prompt -> draft -> active.
        $profile->set('prompt', 'Begleite die Lernenden bei der Textanalyse.');
        $profile->save();
        $profile->activate();
        $this->assertTrue($profile->is_active());

        // State transition: active -> draft, data retained.
        $profile->deactivate();
        $this->assertFalse($profile->is_active());
        $this->assertSame('Begleite die Lernenden bei der Textanalyse.', $profile->get('prompt'));

        // Resolvable again via get_for_cmid.
        $resolved = aufgabenprofil::get_for_cmid($cmid);
        $this->assertNotNull($resolved);
        $this->assertSame($profile->get('id'), $resolved->get('id'));
    }

    /**
     * The Upload-Modus must be one of the three documented values.
     */
    public function test_invalid_uploadmode_is_rejected(): void {
        $this->expectException(\core\invalid_persistent_exception::class);

        $profile = new aufgabenprofil(0, $this->draft_record(109, ['uploadmode' => 'everything']));
        $profile->save();
    }

    /**
     * Each of the documented Upload-Modus values is accepted.
     *
     * @dataProvider uploadmode_provider
     * @param string $uploadmode
     */
    public function test_valid_uploadmode_values_are_accepted(string $uploadmode): void {
        $profile = new aufgabenprofil(0, $this->draft_record(110 + crc32($uploadmode) % 100, [
            'uploadmode' => $uploadmode,
        ]));
        $profile->save();

        $this->assertSame($uploadmode, $profile->get('uploadmode'));
    }

    /**
     * Data provider for valid Upload-Modus values.
     *
     * @return array
     */
    public static function uploadmode_provider(): array {
        return [
            'off' => [aufgabenprofil::UPLOADMODE_OFF],
            'images' => [aufgabenprofil::UPLOADMODE_IMAGES],
            'files' => [aufgabenprofil::UPLOADMODE_FILES],
        ];
    }

    /**
     * Math-Modus is stored as a boolean switch.
     */
    public function test_mathmode_is_stored_as_boolean(): void {
        $profile = new aufgabenprofil(0, $this->draft_record(120, ['mathmode' => true]));
        $profile->save();

        $reloaded = new aufgabenprofil($profile->get('id'));
        $this->assertTrue((bool) $reloaded->get('mathmode'));

        $reloaded->set('mathmode', false);
        $reloaded->save();

        $reloadedagain = new aufgabenprofil($profile->get('id'));
        $this->assertFalse((bool) $reloadedagain->get('mathmode'));
    }

    /**
     * An invalid (non-positive) cmid is rejected — every Aufgabenprofil belongs to
     * exactly one course module (CONTEXT.md "Aufgabenprofil": "eigenstaendiges Profil
     * pro Aktivitaet").
     */
    public function test_profile_requires_a_valid_cmid(): void {
        $this->expectException(\core\invalid_persistent_exception::class);

        $profile = new aufgabenprofil(0, $this->draft_record(0));
        $profile->save();
    }

    /**
     * can_activate() reflects whether the Aufgabenprompt is non-empty — used to
     * disable the "Aktivieren" button before the user even submits (issue #28,
     * acceptance criterion "Aktivieren-Button ist ausgegraut/nicht klickbar, wenn
     * kein Aufgabenprompt vorhanden ist").
     */
    public function test_can_activate_reflects_prompt_content(): void {
        $profile = new aufgabenprofil(0, $this->draft_record(130));
        $profile->save();
        $this->assertFalse($profile->can_activate());

        $profile->set('prompt', '   ');
        $this->assertFalse($profile->can_activate());

        $profile->set('prompt', 'Erklaere Bruchrechnen.');
        $this->assertTrue($profile->can_activate());
    }

    /**
     * get_for_cmid() resolves the profile that belongs to a course module.
     */
    public function test_get_for_cmid_resolves_the_matching_profile(): void {
        $profilea = new aufgabenprofil(0, $this->draft_record(201));
        $profilea->save();
        $profileb = new aufgabenprofil(0, $this->draft_record(202));
        $profileb->save();

        $resolved = aufgabenprofil::get_for_cmid(202);

        $this->assertNotNull($resolved);
        $this->assertSame($profileb->get('id'), $resolved->get('id'));
    }
}
