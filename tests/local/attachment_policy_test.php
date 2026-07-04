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
 * Unit tests for the Upload-Modus attachment policy (Issue #60).
 *
 * Covers the Upload-Modus matrix (off/images/files) and image-for-reply
 * routing previously only reachable through send_message::execute()'s full
 * capability/context/persistence pipeline.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use local_ai_task_guide\aufgabenprofil;
use local_ai_task_guide\message;
use moodle_exception;

defined('MOODLE_INTERNAL') || die();

/**
 * Tests for {@see attachment_policy}.
 *
 * @covers \local_ai_task_guide\local\attachment_policy
 */
final class attachment_policy_test extends \advanced_testcase {

    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * A minimal valid PNG image data URI, usable as a stand-in attachment payload.
     *
     * @return string
     */
    private function image_data_uri(): string {
        return 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR4nGNgAAIAAAUAAen63NgAAAAASUVORK5CYII=';
    }

    /**
     * A minimal PDF data URI, usable as a stand-in attachment payload.
     *
     * @return string
     */
    private function pdf_data_uri(): string {
        return 'data:application/pdf;base64,JVBERi0xLjQK';
    }

    /**
     * Build an in-memory Aufgabenprofil with the given Upload-Modus (not persisted —
     * validate() only reads the property, no DB round-trip needed).
     *
     * @param string $uploadmode One of {@see aufgabenprofil::get_uploadmode_options()}.
     * @return aufgabenprofil
     */
    private function profile_with_uploadmode(string $uploadmode): aufgabenprofil {
        return new aufgabenprofil(0, (object) [
            'cmid' => 1,
            'uploadmode' => $uploadmode,
        ]);
    }

    /**
     * Upload-Modus "off": any attachment is rejected.
     */
    public function test_validate_rejects_any_attachment_when_uploadmode_is_off(): void {
        $profile = $this->profile_with_uploadmode(aufgabenprofil::UPLOADMODE_OFF);

        $this->expectException(moodle_exception::class);
        attachment_policy::validate($this->image_data_uri(), message::ATTACHMENTTYPE_IMAGE, $profile);
    }

    /**
     * Upload-Modus "images": an image attachment is accepted.
     */
    public function test_validate_accepts_image_when_uploadmode_is_images(): void {
        $profile = $this->profile_with_uploadmode(aufgabenprofil::UPLOADMODE_IMAGES);

        attachment_policy::validate($this->image_data_uri(), message::ATTACHMENTTYPE_IMAGE, $profile);
        $this->assertTrue(true);
    }

    /**
     * Upload-Modus "images": a PDF attachment is rejected.
     */
    public function test_validate_rejects_pdf_when_uploadmode_is_images(): void {
        $profile = $this->profile_with_uploadmode(aufgabenprofil::UPLOADMODE_IMAGES);

        $this->expectException(moodle_exception::class);
        attachment_policy::validate($this->pdf_data_uri(), message::ATTACHMENTTYPE_PDF, $profile);
    }

    /**
     * Upload-Modus "files": both images and PDFs are accepted.
     */
    public function test_validate_accepts_image_and_pdf_when_uploadmode_is_files(): void {
        $profile = $this->profile_with_uploadmode(aufgabenprofil::UPLOADMODE_FILES);

        attachment_policy::validate($this->image_data_uri(), message::ATTACHMENTTYPE_IMAGE, $profile);
        attachment_policy::validate($this->pdf_data_uri(), message::ATTACHMENTTYPE_PDF, $profile);
        $this->assertTrue(true);
    }

    /**
     * No attachment at all is always allowed, regardless of Upload-Modus.
     */
    public function test_validate_allows_no_attachment_when_uploadmode_is_off(): void {
        $profile = $this->profile_with_uploadmode(aufgabenprofil::UPLOADMODE_OFF);

        attachment_policy::validate('', '', $profile);
        $this->assertTrue(true);
    }

    /**
     * An unknown attachment type is rejected regardless of Upload-Modus.
     */
    public function test_validate_rejects_unknown_attachmenttype(): void {
        $profile = $this->profile_with_uploadmode(aufgabenprofil::UPLOADMODE_FILES);

        $this->expectException(moodle_exception::class);
        attachment_policy::validate($this->image_data_uri(), 'video', $profile);
    }

    /**
     * A student-supplied attachment takes precedence over an embedded activity image.
     */
    public function test_resolve_image_for_reply_prefers_student_attachment(): void {
        $activitycontext = new activity_context('Titel', 'Beschreibung', [
            activity_context_image::readable('data:image/png;base64,embedded'),
        ]);

        $image = attachment_policy::resolve_image_for_reply($this->image_data_uri(), $activitycontext);

        $this->assertSame($this->image_data_uri(), $image);
    }

    /**
     * Without a student attachment, the first readable embedded image is used.
     */
    public function test_resolve_image_for_reply_falls_back_to_embedded_image(): void {
        $activitycontext = new activity_context('Titel', 'Beschreibung', [
            activity_context_image::unreadable('activitycontext_error_unreadableimage'),
            activity_context_image::readable('data:image/png;base64,embedded'),
        ]);

        $image = attachment_policy::resolve_image_for_reply('', $activitycontext);

        $this->assertSame('data:image/png;base64,embedded', $image);
    }

    /**
     * Without a student attachment or any readable embedded image, null is returned
     * (the `chat` purpose is used instead of `itt`).
     */
    public function test_resolve_image_for_reply_returns_null_when_nothing_available(): void {
        $activitycontext = new activity_context('Titel', 'Beschreibung', []);

        $image = attachment_policy::resolve_image_for_reply('', $activitycontext);

        $this->assertNull($image);
    }
}
