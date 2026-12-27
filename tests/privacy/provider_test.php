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

namespace qtype_sketch\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\metadata\types\user_preference;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use PHPUnit\Framework\Attributes\CoversClass;
use qtype_sketch\local\annotations;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/type/sketch/tests/attempt_trait.php');

#[CoversClass(provider::class)]
/**
 * Tests for the privacy provider: authors and students.
 *
 * @package    qtype_sketch
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_sketch\privacy\provider
 */
final class provider_test extends provider_testcase {
    use \qtype_sketch\attempt_trait;

    /** @var string[] Settings as the question form stores them. */
    private const STORED = [
        'defaultmark' => '2',
        'canvaswidth' => '1200',
        'canvasheight' => '800',
        'bgtemplate' => 'dotgrid',
        'ghostprevious' => '0',
    ];

    /**
     * Creates one pass by the teacher on the student's attempt.
     *
     * @return int Attempt id.
     */
    private function annotated(): int {
        $this->setup_quiz();
        $qaid = $this->make_attempt();
        $this->setUser($this->teacher);
        annotations::save(annotations::attempt($qaid), 0, null, 'Bitte Polung prüfen.', null);
        $this->setUser(null);
        return $qaid;
    }

    /**
     * Both the author and the student are found and get an export.
     */
    public function test_contexts_users_and_export(): void {
        $this->resetAfterTest();
        $this->annotated();
        foreach ([$this->teacher, $this->student] as $user) {
            $contexts = provider::get_contexts_for_userid((int)$user->id)->get_contextids();
            $this->assertEquals([$this->quizcontext->id], array_values($contexts));
            provider::export_user_data(new approved_contextlist($user, 'qtype_sketch', $contexts));
            $data = writer::with_context($this->quizcontext)->get_data([get_string('privacy:path', 'qtype_sketch')]);
            $this->assertSame('Bitte Polung prüfen.', $data->annotations[0]->notes);
            writer::reset();
        }
        $this->assertEmpty(provider::get_contexts_for_userid((int)$this->teacher2->id)->get_contextids());
        $userlist = new userlist($this->quizcontext, 'qtype_sketch');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$this->teacher->id, $this->student->id], $userlist->get_userids());
    }

    /**
     * Deleting for the author, for users, and for the whole context.
     */
    public function test_delete(): void {
        global $DB;
        $this->resetAfterTest();
        $this->annotated();
        provider::delete_data_for_user(new approved_contextlist($this->teacher2, 'qtype_sketch', [$this->quizcontext->id]));
        $this->assertSame(1, $DB->count_records('qtype_sketch_annotations'));
        provider::delete_data_for_users(new approved_userlist($this->quizcontext, 'qtype_sketch', [$this->student->id]));
        $this->assertSame(0, $DB->count_records('qtype_sketch_annotations'));

        $qaid = $this->make_attempt();
        $this->setUser($this->teacher);
        annotations::save(annotations::attempt($qaid), 0, null, 'Noch einmal', null);
        provider::delete_data_for_all_users_in_context($this->quizcontext);
        $this->assertSame(0, $DB->count_records('qtype_sketch_annotations'));
    }

    /**
     * Every setting the question form remembers is declared and described.
     */
    public function test_remembered_settings_are_declared(): void {
        global $CFG;
        require_once($CFG->libdir . '/questionlib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        \question_bank::get_qtype('sketch')->save_defaults_for_new_questions((object)self::STORED);

        $items = array_filter(
            provider::get_metadata(new collection('qtype_sketch'))->get_collection(),
            static fn($item): bool => $item instanceof user_preference
        );
        $saved = array_filter(
            array_keys(get_user_preferences()),
            static fn($name): bool => str_starts_with((string)$name, 'qtype_sketch_')
        );
        $this->assertCount(count(self::STORED), $saved);
        $this->assertEqualsCanonicalizing($saved, array_map(static fn($item) => $item->get_name(), $items));
        foreach ($items as $item) {
            $this->assertTrue(get_string_manager()->string_exists($item->get_summary(), 'qtype_sketch'));
        }
    }

    /**
     * The remembered settings of one person are exported in words, and those of nobody else.
     */
    public function test_export_of_remembered_settings(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        foreach (self::STORED as $name => $value) {
            set_user_preference('qtype_sketch_' . $name, $value, $user);
        }

        provider::export_user_preferences((int)$other->id);
        $this->assertFalse(writer::with_context(\context_system::instance())->has_any_data());

        provider::export_user_preferences((int)$user->id);
        $exported = (array)writer::with_context(\context_system::instance())->get_user_preferences('qtype_sketch');
        $this->assertEquals([
            'defaultmark' => '2',
            'canvaswidth' => '1200',
            'canvasheight' => '800',
            'bgtemplate' => get_string('template_dotgrid', 'qtype_sketch'),
            'ghostprevious' => transform::yesno(0),
        ], array_map(static fn($preference) => $preference->value, $exported));
    }
}
