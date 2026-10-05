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
 * Marketplace release hygiene tests (Issue #203): export exclusions,
 * uninstallation clean-up and language pack completeness/cleanliness.
 * Bundled in one file since their assertions belong together.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide;

/**
 * Tests for the plugin's `.gitattributes` export-ignore list, `db/uninstall.php`
 * and the two language packs.
 *
 * @coversNothing
 */
final class release_hygiene_test extends \advanced_testcase {
    /**
     * The plugin root directory (the tests/ folder lives directly inside it).
     *
     * @return string the absolute path
     */
    private function plugin_root(): string {
        return dirname(__DIR__);
    }

    /**
     * Whether a path is marked export-ignore by the current `.gitattributes`.
     *
     * `git check-attr` reads `.gitattributes` from the working tree by default
     * (unlike `git archive`, which needs `--worktree-attributes` for that), so
     * this holds against uncommitted changes too. `-c safe.directory=*` avoids
     * the "dubious ownership" guard in the CI/dev container's git installation.
     *
     * @param string $path Path relative to the plugin root.
     * @return bool Whether `export-ignore` is set for the path.
     */
    private function is_export_ignored(string $path): bool {
        $root = escapeshellarg($this->plugin_root());
        $escapedpath = escapeshellarg($path);
        $output = [];
        exec(
            "cd {$root} && git -c safe.directory='*' check-attr export-ignore -- {$escapedpath} 2>&1",
            $output
        );

        return isset($output[0]) && str_contains($output[0], 'export-ignore: set');
    }

    /**
     * The release archive export (`git archive`) excludes the agent workbench
     * and CI/deploy scaffolding: documentation, agent configuration, CI
     * configuration, Playwright material, the deploy script and the work
     * instruction files.
     */
    public function test_export_ignore_excludes_agent_workbench(): void {
        $excluded = [
            'docs/marketplace-release-requirements.md',
            'docs/agents/reports/ci_log.txt',
            '.claude/settings.json',
            '.github/workflows/ci.yml',
            'tests/playwright/playwright.config.ts',
            'deploy.sh',
            'CLAUDE.md',
            'AGENTS.md',
        ];

        foreach ($excluded as $path) {
            $this->assertTrue($this->is_export_ignored($path), "{$path} must be export-ignored");
        }
    }

    /**
     * The PHPUnit test directory is explicitly NOT excluded from the release
     * archive — it belongs to a Moodle plugin. Only the Playwright material
     * inside tests/ is excluded (covered by the previous test).
     */
    public function test_export_ignore_keeps_the_phpunit_tests(): void {
        $included = [
            'tests/lib_test.php',
            'tests/local/hook_callbacks_test.php',
            'tests/external/send_message_test.php',
            'classes/aufgabenprofil.php',
            'version.php',
            'lang/en/local_ai_task_guide.php',
        ];

        foreach ($included as $path) {
            $this->assertFalse($this->is_export_ignored($path), "{$path} must not be export-ignored");
        }
    }

    /**
     * Uninstalling the plugin removes its settings from the config table —
     * Moodle drops the plugin's own data tables automatically, but leaves
     * plugin config behind unless db/uninstall.php cleans it up.
     */
    public function test_uninstall_removes_plugin_settings(): void {
        $this->resetAfterTest();

        global $CFG;
        require_once($CFG->dirroot . '/local/ai_task_guide/db/uninstall.php');

        set_config('daily_limit', '25', 'local_ai_task_guide');
        $this->assertNotFalse(get_config('local_ai_task_guide', 'daily_limit'));

        xmldb_local_ai_task_guide_uninstall();

        $this->assertFalse(get_config('local_ai_task_guide', 'daily_limit'));
    }

    /**
     * Load a language pack's $string array in isolation.
     *
     * @param string $lang Language directory name ('en' or 'de').
     * @return array<string, string> The $string array defined by the file.
     */
    private function load_lang_strings(string $lang): array {
        $string = [];
        include($this->plugin_root() . "/lang/{$lang}/local_ai_task_guide.php");

        return $string;
    }

    /**
     * Every language key defined in one package exists in the other —
     * lang/en is the template for all translations.
     */
    public function test_every_lang_key_exists_in_both_packages(): void {
        $en = array_keys($this->load_lang_strings('en'));
        $de = array_keys($this->load_lang_strings('de'));

        $missingde = array_diff($en, $de);
        $missingen = array_diff($de, $en);

        $this->assertSame([], $missingde, 'Keys missing in lang/de: ' . implode(', ', $missingde));
        $this->assertSame([], $missingen, 'Keys missing in lang/en: ' . implode(', ', $missingen));
    }

    /**
     * The privacy metadata describing the file subsystem usage (attachments)
     * exists in the German language pack — it was missing, leaving a gap in
     * the German privacy disclosure.
     */
    public function test_german_privacy_metadata_covers_core_files(): void {
        $de = $this->load_lang_strings('de');

        $this->assertArrayHasKey('privacy:metadata:core_files', $de);
        $this->assertNotSame('', trim($de['privacy:metadata:core_files']));
    }

    /**
     * The English language pack no longer mixes German everyday words into
     * English sentences. Domain proper nouns without a sensible translation
     * (Aufgabenbot, Aufgabenprofil, Plenumsphase, Schülerchat(s), Aufgabenprompt,
     * Aufgabenchat, Unterrichts-Zusammenfassung, Upload-Modus as a compound noun
     * seeded from GLOSSARY.md's glossary) are allowed to remain.
     */
    public function test_english_strings_do_not_mix_in_german_everyday_words(): void {
        $en = $this->load_lang_strings('en');

        // Allow the established domain proper nouns (GLOSSARY.md glossary) as
        // substrings before scanning for everyday German words.
        $domainterms = [
            'Aufgabenbot', 'Aufgabenchat', 'Aufgabenprofil', 'Aufgabenprompt',
            'Aufgabenhilfe', 'Plenumsphase', 'Schülerchat', 'Zusammenfassung',
            'Profilstatus', // Still used in code comments/GLOSSARY.md, not in lang/en anymore.
        ];

        // Everyday German words that must not appear in an English sentence
        // (word-boundary match; case-sensitive so cognates like "Status" or
        // shared nouns are not falsely flagged).
        $germaneverydaywords = [
            'nicht', 'kein', 'keine', 'keinen', 'und', 'oder', 'für', 'mit',
            'wird', 'werden', 'kann', 'können', 'muss', 'müssen', 'ist', 'sind',
            'Modus', 'Einstellung', 'Datei', 'Nachricht', 'Fehler',
        ];

        foreach ($en as $key => $value) {
            $stripped = str_replace($domainterms, '', $value);
            foreach ($germaneverydaywords as $word) {
                $this->assertDoesNotMatchRegularExpression(
                    '/\b' . preg_quote($word, '/') . '\b/u',
                    $stripped,
                    "lang/en key '{$key}' must not contain the German word '{$word}': {$value}"
                );
            }
        }
    }
}
