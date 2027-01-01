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
 * Question definition for qtype_sketch.
 *
 * @package    qtype_sketch
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use qtype_sketch\local\model;
use qtype_sketch\local\tools;

/**
 * A sketch question: the response is one validated vector drawing, marked manually.
 *
 * @package    qtype_sketch
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_sketch_question extends question_with_responses {
    /** @var int Drawing width in px. */
    public $canvaswidth = 900;

    /** @var int Drawing height in px. */
    public $canvasheight = 600;

    /** @var string Background template. */
    public $bgtemplate = 'blank';

    /** @var string Comma-separated tools enabled by the teacher. */
    public $enabledtools = '';

    /** @var int Whether to show the previous attempt faintly. */
    public $ghostprevious = 1;

    /**
     * Drawings are marked by hand.
     *
     * @param question_attempt $qa
     * @param string $preferredbehaviour
     * @return question_behaviour
     */
    public function make_behaviour(question_attempt $qa, $preferredbehaviour) {
        return question_engine::make_behaviour('manualgraded', $qa, $preferredbehaviour);
    }

    /**
     * The response is a single JSON value, validated by {@see model} whenever it is read.
     *
     * @return array
     */
    public function get_expected_data() {
        return ['answer' => PARAM_RAW];
    }

    /**
     * The drawing of a response.
     *
     * @param array $response
     * @return model
     */
    public function get_model(array $response): model {
        $answer = isset($response['answer']) ? (string)$response['answer'] : null;
        return model::parse($answer, model::STUDENT_KINDS, tools::read_bytes());
    }

    /**
     * Human-readable summary for reports, for example "Drawing: 12 strokes, 3 shapes, 2 labels".
     *
     * @param array $response
     * @return string|null
     */
    public function summarise_response(array $response) {
        $model = $this->get_model($response);
        if (!$model->has_content()) {
            return null;
        }
        return get_string('summary', 'qtype_sketch', (object)$model->counts());
    }

    /**
     * Turns a response summary back into a response, for quiz generators and Behat.
     *
     * A readable summary cannot be turned back into a drawing, so only a drawing given as JSON is accepted.
     *
     * @param string $summary
     * @return array
     */
    public function un_summarise_response(string $summary) {
        $model = model::parse($summary);
        return $model->has_content() ? ['answer' => $model->to_json()] : [];
    }

    /**
     * There is no automatic correct drawing.
     *
     * @return array|null
     */
    public function get_correct_response() {
        return null;
    }

    /**
     * Complete when something visible was drawn.
     *
     * @param array $response
     * @return bool
     */
    public function is_complete_response(array $response) {
        return $this->get_model($response)->has_content();
    }

    /**
     * Gradable when complete.
     *
     * @param array $response
     * @return bool
     */
    public function is_gradable_response(array $response) {
        return $this->is_complete_response($response);
    }

    /**
     * Message when nothing was drawn.
     *
     * @param array $response
     * @return string
     */
    public function get_validation_error(array $response) {
        return $this->is_complete_response($response) ? '' : get_string('pleasedraw', 'qtype_sketch');
    }

    /**
     * Same drawing, same response.
     *
     * @param array $prevresponse
     * @param array $newresponse
     * @return bool
     */
    public function is_same_response(array $prevresponse, array $newresponse) {
        if ($this->is_too_large($prevresponse, $newresponse)) {
            // The stored drawing stays.
            return true;
        }
        // The page may print a stored drawing differently, for example without a broken shape. That is not a new answer.
        return question_utils::arrays_same_at_key_missing_is_blank($prevresponse, $newresponse, 'answer')
            || $this->get_model($prevresponse)->to_json() === $this->get_model($newresponse)->to_json();
    }

    /**
     * Whether a drawing that was sent just now is over the limit of the administrator.
     *
     * The page refuses it before, so this only concerns requests that were made by hand. Stored drawings pass, also when
     * they are graded again after the limit was lowered. A drawing that was larger before may be changed.
     *
     * @param array $prevresponse
     * @param array $newresponse
     * @return bool
     */
    private function is_too_large(array $prevresponse, array $newresponse): bool {
        $answer = (string)($newresponse['answer'] ?? '');
        if (strlen($answer) > tools::read_bytes()) {
            // Nobody could ever look at it.
            return true;
        }
        if (strlen($answer) <= max(tools::max_bytes(), strlen((string)($prevresponse['answer'] ?? '')))) {
            return false;
        }
        // The app sends answers in a list, a page in single fields.
        $sent = false;
        $request = (array)data_submitted();
        array_walk_recursive($request, static function ($value) use ($answer, &$sent): void {
            $sent = $sent || $value === $answer;
        });
        return $sent;
    }

    /**
     * Background images are part of the question; the model answer only for graders or with "Right answer" shown.
     *
     * @param question_attempt $qa
     * @param question_display_options $options
     * @param string $component
     * @param string $filearea
     * @param array $args
     * @param bool $forcedownload
     * @return bool
     */
    public function check_file_access($qa, $options, $component, $filearea, $args, $forcedownload) {
        if ($component === 'qtype_sketch' && $filearea === 'bgimage') {
            return (int)reset($args) === (int)$this->id;
        }
        if ($component === 'qtype_sketch' && $filearea === 'modelanswer') {
            return (int)reset($args) === (int)$this->id && self::may_see_model($options);
        }
        return parent::check_file_access($qa, $options, $component, $filearea, $args, $forcedownload);
    }

    /**
     * Whether the model answer may be shown with these display options.
     *
     * @param question_display_options $options
     * @return bool
     */
    public static function may_see_model(question_display_options $options): bool {
        // The grading page is EDITABLE only while it is drawn. When its image is loaded, the link to the comment form
        // tells a grader apart, and the behaviour has already hidden the right answer.
        return !empty($options->rightanswer) || (int)$options->manualcomment === question_display_options::EDITABLE
            || !empty($options->manualcommentlink);
    }
}
