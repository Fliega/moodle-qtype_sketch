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

declare(strict_types=1);

namespace qtype_sketch\output;

use qtype_sketch\local\annotations;
use qtype_sketch\local\browser_copies;
use qtype_sketch\local\model;
use qtype_sketch\local\svg_renderer;
use qtype_sketch\local\tools;

/**
 * The drawing widget of one question attempt: attempt, review or grading.
 *
 * The server always paints the complete picture first (background, ghost, student layer, annotation passes), so
 * reviews, PDFs and printouts work without JavaScript. The editor and grading modules then take over the same SVG.
 *
 * @package    qtype_sketch
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sketch_area implements \renderable, \templatable {
    /** @var string[] Tools available while annotating. */
    public const ANNOTATION_TOOLS = ['pen', 'highlighter', 'line', 'arrow', 'rect', 'ellipse', 'text', 'pin', 'object_eraser'];

    /** @var array Icon path data per tool and action, 24 px viewBox. */
    private const ICONS = [
        'pen' => 'M4 20l4.5-1 10-10a2.1 2.1 0 0 0-3-3l-10 10L4 20zM14 7l3 3',
        'highlighter' => 'M9 14l-4 4v2h4l4-4M9 14l7-9 3 3-9 7-1-1zM4 22h16',
        'rubber_eraser' => 'M7 20h10M5 15l9-9 5 5-8 8H8l-3-3a1.4 1.4 0 0 1 0-1z',
        'object_eraser' => 'M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v6M14 11v6',
        'line' => 'M5 19L19 5',
        'arrow' => 'M5 19L19 5M11 5h8v8',
        'rect' => 'M4 6h16v12H4z',
        'ellipse' => 'M12 5c4.4 0 8 3.1 8 7s-3.6 7-8 7-8-3.1-8-7 3.6-7 8-7z',
        'text' => 'M5 6V4h14v2M12 4v16M9 20h6',
        'stamps' => 'M7 5h10L11 12l6 7H7',
        'autobeautify' => 'M5 19L15 9M14 4l1 2 2 1-2 1-1 2-1-2-2-1 2-1zM19 11l.7 1.3L21 13l-1.3.7L19 15l-.7-1.3L17 13l1.3-.7z',
        'grid_snap' => 'M4 4h16v16H4zM4 10h16M4 16h16M10 4v16M16 4v16',
        'pin' => 'M12 21s-6-6.2-6-11a6 6 0 0 1 12 0c0 4.8-6 11-6 11zM12 12.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z',
        'undo' => 'M9 14L4 9l5-5M4 9h10a6 6 0 0 1 0 12h-3',
        'redo' => 'M15 14l5-5-5-5M20 9H10a6 6 0 0 0 0 12h3',
        'zoomin' => 'M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14zM21 21l-5-5M11 8v6M8 11h6',
        'zoomout' => 'M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14zM21 21l-5-5M8 11h6',
        'fullscreen' => 'M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5',
        'pan' => 'M12 3v18M3 12h18M12 3l-3 3M12 3l3 3M12 21l-3-3M12 21l3-3M3 12l3-3M3 12l3 3M21 12l-3-3M21 12l-3 3',
        'fit' => 'M9 4H4v5M15 4h5v5M9 20H4v-5M15 20h5v-5M8 8h8v8H8z',
        'play' => 'M7 5l12 7-12 7z',
        'eye' => 'M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12zM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6z',
        'trash' => 'M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13',
        'plus' => 'M12 5v14M5 12h14',
        'refresh' => 'M20 11a8 8 0 1 0-2.3 5.7M20 4v7h-7',
    ];

    /** @var array Exported context. */
    private array $data;

    /**
     * Builds the widget.
     *
     * @param \question_attempt $qa
     * @param \question_display_options $options
     */
    public function __construct(\question_attempt $qa, \question_display_options $options) {
        global $USER;
        /** @var \qtype_sketch_question $question */
        $question = $qa->get_question();
        $readonly = (bool)$options->readonly;
        $current = $qa->get_last_qt_var('answer');
        $student = $question->get_model(['answer' => $current]);
        $prefix = 'qtype-sketch-' . preg_replace('/[^a-zA-Z0-9]/', '-', $qa->get_qt_field_name('answer'));

        // A first step that already has an answer means "each attempt builds on the last": show it as a ghost.
        $ghost = null;
        if ($question->ghostprevious && $qa->get_num_steps() > 0) {
            $first = $qa->get_step(0)->get_qt_var('answer');
            if ($first !== null) {
                $ghost = $question->get_model(['answer' => $first]);
            }
        }

        $context = $options->context;
        $qaid = (int)($qa->get_database_id() ?? 0);
        $isgrader = $readonly && $qaid && (int)$options->manualcomment === \question_display_options::EDITABLE
            && has_capability('qtype/sketch:annotate', $context) && $qa->get_state()->is_finished();
        $showpasses = $readonly && $qaid && ($isgrader || !empty($options->manualcomment));

        $passes = [];
        if ($showpasses) {
            foreach (annotations::list($qaid) as $row) {
                $passes[] = annotations::export($row, $context);
            }
        }
        $layers = array_map(static fn($p) => ['id' => $p['id'], 'color' => $p['color'],
            'model' => model::parse($p['drawing'], model::ANNOTATION_KINDS, tools::read_bytes())], $passes);

        $bgimage = $this->file_url($qa, $question, 'bgimage');
        $modelurl = ($isgrader || \qtype_sketch_question::may_see_model($options)) ? $this->file_url($qa, $question, 'modelanswer')
            : null;

        $renderer = new svg_renderer((int)$question->canvaswidth, (int)$question->canvasheight, $prefix);
        $svg = $renderer->render([
            'template' => $question->bgtemplate,
            'image' => $bgimage,
            'ghost' => $readonly ? null : $ghost,
            'student' => $student,
            'annotations' => $layers,
            'label' => get_string('drawinglabel', 'qtype_sketch', $qa->get_slot()),
        ]);

        $draftkey = 'qtype_sketch:' . $USER->id . ':' . $qa->get_usage_id() . ':' . $qa->get_slot();
        if (!$readonly && $qaid) {
            browser_copies::remember($draftkey, $qa);
        }

        $toolnames = $readonly ? [] : tools::effective((string)$question->enabledtools);
        $this->data = [
            'uniqid' => $prefix,
            'mode' => $readonly ? ($isgrader ? 'grading' : 'review') : 'attempt',
            'editable' => !$readonly,
            'inputname' => $qa->get_qt_field_name('answer'),
            'answer' => $student->to_json(),
            'width' => (int)$question->canvaswidth,
            'height' => (int)$question->canvasheight,
            'svg' => $svg,
            'tools' => array_values(array_map(fn($t) => $this->tool($t), array_filter(
                $toolnames,
                static fn($t) => !in_array($t, ['autobeautify', 'grid_snap'], true)
            ))),
            'toggles' => array_values(array_map(fn($t) => $this->tool($t), array_filter(
                $toolnames,
                static fn($t) => in_array($t, ['autobeautify', 'grid_snap'], true)
            ))),
            'hastools' => !empty($toolnames),
            'stamps' => array_map(static fn($s) => ['symbol' => $s], in_array('stamps', $toolnames, true) ? tools::stamps() : []),
            'hasstamps' => in_array('stamps', $toolnames, true),
            'ghost' => (!$readonly && $ghost && $ghost->has_content()) ? $ghost->to_json() : '',
            'config' => json_encode([
                'maxbytes' => tools::max_bytes(),
                'maxitems' => model::MAX_ITEMS,
                'draftinterval' => (int)(get_config('qtype_sketch', 'draftinterval') === false ? 2
                    : get_config('qtype_sketch', 'draftinterval')),
                'draftkey' => $draftkey,
                'now' => time(),
                'answertime' => $current === null ? 0 : (int)$qa->get_last_step_with_qt_var('answer')->get_timecreated(),
                'grid' => svg_renderer::GRID,
                'qaid' => $qaid,
                'userid' => (int)$USER->id,
            ]),
            'iconundo' => self::icon('undo'),
            'iconredo' => self::icon('redo'),
            'iconzoomin' => self::icon('zoomin'),
            'iconzoomout' => self::icon('zoomout'),
            'iconfullscreen' => self::icon('fullscreen'),
            'iconpan' => self::icon('pan'),
            'iconfit' => self::icon('fit'),
            'showpasses' => $showpasses,
            'grader' => $isgrader ? [
                'qaid' => $qaid,
                'modelurl' => $modelurl ?? '',
                'hasmodel' => (bool)$modelurl,
                'tools' => array_map(fn($t) => $this->tool($t), self::ANNOTATION_TOOLS),
                'iconplay' => self::icon('play'),
                'iconplus' => self::icon('plus'),
                'iconrefresh' => self::icon('refresh'),
            ] : null,
            'passes' => array_map(fn($p) => $this->pass_context($p), $passes),
            'haspasses' => !empty($passes),
            'passesjson' => json_encode($passes),
            'iconeye' => self::icon('eye'),
            'iconpen' => self::icon('pen'),
            'icontrash' => self::icon('trash'),
        ];
    }

    /**
     * Template data of one pass card.
     *
     * @param array $pass From annotations::export().
     * @return array
     */
    private function pass_context(array $pass): array {
        $pins = model::parse($pass['drawing'], model::ANNOTATION_KINDS, tools::read_bytes())->counts()['pins'];
        return $pass + [
            'time' => $pass['timestr'],
            'hasnotes' => trim($pass['notes']) !== '',
            'pins' => $pins,
            'pinslabel' => get_string($pins === 1 ? 'pinsone' : 'pinsmany', 'qtype_sketch', $pins),
        ];
    }

    /**
     * Template data of one tool button.
     *
     * @param string $tool
     * @return array
     */
    private function tool(string $tool): array {
        return ['name' => $tool, 'label' => get_string('tool_' . $tool, 'qtype_sketch'), 'icon' => self::icon($tool)];
    }

    /**
     * Inline icon. Static markup from {@see self::ICONS}; never contains user data.
     *
     * @param string $name
     * @return string
     */
    public static function icon(string $name): string {
        return '<svg class="qtype-sketch-icon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false">' .
            '<path d="' . (self::ICONS[$name] ?? '') . '" fill="none" stroke="currentColor" stroke-width="1.8" ' .
            'stroke-linecap="round" stroke-linejoin="round"/></svg>';
    }

    /**
     * URL of the first file in a question file area, through the question engine so access is checked.
     *
     * @param \question_attempt $qa
     * @param \qtype_sketch_question $question
     * @param string $area
     * @return string|null
     */
    private function file_url(\question_attempt $qa, \qtype_sketch_question $question, string $area): ?string {
        $files = get_file_storage()->get_area_files(
            $question->contextid,
            'qtype_sketch',
            $area,
            $question->id,
            'filename',
            false
        );
        if (!$files) {
            return null;
        }
        $file = reset($files);
        return \moodle_url::make_pluginfile_url(
            $question->contextid,
            'qtype_sketch',
            $area,
            $qa->get_usage_id() . '/' . $qa->get_slot() . '/' . $question->id,
            $file->get_filepath(),
            $file->get_filename()
        )->out(false);
    }

    /**
     * Template context.
     *
     * @param \renderer_base $output
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        return $this->data;
    }

    /**
     * The mode: attempt, review or grading.
     *
     * @return string
     */
    public function mode(): string {
        return $this->data['mode'];
    }
}
