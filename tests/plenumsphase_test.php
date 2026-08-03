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
 * Greifen der Auto-Entsperrung nach Ablauf — is_locked() ist ein pures
 * Lese-Praedikat (issue #140), das Persistieren abgelaufener Sperren ist die
 * explizite Operation sweep_expired_lock() in den Schreibpfaden.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide;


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
     * Locking with a duration stores an expiry timestamp derived deterministically
     * from the injected clock (issue #147): exactly clock + minutes, no wall-clock
     * reading.
     */
    public function test_lock_with_duration_stores_expiry_timestamp(): void {
        $clock = $this->mock_clock_with_frozen();
        $profile = $this->active_profile(103);

        $profile->lock(15);

        $this->assertTrue($profile->is_locked());
        $this->assertSame($clock->time() + 15 * MINSECS, (int) $profile->get('lockeduntil'));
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
     * Auto-unlock is evaluated by the pure read predicate (issue #140): once the
     * injected clock passes the configured expiry, is_locked() reports unlocked —
     * but it must NOT persist anything, so repeated reads are side-effect free.
     * The elapsed time is simulated deterministically on the injected clock
     * (issue #147), not by rewriting the stored expiry.
     */
    public function test_is_locked_reports_unlocked_after_expiry_without_persisting(): void {
        $clock = $this->mock_clock_with_frozen();
        $profile = $this->active_profile(106);
        $profile->lock(10);

        // Simulate "10 minutes have passed" by bumping the injected clock.
        $clock->bump(10 * MINSECS + 1);

        $this->assertFalse($profile->is_locked());
        $this->assertFalse($profile->is_locked());

        // Pure read: the stored lock state must remain untouched.
        $reloaded = new aufgabenprofil($profile->get('id'));
        $this->assertTrue((bool) $reloaded->get('locked'));
        $this->assertGreaterThan(0, (int) $reloaded->get('lockeduntil'));
    }

    /**
     * The auto-unlock boundary is deterministic on the injected clock (issue #147):
     * one second before the expiry the lock still holds, at the expiry it falls.
     */
    public function test_lock_expiry_boundary_follows_the_injected_clock(): void {
        $clock = $this->mock_clock_with_frozen();
        $profile = $this->active_profile(111);
        $profile->lock(10);

        $clock->set_to((int) $profile->get('lockeduntil') - 1);
        $this->assertTrue($profile->is_locked());

        $clock->bump(1);
        $this->assertFalse($profile->is_locked());
    }

    /**
     * The explicit clean-up operation (issue #140) persists the auto-unlock once
     * the injected clock passes the configured expiry — this is what the write
     * paths call so the Datenbestand stays consistent without a background process.
     */
    public function test_sweep_expired_lock_persists_unlock_after_expiry(): void {
        $clock = $this->mock_clock_with_frozen();
        $profile = $this->active_profile(107);
        $profile->lock(10);

        // Simulate "10 minutes have passed" by bumping the injected clock.
        $clock->bump(10 * MINSECS + 1);

        $profile->sweep_expired_lock();

        $this->assertFalse($profile->is_locked());
        $this->assertSame(0, (int) $profile->get('lockeduntil'));

        // The auto-unlock was persisted, not just observed in-memory.
        $reloaded = new aufgabenprofil($profile->get('id'));
        $this->assertFalse($reloaded->is_locked());
        $this->assertSame(0, (int) $reloaded->get('lockeduntil'));
    }

    /**
     * The sweep is a no-op while a lock is still effective: an unbounded lock and
     * a timed lock before its expiry both survive the clean-up untouched.
     */
    public function test_sweep_expired_lock_leaves_effective_locks_untouched(): void {
        $unbounded = $this->active_profile(108);
        $unbounded->lock();

        $unbounded->sweep_expired_lock();

        $this->assertTrue($unbounded->is_locked());
        $this->assertTrue((bool) (new aufgabenprofil($unbounded->get('id')))->get('locked'));

        $timed = $this->active_profile(109);
        $timed->lock(30);
        $lockeduntil = (int) $timed->get('lockeduntil');

        $timed->sweep_expired_lock();

        $this->assertTrue($timed->is_locked());
        $this->assertSame($lockeduntil, (int) (new aufgabenprofil($timed->get('id')))->get('lockeduntil'));
    }

    /**
     * A lock with no expiry (unbegrenzt) never auto-unlocks on its own.
     */
    public function test_unbounded_lock_does_not_auto_unlock(): void {
        $profile = $this->active_profile(110);
        $profile->lock();

        $this->assertTrue($profile->is_locked());
        $this->assertTrue($profile->is_locked());
    }

    /**
     * The lock expiry reads the injected Moodle clock (issue #147): the profile
     * carries the clock DI seam and no bare wall-clock time() call remains.
     */
    public function test_lock_expiry_reads_the_injected_moodle_clock(): void {
        global $CFG;

        $content = file_get_contents($CFG->dirroot . '/local/ai_task_guide/classes/aufgabenprofil.php');

        $this->assertStringContainsString('\core\di::get(\core\clock::class)', $content);
        $this->assertDoesNotMatchRegularExpression(
            '/(?<![->\w])time\(\)/',
            $content,
            'aufgabenprofil.php must not call the wall-clock time() directly'
        );
    }
}
