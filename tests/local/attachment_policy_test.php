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
 * Unit tests for the attachment policy (Issue #60, extended by Issue #159).
 *
 * Covers the Upload-Modus matrix (off/images/files), the size and mimetype
 * rules and image-for-reply routing previously only reachable through
 * send_message::execute()'s full capability/context/persistence pipeline.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use local_ai_task_guide\aufgabenprofil;
use local_ai_task_guide\message;
use moodle_exception;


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
     * An image data URI whose decoded payload is about 1.05 MB — over a 1 MB limit,
     * well under the 10 MB default.
     *
     * @return string
     */
    private function oversized_image_data_uri(): string {
        return 'data:image/png;base64,' . str_repeat('A', 1400000);
    }

    /**
     * A data URI carrying foreign (HTML) content, usable to prove mimetype gating.
     *
     * @return string
     */
    private function html_data_uri(): string {
        return 'data:text/html;base64,PGh0bWw+';
    }

    /**
     * A data URI as a declared PDF arrives from the real client: rendered to a JPEG
     * image before sending.
     *
     * @return string
     */
    private function rendered_pdf_data_uri(): string {
        return 'data:image/jpeg;base64,/9j/4AAQSkZJRg==';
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
     * An attachment whose decoded payload exceeds the configured maximum size is
     * rejected with the dedicated too-large error (Issue #159).
     */
    public function test_validate_rejects_oversized_attachment(): void {
        set_config('attachment_maxsize', 1, 'local_ai_task_guide');
        $profile = $this->profile_with_uploadmode(aufgabenprofil::UPLOADMODE_IMAGES);

        $this->expectException(moodle_exception::class);
        $this->expectExceptionMessageMatches(
            '/' . preg_quote(get_string('aufgabenbot_attachment_error_toobig', 'local_ai_task_guide', 1), '/') . '/'
        );
        attachment_policy::validate($this->oversized_image_data_uri(), message::ATTACHMENTTYPE_IMAGE, $profile);
    }

    /**
     * An attachment whose decoded payload is at or below the configured maximum size
     * is accepted (Issue #159) — the limit is inclusive.
     */
    public function test_validate_accepts_attachment_within_size_limit(): void {
        set_config('attachment_maxsize', 10, 'local_ai_task_guide');
        $profile = $this->profile_with_uploadmode(aufgabenprofil::UPLOADMODE_IMAGES);

        attachment_policy::validate($this->oversized_image_data_uri(), message::ATTACHMENTTYPE_IMAGE, $profile);
        $this->assertTrue(true);
    }

    /**
     * The size limit is inclusive and accounts for base64 padding (Issue #159): an
     * attachment of exactly the configured size passes, one decoded byte more is rejected.
     */
    public function test_validate_size_limit_is_inclusive_and_padding_aware(): void {
        set_config('attachment_maxsize', 1, 'local_ai_task_guide');
        $profile = $this->profile_with_uploadmode(aufgabenprofil::UPLOADMODE_IMAGES);

        // 349525 full base64 groups (1048575 decoded bytes) plus 'AA==' (1 byte) — exactly 1 MiB.
        $limitpayload = str_repeat('A', 1398100) . 'AA==';
        attachment_policy::validate('data:image/png;base64,' . $limitpayload, message::ATTACHMENTTYPE_IMAGE, $profile);

        // One decoded byte more ('AAA=' decodes to 2 bytes) exceeds the limit.
        $overpayload = str_repeat('A', 1398100) . 'AAA=';
        $this->expectException(moodle_exception::class);
        $this->expectExceptionMessageMatches(
            '/' . preg_quote(get_string('aufgabenbot_attachment_error_toobig', 'local_ai_task_guide', 1), '/') . '/'
        );
        attachment_policy::validate('data:image/png;base64,' . $overpayload, message::ATTACHMENTTYPE_IMAGE, $profile);
    }

    /**
     * The size rule falls back to the default limit when the admin setting is unset
     * or empty (Issue #159).
     */
    public function test_validate_uses_default_size_limit_when_setting_is_empty(): void {
        set_config('attachment_maxsize', '', 'local_ai_task_guide');
        $profile = $this->profile_with_uploadmode(aufgabenprofil::UPLOADMODE_IMAGES);

        // Roughly 1.05 MB stays well under the 10 MB fallback default.
        attachment_policy::validate($this->oversized_image_data_uri(), message::ATTACHMENTTYPE_IMAGE, $profile);
        $this->assertTrue(true);
    }

    /**
     * The maximum size helper reflects the admin setting, falling back to the
     * default when unset or empty (Issue #159).
     */
    public function test_max_attachment_size_mb_reads_setting_with_fallback(): void {
        set_config('attachment_maxsize', 25, 'local_ai_task_guide');
        $this->assertSame(25, attachment_policy::max_attachment_size_mb());

        set_config('attachment_maxsize', '', 'local_ai_task_guide');
        $this->assertSame(attachment_policy::DEFAULT_MAX_ATTACHMENT_SIZE_MB, attachment_policy::max_attachment_size_mb());

        unset_config('attachment_maxsize', 'local_ai_task_guide');
        $this->assertSame(attachment_policy::DEFAULT_MAX_ATTACHMENT_SIZE_MB, attachment_policy::max_attachment_size_mb());
    }

    /**
     * A declared image whose actual data-URI mimetype is not `image/*` is rejected
     * with the dedicated wrong-mimetype error (Issue #159).
     */
    public function test_validate_rejects_image_declared_with_foreign_mimetype(): void {
        $profile = $this->profile_with_uploadmode(aufgabenprofil::UPLOADMODE_FILES);

        $this->expectException(moodle_exception::class);
        $this->expectExceptionMessageMatches(
            '/' . preg_quote(get_string('aufgabenbot_attachment_error_wrongmimetype', 'local_ai_task_guide'), '/') . '/'
        );
        attachment_policy::validate($this->html_data_uri(), message::ATTACHMENTTYPE_IMAGE, $profile);
    }

    /**
     * A declared PDF whose actual data-URI mimetype is neither `application/pdf` nor
     * a client-side rendered `image/*` is rejected (Issue #159).
     */
    public function test_validate_rejects_pdf_declared_with_foreign_mimetype(): void {
        $profile = $this->profile_with_uploadmode(aufgabenprofil::UPLOADMODE_FILES);

        $this->expectException(moodle_exception::class);
        $this->expectExceptionMessageMatches(
            '/' . preg_quote(get_string('aufgabenbot_attachment_error_wrongmimetype', 'local_ai_task_guide'), '/') . '/'
        );
        attachment_policy::validate($this->html_data_uri(), message::ATTACHMENTTYPE_PDF, $profile);
    }

    /**
     * A declared image whose payload is a real PDF is rejected — the declared type and
     * the actual mimetype must fit together (Issue #159).
     */
    public function test_validate_rejects_image_declared_with_pdf_payload(): void {
        $profile = $this->profile_with_uploadmode(aufgabenprofil::UPLOADMODE_FILES);

        $this->expectException(moodle_exception::class);
        $this->expectExceptionMessageMatches(
            '/' . preg_quote(get_string('aufgabenbot_attachment_error_wrongmimetype', 'local_ai_task_guide'), '/') . '/'
        );
        attachment_policy::validate($this->pdf_data_uri(), message::ATTACHMENTTYPE_IMAGE, $profile);
    }

    /**
     * A declared PDF legitimately arrives as `image/*` when the client renders the
     * single-page PDF to an image before sending (Issue #159) — that shape is accepted.
     */
    public function test_validate_accepts_pdf_declared_with_rendered_image_payload(): void {
        $profile = $this->profile_with_uploadmode(aufgabenprofil::UPLOADMODE_FILES);

        attachment_policy::validate($this->rendered_pdf_data_uri(), message::ATTACHMENTTYPE_PDF, $profile);
        $this->assertTrue(true);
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
