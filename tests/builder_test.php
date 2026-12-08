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

namespace local_coursecode;

/**
 * Tests of the builder: feedback and quiz activities from files, rebuilt only when their files change.
 *
 * @package    local_coursecode
 * @category   test
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(builder::class)]
final class builder_test extends \advanced_testcase {
    /** @var string Unit folder. */
    private string $dir;

    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var string[] Log of the builder. */
    private array $log = [];

    /**
     * Fixture: a course and an empty unit folder.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course(['numsections' => 1, 'enablecompletion' => 1]);
        $this->dir = make_request_directory() . '/unit';
        make_writable_directory($this->dir);
    }

    /**
     * Build an activity into section 1.
     *
     * @param array $adef YAML entry
     * @return int cmid
     */
    private function build(array $adef): int {
        return builder::build($this->course, 1, $adef, $this->dir, function ($what, $msg) {
            $this->log[] = "$what $msg";
        });
    }

    public function test_feedback_items_and_rebuild_only_on_change(): void {
        global $DB;
        $adef = ['type' => 'feedback', 'idnumber' => 'fb', 'name' => 'Feedback', 'completion' => 'submit', 'items' => [
            ['type' => 'rating', 'name' => 'Overall', 'options' => ['bad', 'good'], 'required' => true],
            ['type' => 'text', 'name' => 'Comments'],
        ]];
        $cmid = $this->build($adef);
        $feedback = $DB->get_record('feedback', ['id' => $DB->get_field('course_modules', 'instance', ['id' => $cmid])]);
        $items = array_values($DB->get_records('feedback_item', ['feedback' => $feedback->id], 'position'));
        $this->assertSame(['multichoicerated', 'textarea'], array_column($items, 'typ'));
        $this->assertSame('1', (string) $items[0]->required);
        $this->assertSame('1', (string) $feedback->completionsubmit);
        $this->assertSame(builder::fingerprint($adef, $this->dir), builder::state($cmid)['build']);
        $this->assertSame('fb', builder::state($cmid)['src']['adef']['idnumber']);
        // Unchanged: kept.
        $this->assertSame($cmid, $this->build($adef));
        $this->assertStringStartsWith('ok ', end($this->log));
        // Changed: recreated, the old build state is gone.
        $adef['items'][] = ['type' => 'label', 'text' => 'Thanks'];
        $new = $this->build($adef);
        $this->assertNotSame($cmid, $new);
        $this->assertSame('', builder::state($cmid)['build']);
        $newid = $DB->get_field('course_modules', 'instance', ['id' => $new]);
        $this->assertSame(3, $DB->count_records('feedback_item', ['feedback' => $newid]));
    }

    public function test_quiz_from_moodle_xml_follows_its_file(): void {
        global $DB;
        $xml = fn(string $q) => '<?xml version="1.0" encoding="UTF-8"?><quiz><question type="truefalse"><name><text>' . $q
            . '</text></name><questiontext format="html"><text>' . $q . '</text></questiontext><answer fraction="100">'
            . '<text>true</text></answer><answer fraction="0"><text>false</text></answer></question></quiz>';
        file_put_contents("{$this->dir}/questions.xml", $xml('Is it on?'));
        $adef = ['type' => 'quiz', 'idnumber' => 'qz', 'name' => 'Check', 'questions' => 'questions.xml'];
        $cmid = $this->build($adef);
        $quizid = (int) $DB->get_field('course_modules', 'instance', ['id' => $cmid]);
        $this->assertSame(1, $DB->count_records('quiz_slots', ['quizid' => $quizid]));
        $this->assertSame($cmid, $this->build($adef));
        // The file changed: the fingerprint follows the referenced file, so the quiz is rebuilt.
        file_put_contents("{$this->dir}/questions.xml", $xml('Is it off?'));
        $this->assertNotSame(builder::state($cmid)['build'], builder::fingerprint($adef, $this->dir));
        $new = $this->build($adef);
        $this->assertNotSame($cmid, $new);
    }

    public function test_quiz_exam_settings(): void {
        global $DB;
        file_put_contents("{$this->dir}/exam.xml", '<?xml version="1.0" encoding="UTF-8"?><quiz><question type="truefalse"><name>'
            . '<text>Q</text></name><questiontext format="html"><text>Q</text></questiontext><answer fraction="100">'
            . '<text>true</text></answer><answer fraction="0"><text>false</text></answer></question></quiz>');
        $cmid = $this->build(['type' => 'quiz', 'idnumber' => 'ex', 'name' => 'Exam', 'questions' => 'exam.xml',
            'attempts' => 1, 'timelimit' => 60, 'grade' => 60, 'gradepass' => 39, 'behaviour' => 'deferredfeedback',
            'review' => 'marks']);
        $quiz = $DB->get_record('quiz', ['id' => $DB->get_field('course_modules', 'instance', ['id' => $cmid])]);
        $this->assertSame(1, (int) $quiz->attempts);
        $this->assertSame(3600, (int) $quiz->timelimit);
        $this->assertEquals(60, (float) $quiz->grade);
        $this->assertSame('deferredfeedback', $quiz->preferredbehaviour);
        $this->assertEquals(39, (float) $DB->get_field('grade_items', 'gradepass', ['itemmodule' => 'quiz', 'iteminstance' => $quiz->id]));
        // Marks only: no right answers or correctness, never during the attempt.
        $this->assertSame(0, (int) $quiz->reviewrightanswer);
        $this->assertSame(0, (int) $quiz->reviewcorrectness);
        $this->assertNotSame(0, (int) $quiz->reviewmarks);
        $this->assertSame(0, (int) $quiz->reviewmarks & \mod_quiz\question\display_options::DURING);
    }

    public function test_media_and_files(): void {
        make_writable_directory("{$this->dir}/media");
        file_put_contents("{$this->dir}/media/a.png", 'png');
        $this->assertSame(['a.png' => "{$this->dir}/media/a.png"], builder::media('<img src="@@PLUGINFILE@@/a.png">'
            . '<img src="@@PLUGINFILE@@/missing.png">', $this->dir));
        $this->assertSame(['media/a.png' => "{$this->dir}/media/a.png"], builder::files("{$this->dir}/media", $this->dir));
    }

    /**
     * A YAML path that leaves the unit folder (absolute, `..`, a symlink out) is refused, and an unknown type too.
     */
    public function test_paths_stay_in_the_unit_folder(): void {
        global $CFG;
        $outside = make_request_directory();
        file_put_contents("$outside/secret.txt", 'x');
        symlink($outside, "{$this->dir}/out");
        foreach (['../' . basename($this->dir) . '/../secret.txt', $CFG->dirroot . '/config.php', 'out/secret.txt', 'out'] as $bad) {
            try {
                $this->build(['type' => 'resource', 'idnumber' => 'r-' . md5($bad), 'name' => 'R', 'files' => $bad]);
                $this->fail("built from $bad");
            } catch (\moodle_exception $e) {
                $this->assertStringContainsString('leaves the unit folder', $e->debuginfo, $bad);
            }
        }
        $this->expectException(\moodle_exception::class);
        $this->build(['type' => 'forum', 'idnumber' => 'f', 'name' => 'F']);
    }
}
