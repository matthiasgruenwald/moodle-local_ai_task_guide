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
 * Unit tests for the Plenumsphase lock state on {@see aufgabenprofil}.
 *
 * Covers issue #7 acceptance criteria: Lehrkraft kann sperren/entsperren,
 * optionale automatische Entsperrung nach konfigurierbarer Minutenzahl mit
 * jederzeit moeglicher manueller Entsperrung vorher, und zuverlaessiges
 * Greifen der Auto-Entsperrung nach Ablauf (lazy check on every read, see
 * is_locked()).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide;

defined('MOODLE_INTERNAL') || die();

/**
 * Tests for the Plenumsphase lock state machine on {@see aufgabenprofil}.
 *
 * @covers \local_ai_task_guide\aufgabenprofil
 */
final class plenumsphase_test extends \advanced_testcase {

    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Build and persist a minimal active profile for the given cmid.
     *
     * @param int $cmid
     * @return aufgabenprofil
     */
    private function active_profile(int $cmid): aufgabenprofil {
        $profile = new aufgabenprofil(0, (object) [
            'cmid' => $cmid,
            'title' => 'Testaufgabe',
            'prompt' => 'Hilf den Schuelern bei der Aufgabe.',
            'status' => aufgabenprofil::STATUS_ACTIVE,
        ]);
        $profile->save();

        return $profile;
    }

    /**
     * A freshly created Aufgabenprofil is not locked.
     */
    public function test_new_profile_is_not_locked(): void {
        $profile = $this->active_profile(101);

        $this->assertFalse($profile->is_locked());
        $this->assertSame(0, (int) $profile->get('lockeduntil'));
    }

    /**
     * Locking without a duration locks indefinitely (no auto-unlock).
     */
    public function test_lock_without_duration_locks_indefinitely(): void {
        $profile = $this->active_profile(102);

        $profile->lock();

        $this->assertTrue($profile->is_locked());
        $this->assertSame(0, (int) $profile->get('lockeduntil'));

        // Persisted, not just in-memory.
        $reloaded = new aufgabenprofil($profile->get('id'));
        $this->assertTrue($reloaded->is_locked());
    }

    /**
     * Locking with a duration stores an expiry timestamp in the future.
     */
    public function test_lock_with_duration_stores_expiry_timestamp(): void {
        $profile = $this->active_profile(103);

        $before = time();
        $profile->lock(15);
        $after = time();

        $this->assertTrue($profile->is_locked());
        $lockeduntil = (int) $profile->get('lockeduntil');
        $this->assertGreaterThanOrEqual($before + 15 * 60, $lockeduntil);
        $this->assertLessThanOrEqual($after + 15 * 60, $lockeduntil);
    }

    /**
     * Manual unlock works at any time, even before an auto-unlock would trigger.
     */
    public function test_unlock_clears_lock_state_and_expiry(): void {
        $profile = $this->active_profile(104);
        $profile->lock(30);

        $profile->unlock();

        $this->assertFalse($profile->is_locked());
        $this->assertSame(0, (int) $profile->get('lockeduntil'));

        $reloaded = new aufgabenprofil($profile->get('id'));
        $this->assertFalse($reloaded->is_locked());
    }

    /**
     * Re-locking replaces a previous lock's expiry (e.g. extending the duration).
     */
    public function test_relocking_replaces_previous_expiry(): void {
        $profile = $this->active_profile(105);
        $profile->lock(5);
        $firstexpiry = (int) $profile->get('lockeduntil');

        $profile->lock(60);
        $secondexpiry = (int) $profile->get('lockeduntil');

        $this->assertGreaterThan($firstexpiry, $secondexpiry);
    }

    /**
     * Auto-unlock is lazily evaluated: once the configured expiry lies in the
     * past, is_locked() reports unlocked and persists the cleared state — so
     * the next check (and every subsequent one) is reliably correct without
     * needing a background process.
     */
    public function test_is_locked_lazily_auto_unlocks_after_expiry(): void {
        $profile = $this->active_profile(106);
        $profile->lock(10);

        // Simulate "10 minutes have passed" by rewriting the expiry into the past.
        $profile->set('lockeduntil', time() - 1);
        $profile->save();

        $this->assertFalse($profile->is_locked());
        $this->assertSame(0, (int) $profile->get('lockeduntil'));

        // The auto-unlock was persisted, not just observed in-memory.
        $reloaded = new aufgabenprofil($profile->get('id'));
        $this->assertFalse($reloaded->is_locked());
        $this->assertSame(0, (int) $reloaded->get('lockeduntil'));
    }

    /**
     * A lock with no expiry (unbegrenzt) never auto-unlocks on its own.
     */
    public function test_unbounded_lock_does_not_auto_unlock(): void {
        $profile = $this->active_profile(107);
        $profile->lock();

        $this->assertTrue($profile->is_locked());
        $this->assertTrue($profile->is_locked());
    }
}
