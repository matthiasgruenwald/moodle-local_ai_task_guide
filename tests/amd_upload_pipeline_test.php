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
 * Contract tests for the upload pipeline as its own AMD module (issue #145,
 * spec #138 Slice F2).
 *
 * The upload pipeline (script loading, PDF-to-JPEG conversion, image
 * compression, data-URI conversion, error class) lives in exactly one AMD
 * module; the mutations module holds only state transitions and consumes the
 * pipeline through that module. The upload behaviour itself is exercised in
 * the browser (Playwright seam, deterministic spec).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide;

/**
 * Structural single-source contract over the AMD sources — the AMD modules
 * themselves are exercised in the browser (Playwright seam), their "exactly
 * one place" property is asserted here (analogous to the structural
 * single-source tests of issues #142/#143/#144).
 *
 * @coversNothing
 */
final class amd_upload_pipeline_test extends \basic_testcase {
    /**
     * Implementation markers of the upload pipeline: script loading and
     * pdf.js rendering, data-URI conversion, image compression/canvas
     * re-encoding and the typed error class.
     */
    private const PIPELINE_MARKERS = [
        'pdfjsLib',
        'new FileReader',
        'createObjectURL',
        '.toBlob(',
        'class UploadError',
    ];

    /**
     * The plugin root directory (the tests/ folder lives directly inside it).
     *
     * @return string the absolute path
     */
    private function plugin_root(): string {
        return dirname(__DIR__);
    }

    /**
     * All AMD source files of the plugin (top level and components/).
     *
     * @return string[] absolute paths
     */
    private function amd_source_files(): array {
        $files = array_merge(
            glob($this->plugin_root() . '/amd/src/*.js'),
            glob($this->plugin_root() . '/amd/src/components/*.js')
        );
        sort($files);
        return $files;
    }

    /**
     * Filter the source files whose content contains the given needle.
     *
     * @param string $needle The substring to look for.
     * @return string[] the matching file paths
     */
    private function files_containing(string $needle): array {
        $matches = [];
        foreach ($this->amd_source_files() as $file) {
            if (strpos(file_get_contents($file), $needle) !== false) {
                $matches[] = $file;
            }
        }
        return $matches;
    }

    /**
     * The upload pipeline module exists and owns the pipeline: the exported
     * entry point plus the module-internal error class and localized error
     * message (issue #166 narrowed the exports to the entry point).
     */
    public function test_the_upload_module_owns_the_pipeline(): void {
        $upload = $this->plugin_root() . '/amd/src/upload.js';
        $this->assertFileExists($upload);
        $source = file_get_contents($upload);

        $this->assertMatchesRegularExpression(
            '/export const processUploadFile\b/',
            $source,
            'upload.js must export processUploadFile'
        );
        $this->assertMatchesRegularExpression('/class UploadError\b/', $source, 'upload.js must hold the UploadError class');
        $this->assertMatchesRegularExpression('/const uploadErrorMessage\b/', $source, 'upload.js must hold uploadErrorMessage');
        $this->assertDoesNotMatchRegularExpression(
            '/export\s+class\s+UploadError\b/',
            $source,
            'The UploadError class must stay module-internal'
        );
        $this->assertDoesNotMatchRegularExpression(
            '/export\s+const\s+uploadErrorMessage\b/',
            $source,
            'uploadErrorMessage must stay module-internal'
        );

        foreach (self::PIPELINE_MARKERS as $marker) {
            $this->assertStringContainsString($marker, $source, "upload.js must contain the pipeline marker '{$marker}'");
        }
    }

    /**
     * The pipeline implementation exists in exactly one AMD source file —
     * no module re-implements script loading, PDF rendering, compression or
     * data-URI conversion.
     */
    public function test_the_pipeline_implementation_lives_in_exactly_one_module(): void {
        $upload = $this->plugin_root() . '/amd/src/upload.js';

        foreach (self::PIPELINE_MARKERS as $marker) {
            $this->assertSame(
                [$upload],
                $this->files_containing($marker),
                "The pipeline marker '{$marker}' must live only in upload.js"
            );
        }
    }

    /**
     * The mutations module holds only state transitions: it consumes the
     * pipeline via the upload module and contains no pipeline implementation
     * or pipeline constant of its own.
     */
    public function test_mutations_hold_only_state_transitions(): void {
        $mutations = file_get_contents($this->plugin_root() . '/amd/src/mutations.js');

        $this->assertStringContainsString(
            "from 'local_ai_task_guide/upload'",
            $mutations,
            'mutations.js must consume the pipeline from the upload module'
        );

        foreach (self::PIPELINE_MARKERS as $marker) {
            $this->assertStringNotContainsString($marker, $mutations, "mutations.js must not contain '{$marker}'");
        }
        foreach (['PDFJS_BASE_PATH', 'MAX_IMAGE_DIMENSION_PX', 'IMAGE_JPEG_QUALITY', 'UPLOAD_ERROR_STRINGKEYS'] as $constant) {
            $this->assertStringNotContainsString($constant, $mutations, "mutations.js must not define {$constant}");
        }
    }
}
