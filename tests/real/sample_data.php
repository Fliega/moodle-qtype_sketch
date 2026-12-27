<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Questions and answers for the trial with realistic data.
 *
 * @package    qtype_sketch
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/question/type/sketch/tests/helper.php');

/**
 * Questions and answers for the trial with realistic data.
 *
 * @package    qtype_sketch
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_sketch_sample_data extends qtype_sketch_test_helper {
    /**
     * Form data of the questions: circuit, large plan with images, small drawing with signs, few tools.
     *
     * @return stdClass[]
     */
    public function forms(): array {
        $forms = [];
        $settings = [
            [],
            ['name' => 'Site plan', 'canvaswidth' => 2400, 'canvasheight' => 1600, 'bgtemplate' => 'lined'],
            ['name' => 'Ages A & B: p<0.05', 'canvaswidth' => 400, 'canvasheight' => 300, 'bgtemplate' => 'blank'],
            ['name' => 'Free fall', 'bgtemplate' => 'dotgrid', 'ghostprevious' => 0,
                'tools' => ['pen' => 1, 'line' => 1, 'text' => 1, 'object_eraser' => 1]],
        ];
        foreach ($settings as $fields) {
            $form = $this->get_sketch_question_form_data_plain();
            foreach ($fields as $field => $value) {
                $form->$field = $value;
            }
            $form->bgimage = $form->modelanswer = file_get_unused_draft_itemid();
            if ($form->canvaswidth === 2400) {
                $form->bgimage = $this->image('ground.png', 'Ground');
                $form->modelanswer = $this->image('solution.png', 'Solution');
            }
            $forms[] = $form;
        }
        return $forms;
    }

    /**
     * A picture in a draft area.
     *
     * @param string $name File name.
     * @param string $text Text in the picture.
     * @return int Draft item id.
     */
    protected function image(string $name, string $text): int {
        global $USER;
        $image = imagecreatetruecolor(1200, 800);
        imagefill($image, 0, 0, imagecolorallocate($image, 235, 240, 230));
        imagestring($image, 5, 40, 40, $text, imagecolorallocate($image, 0, 0, 0));
        imagerectangle($image, 200, 200, 900, 600, imagecolorallocate($image, 120, 120, 120));
        ob_start();
        imagepng($image);
        $draftid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => context_user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftid,
            'filepath' => '/',
            'filename' => $name,
        ], ob_get_clean());
        return $draftid;
    }

    /**
     * Drawing of a student for one question.
     *
     * @param int $number Number of the student.
     * @param int $slot Number of the question.
     * @return string[]
     */
    public function answer(int $number, int $slot): array {
        $kind = ($number * 7 + $slot * 3) % 20;
        if ($kind < 2) {
            return [];
        }
        if ($kind < 6) {
            return ['answer' => self::DRAWING];
        }
        // Usually 20 to 90 strokes. One of twenty is a dense drawing of about 400 KB.
        return ['answer' => $this->drawing($kind === 19 ? 900 : 20 + $kind * 4, $kind === 19 ? 32 : 12)];
    }

    /**
     * A drawing with strokes, shapes, labels and rubber.
     *
     * @param int $strokes Number of strokes.
     * @param int $points Points of each stroke.
     * @return string
     */
    public function drawing(int $strokes, int $points): string {
        $items = [];
        for ($i = 0; $i < $strokes; $i++) {
            [$x, $y] = [20 + $i * 37 % 330, 20 + $i * 53 % 250];
            $item = ['id' => 's' . base_convert((string)$i, 10, 36), 't' => 1798000000000 + $i * 900];
            $path = "M$x $y";
            for ($j = 1; $j < $points; $j++) {
                $path .= 'L' . round($x + $j * 1.7, 1) . ' ' . round($y + 9 * sin($j / 2 + $i), 1);
            }
            $items[] = $item + match ($i % 12) {
                3 => ['k' => 'line', 'x1' => $x, 'y1' => $y, 'x2' => $x + 60.5, 'y2' => $y + 20, 'c' => '#b91c1c', 'sw' => 4],
                5 => ['k' => 'text', 'x' => $x, 'y' => $y, 's' => 'n<30 & 李 Ω', 'fs' => 18, 'c' => '#1d4ed8'],
                7 => ['k' => 'erase', 'd' => $path, 'sw' => 12],
                9 => ['k' => 'hl', 'd' => $path, 'c' => '#ca8a04', 'sw' => 16],
                11 => ['k' => 'arrow', 'x1' => $x, 'y1' => $y, 'x2' => $x + 40, 'y2' => $y, 'c' => '#15803d', 'sw' => 2],
                default => ['k' => 'ink', 'd' => $path . 'Z', 'c' => '#1d4ed8'],
            };
        }
        return json_encode(['v' => 1, 'items' => $items], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Marks of a teacher on a drawing.
     *
     * @return string
     */
    public function annotation(): string {
        return '{"v":1,"items":[{"id":"p1","k":"pin","t":1,"x":120,"y":90,"n":1},{"id":"p2","k":"pin","t":2,"x":300,"y":200,"n":2},'
            . '{"id":"e1","k":"ellipse","t":3,"cx":200,"cy":150,"rx":60,"ry":30,"c":"#d93025","sw":4}]}';
    }
}
