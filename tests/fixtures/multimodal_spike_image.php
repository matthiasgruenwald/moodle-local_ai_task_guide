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

namespace local_ai_task_guide\fixtures;

/**
 * Generates an artificial test image whose only readable content is a unique secret word.
 *
 * Used by the multimodal image-request spike (issue #1) to causally prove that a model's
 * answer is based on the image content: the secret word is burned into the pixels via GD,
 * it does not exist anywhere in the prompt text, so the model can only "know" it by reading
 * the image. A control run of the same prompt without the image must not be able to produce it.
 *
 * Reused here (Issue #4) as the fixture-image generator for the embedded-image extraction
 * tests, exactly as anticipated in the #4 issue comment ("Erkenntnisse aus Spike #1",
 * point 5: "Für #4 könnte dieselbe Infrastruktur ... wiederverwendet werden, statt echte
 * Bilddateien als Fixtures zu pflegen") — copied verbatim from `feat/issue-1-multimodal-spike`
 * so this branch is independently testable; identical on merge, no conflict expected.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class multimodal_spike_image {

    /** @var int width of the generated PNG in pixels */
    private const WIDTH = 400;

    /** @var int height of the generated PNG in pixels */
    private const HEIGHT = 200;

    /**
     * Renders a PNG image showing "Das Loesungswort ist:" and the secret word below it,
     * in large black-on-white text.
     *
     * Uses GD's built-in bitmap font (no TTF dependency, no extra fonts to install) so this
     * runs in any standard PHP/Moodle environment. That font only renders ASCII reliably,
     * hence "Loesungswort" instead of "Lösungswort" - irrelevant for the proof, since the
     * model only needs to read the secret word itself, not the German label around it.
     *
     * @param string $secretword the unique word to burn into the image, e.g. "BANANE"
     * @return string raw PNG binary data
     */
    public static function render_png(string $secretword): string {
        $image = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        $white = imagecolorallocate($image, 255, 255, 255);
        $black = imagecolorallocate($image, 0, 0, 0);
        imagefilledrectangle($image, 0, 0, self::WIDTH, self::HEIGHT, $white);

        $line1 = 'Das Loesungswort ist:';
        $line2 = $secretword;

        // Built-in font 5 is GD's largest bitmap font (about 9x15px per character).
        $font = 5;
        $charwidth = imagefontwidth($font);
        self::draw_centered_line($image, $font, $line1, $charwidth, 60, $black);
        self::draw_centered_line($image, $font, $line2, $charwidth, 110, $black);

        ob_start();
        imagepng($image);
        $pngdata = ob_get_clean();
        imagedestroy($image);

        return $pngdata;
    }

    /**
     * Draws a single line of text horizontally centered at the given vertical position.
     *
     * @param \GdImage $image the GD image resource to draw onto
     * @param int $font the GD built-in font identifier
     * @param string $text the text to draw
     * @param int $charwidth width of a single character in the given font, in pixels
     * @param int $y vertical position (top) of the text line, in pixels
     * @param int $color the GD color identifier to draw with
     */
    private static function draw_centered_line(
        \GdImage $image,
        int $font,
        string $text,
        int $charwidth,
        int $y,
        int $color
    ): void {
        $textwidth = $charwidth * strlen($text);
        $x = intdiv(self::WIDTH - $textwidth, 2);
        imagestring($image, $font, max($x, 0), $y, $text, $color);
    }

    /**
     * Renders the test image and wraps it as a base64 data URI as expected by the
     * `itt` (image-to-text) purpose option `image` of `local_ai_manager` (see
     * `\aitool_chatgpt\connector::get_prompt_data()`, which forwards `options['image']`
     * verbatim into an OpenAI-compatible `image_url.url` content block).
     *
     * @param string $secretword the unique word to burn into the image, e.g. "BANANE"
     * @return string a `data:image/png;base64,...` URI containing the rendered image
     */
    public static function render_data_uri(string $secretword): string {
        $pngdata = self::render_png($secretword);
        return 'data:image/png;base64,' . base64_encode($pngdata);
    }
}
