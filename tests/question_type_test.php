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

namespace qtype_sketch;

use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/question/type/sketch/tests/helper.php');
require_once($CFG->dirroot . '/question/format/xml/format.php');

#[CoversClass(\qtype_sketch::class)]
/**
 * Tests for saving, loading, exporting and importing sketch questions.
 *
 * @package    qtype_sketch
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_sketch
 */
final class question_type_test extends \advanced_testcase {
    /**
     * Creates a question through the generator.
     *
     * @param array $overrides
     * @return \stdClass
     */
    private function create(array $overrides = []): \stdClass {
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        return $generator->create_question('sketch', 'plain', ['category' => $category->id] + $overrides);
    }

    /**
     * Options are saved and loaded; manual grading.
     */
    public function test_save_and_load(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $question = $this->create(['canvaswidth' => 5000, 'bgtemplate' => 'dotgrid']);
        $loaded = \question_bank::load_question_data($question->id);
        $this->assertSame(4000, (int)$loaded->options->canvaswidth);
        $this->assertSame('dotgrid', $loaded->options->bgtemplate);
        $this->assertTrue(\question_bank::get_qtype('sketch')->is_manual_graded());
        $definition = \question_bank::load_question($question->id);
        $this->assertSame(600, $definition->canvasheight);
    }

    /**
     * Tools hidden by the site keep the teacher's earlier choice.
     */
    public function test_hidden_tools_are_preserved(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $question = $this->create();
        set_config('sitetools', 'pen,text', 'qtype_sketch');
        $form = (new \qtype_sketch_test_helper())->get_sketch_question_form_data_plain();
        $form->id = $question->id;
        $form->context = \context::instance_by_id(
            $DB->get_field('question_categories', 'contextid', ['id' => $question->category], MUST_EXIST)
        );
        $form->tools = ['pen' => 1, 'text' => 0];
        \question_bank::get_qtype('sketch')->save_question_options($form);
        $tools = explode(',', $DB->get_field('qtype_sketch_options', 'enabledtools', ['questionid' => $question->id]));
        $this->assertContains('pen', $tools);
        $this->assertNotContains('text', $tools);
        $this->assertContains('highlighter', $tools);
        $this->assertSame(['pen'], \qtype_sketch\local\tools::effective(implode(',', $tools)));
    }

    /**
     * The choice also survives in a new version of the question, which the editing form makes.
     */
    public function test_hidden_tools_in_a_new_version(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $question = $this->create();
        $DB->set_field('qtype_sketch_options', 'enabledtools', 'pen,text', ['questionid' => $question->id]);
        set_config('sitetools', 'pen,text', 'qtype_sketch');
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $tools = ['pen' => 1, 'text' => 1] + array_fill_keys(\qtype_sketch\local\tools::ALL, 0);
        $version = $generator->update_question($question, null, ['tools' => $tools]);
        $this->assertNotEquals($question->id, $version->id);
        $this->assertSame(
            'pen,text',
            $DB->get_field('qtype_sketch_options', 'enabledtools', ['questionid' => $version->id])
        );
    }

    /**
     * Moodle XML round trip.
     */
    public function test_xml_round_trip(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $question = $this->create(['canvasheight' => 750]);
        $data = \question_bank::load_question_data($question->id);
        $format = new \qformat_xml();
        $xml = $format->writequestion($data);
        $this->assertStringContainsString('<canvasheight>750</canvasheight>', $xml);
        [$parsed] = $format->readquestions(['<quiz>' . $xml . '</quiz>']);
        $this->assertSame('sketch', $parsed->qtype);
        $this->assertSame(750, $parsed->canvasheight);
        $this->assertSame($data->options->enabledtools, $parsed->enabledtools);
    }

    /**
     * A file with questions arrives in another course with its images, and settings that do not exist get a usable value.
     */
    public function test_import_into_another_course(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $question = $this->create(['name' => 'Ages A & B', 'canvaswidth' => 1200]);
        $contextid = $DB->get_field_sql('SELECT c.contextid FROM {question_categories} c
            JOIN {question_bank_entries} e ON e.questioncategoryid = c.id
            JOIN {question_versions} v ON v.questionbankentryid = e.id WHERE v.questionid = ?', [$question->id]);
        foreach (\qtype_sketch::FILEAREAS as $area) {
            get_file_storage()->create_file_from_string(['contextid' => $contextid, 'component' => 'qtype_sketch',
                'filearea' => $area, 'itemid' => $question->id, 'filepath' => '/', 'filename' => 'plan & "p".png'], "image $area");
        }
        $xml = (new \qformat_xml())->writequestion(\question_bank::load_question_data($question->id));
        $xml = str_replace(
            ['<canvasheight>600', '<bgtemplate>grid', '<enabledtools>pen,'],
            ['<canvasheight>999999', '<bgtemplate>' . str_repeat('x', 50), '<enabledtools>laser,pen,'],
            $xml
        );

        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        $context = \context_module::instance($quiz->cmid);
        $category = $this->getDataGenerator()->get_plugin_generator('core_question')
            ->create_question_category(['contextid' => $context->id]);
        $file = make_request_directory() . '/questions.xml';
        file_put_contents($file, '<?xml version="1.0" encoding="UTF-8"?><quiz>' . $xml . '</quiz>');
        $format = new \qformat_xml();
        $format->setCategory($category);
        $format->setContexts([$context]);
        $format->setCourse($course);
        $format->setFilename($file);
        $format->setMatchgrades('error');
        $format->setCatfromfile(false);
        $format->setContextfromfile(false);
        $format->setStoponerror(true);
        ob_start();
        $done = $format->importpreprocess() && $format->importprocess();
        $output = ob_get_clean();
        $this->assertTrue($done, $output);

        $newid = (int)$DB->get_field_sql('SELECT MAX(id) FROM {question}');
        $copy = \question_bank::load_question($newid);
        $this->assertSame([1200, 4000, 'blank'], [$copy->canvaswidth, $copy->canvasheight, $copy->bgtemplate]);
        $this->assertSame(implode(',', \qtype_sketch\local\tools::ALL), $copy->enabledtools);
        foreach (\qtype_sketch::FILEAREAS as $area) {
            $files = get_file_storage()->get_area_files($context->id, 'qtype_sketch', $area, $newid, 'id', false);
            $this->assertSame("image $area", reset($files)->get_content());
        }
    }
}
