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

namespace qtype_columnconnector;

use question_classified_response;
use question_state;
use test_question_maker;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/question/type/columnconnector/question.php');

/**
 * Tests for the grading and helper methods of the columnconnector question.
 *
 * @package    qtype_columnconnector
 * @copyright  2026 Urmas Vessin
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\qtype_columnconnector_question::class)]
final class question_test extends \advanced_testcase {
    /**
     * Helper: build a connection.
     *
     * @param int $fc source column
     * @param int $fr source row
     * @param int $tc target column
     * @param int $tr target row
     * @return array
     */
    protected function conn(int $fc, int $fr, int $tc, int $tr): array {
        return ['from' => ['col' => $fc, 'row' => $fr], 'to' => ['col' => $tc, 'row' => $tr]];
    }

    /**
     * Response in JSON form.
     *
     * @param array ...$connections
     * @return array
     */
    protected function response(array ...$connections): array {
        return ['answer' => json_encode($connections)];
    }

    /**
     * All correct gives full marks.
     */
    public function test_all_correct(): void {
        $key = [$this->conn(0, 0, 1, 0), $this->conn(0, 1, 1, 1)];
        $r = \qtype_columnconnector_question::grade_connections($key, $key, 1, -1, 0);
        $this->assertEquals(1.0, $r['fraction']);
        $this->assertEquals(2, $r['score']);
        $this->assertEquals(0, $r['incorrect']);
        $this->assertEquals(0, $r['missing']);
    }

    /**
     * Direction does not matter: the same connection in reverse order.
     */
    public function test_direction_independent(): void {
        $key = [$this->conn(0, 0, 1, 0)];
        $resp = [$this->conn(1, 0, 0, 0)];
        $r = \qtype_columnconnector_question::grade_connections($key, $resp, 1, -1, 0);
        $this->assertEquals(1.0, $r['fraction']);
    }

    /**
     * One correct and one incorrect gives 0 points.
     */
    public function test_one_correct_one_wrong(): void {
        $key = [$this->conn(0, 0, 1, 0), $this->conn(0, 1, 1, 1)];
        $resp = [$this->conn(0, 0, 1, 0), $this->conn(0, 1, 1, 0)];
        $r = \qtype_columnconnector_question::grade_connections($key, $resp, 1, -1, 0);
        $this->assertEquals(1, $r['score']);
        $this->assertEquals(1, $r['incorrect']);
        $this->assertEquals(1, $r['missing']);
        $this->assertEquals(0.0, $r['fraction']);
    }

    /**
     * A partially correct response without incorrect connections gives a partial fraction.
     */
    public function test_partial_no_wrong(): void {
        $key = [$this->conn(0, 0, 1, 0), $this->conn(0, 1, 1, 1)];
        $r = \qtype_columnconnector_question::grade_connections($key, [$this->conn(0, 0, 1, 0)], 1, -1, 0);
        $this->assertEquals(0.5, $r['fraction']);
        $this->assertEquals(1, $r['missing']);
    }

    /**
     * A negative total is clamped to zero.
     */
    public function test_negative_clamped(): void {
        $key = [$this->conn(0, 0, 1, 0)];
        $resp = [$this->conn(0, 0, 1, 1), $this->conn(0, 1, 1, 1)];
        $r = \qtype_columnconnector_question::grade_connections($key, $resp, 1, -1, 0);
        $this->assertEquals(0.0, $r['fraction']);
        $this->assertEquals(0, $r['points']);
    }

    /**
     * Duplicates are removed when decoding.
     */
    public function test_decode_deduplicates(): void {
        $raw = json_encode([$this->conn(0, 0, 1, 0), $this->conn(1, 0, 0, 0)]);
        $this->assertCount(1, \qtype_columnconnector_question::decode_connections($raw));
    }

    /**
     * Connections between non-neighbouring columns and invalid connections are rejected.
     */
    public function test_invalid_connections_rejected(): void {
        $raw = json_encode([
            $this->conn(0, 0, 2, 0),
            ['from' => 'x', 'to' => ['col' => 1, 'row' => 0]],
            ['from' => ['col' => -1, 'row' => 0], 'to' => ['col' => 0, 'row' => 0]],
        ]);
        $this->assertCount(0, \qtype_columnconnector_question::decode_connections($raw));
        $this->assertSame([], \qtype_columnconnector_question::decode_connections('not json'));
    }

    /**
     * Grading through the question.
     */
    public function test_grade_response(): void {
        $q = test_question_maker::make_question('columnconnector', 'twocolumn');
        [$fraction, $state] = $q->grade_response($this->response($this->conn(0, 0, 1, 0), $this->conn(0, 1, 1, 1)));
        $this->assertEquals(1.0, $fraction);
        $this->assertEquals(question_state::$gradedright, $state);

        [$fraction, $state] = $q->grade_response($this->response($this->conn(0, 0, 1, 0)));
        $this->assertEquals(0.5, $fraction);
        $this->assertEquals(question_state::$gradedpartial, $state);
    }

    /**
     * The correct response gives full marks and is complete.
     */
    public function test_get_correct_response(): void {
        $q = test_question_maker::make_question('columnconnector', 'twocolumn');
        $correct = $q->get_correct_response();
        $this->assertTrue($q->is_complete_response($correct));
        [$fraction] = $q->grade_response($correct);
        $this->assertEquals(1.0, $fraction);
    }

    /**
     * Completeness of the response and the validation message.
     */
    public function test_is_complete_and_validation(): void {
        $q = test_question_maker::make_question('columnconnector', 'twocolumn');
        $this->assertFalse($q->is_complete_response([]));
        $this->assertFalse($q->is_complete_response(['answer' => '[]']));
        $this->assertTrue($q->is_complete_response($this->response($this->conn(0, 0, 1, 1))));
        $this->assertEquals(get_string('pleaseconnect', 'qtype_columnconnector'), $q->get_validation_error([]));
        $this->assertEquals('', $q->get_validation_error($this->response($this->conn(0, 0, 1, 1))));
    }

    /**
     * The same response regardless of direction and order.
     */
    public function test_is_same_response(): void {
        $q = test_question_maker::make_question('columnconnector', 'twocolumn');
        $a = $this->response($this->conn(0, 0, 1, 0), $this->conn(0, 1, 1, 1));
        $b = $this->response($this->conn(1, 1, 0, 1), $this->conn(1, 0, 0, 0));
        $this->assertTrue($q->is_same_response($a, $b));
        $this->assertFalse($q->is_same_response($a, $this->response($this->conn(0, 0, 1, 0))));
    }

    /**
     * The response summary uses the cell texts.
     */
    public function test_summarise_response(): void {
        $q = test_question_maker::make_question('columnconnector', 'twocolumn');
        $this->assertEquals('One – 1; Two – 2', $q->summarise_response(
            $this->response($this->conn(0, 0, 1, 0), $this->conn(0, 1, 1, 1))
        ));
        $this->assertEquals('', $q->summarise_response([]));
    }

    /**
     * A cell without text is described by its alt text or position.
     */
    public function test_describe_cell_fallbacks(): void {
        $q = test_question_maker::make_question('columnconnector', 'twocolumn');
        $q->columns[0]['cells'][0]['text'] = '';
        $q->columns[0]['cells'][0]['alt'] = 'Flag';
        $q->columns[0]['cells'][1]['text'] = '';
        $this->assertEquals('Flag', $q->describe_cell(['col' => 0, 'row' => 0]));
        $this->assertEquals(
            get_string('cellposition', 'qtype_columnconnector', (object)['col' => 1, 'row' => 2]),
            $q->describe_cell(['col' => 0, 'row' => 1])
        );
    }

    /**
     * For the statistics every cell pair is classified: connected or not connected.
     */
    public function test_classify_response(): void {
        $q = test_question_maker::make_question('columnconnector', 'twocolumn');
        $classified = $q->classify_response($this->response(
            $this->conn(0, 0, 1, 0),
            $this->conn(0, 1, 1, 0),
            $this->conn(0, 5, 1, 0)
        ));
        $connected = fn($a) => get_string('statsconnected', 'qtype_columnconnector', $a);
        $notconnected = fn($a) => get_string('statsnotconnected', 'qtype_columnconnector', $a);
        $this->assertEquals([
            '0:0-1:0' => new question_classified_response('connected', $connected('One – 1'), 0.5),
            '0:0-1:1' => new question_classified_response('notconnected', $notconnected('One – 2'), 0),
            '0:1-1:0' => new question_classified_response('connected', $connected('Two – 1'), -0.5),
            // Correct connection not made: missingpoints = 0.
            '0:1-1:1' => new question_classified_response('notconnected', $notconnected('Two – 2'), 0),
        ], $classified);
    }

    /**
     * The fraction of a missing correct connection takes missingpoints into account.
     */
    public function test_classify_response_missing_points(): void {
        $q = test_question_maker::make_question('columnconnector', 'twocolumn');
        $q->missingpoints = -1;
        $classified = $q->classify_response($this->response($this->conn(0, 0, 1, 0)));
        $this->assertEquals('notconnected', $classified['0:1-1:1']->responseclassid);
        $this->assertEquals(-0.5, $classified['0:1-1:1']->fraction);
        $this->assertEquals(0, $classified['0:0-1:1']->fraction);
    }

    /**
     * For an attempt without a response, every part is "no response".
     */
    public function test_classify_response_no_response(): void {
        $q = test_question_maker::make_question('columnconnector', 'twocolumn');
        $classified = $q->classify_response([]);
        $this->assertCount(4, $classified);
        foreach ($classified as $part) {
            $this->assertEquals(question_classified_response::no_response(), $part);
        }
    }

    /**
     * The state of the connections and the missing connections are computed on the server.
     */
    public function test_connection_feedback_and_missing(): void {
        $q = test_question_maker::make_question('columnconnector', 'twocolumn');
        $connections = [$this->conn(0, 0, 1, 0), $this->conn(0, 1, 1, 0)];
        $feedback = $q->get_connection_feedback($connections);
        $this->assertEquals('correct', $feedback[0]['status']);
        $this->assertEquals('incorrect', $feedback[1]['status']);
        $this->assertEquals([$this->conn(0, 1, 1, 1)], $q->get_missing_connections($connections));
    }

    /**
     * Add ids to the cells of the test question.
     *
     * @param \qtype_columnconnector_question $q
     * @return \qtype_columnconnector_question
     */
    protected function with_ids(\qtype_columnconnector_question $q): \qtype_columnconnector_question {
        foreach ($q->columns as $c => $column) {
            foreach (array_keys($column['cells']) as $r) {
                $q->columns[$c]['cells'][$r]['id'] = 'n' . $c . 'x' . $r;
            }
        }
        return $q;
    }

    /**
     * Regrading: a change in the number of cells prevents regrading.
     */
    public function test_regrade_structure_changed(): void {
        $q = test_question_maker::make_question('columnconnector', 'twocolumn');
        $same = test_question_maker::make_question('columnconnector', 'twocolumn');
        $this->assertNull($q->validate_can_regrade_with_other_version($same));

        $changed = test_question_maker::make_question('columnconnector', 'twocolumn');
        array_pop($changed->columns[1]['cells']);
        $this->assertEquals(
            get_string('regradeissuestructurechanged', 'qtype_columnconnector'),
            $q->validate_can_regrade_with_other_version($changed)
        );
    }

    /**
     * Regrading: a change in the order of the same number of cells prevents regrading.
     */
    public function test_regrade_cell_order_changed(): void {
        $q = $this->with_ids(test_question_maker::make_question('columnconnector', 'twocolumn'));
        $reordered = $this->with_ids(test_question_maker::make_question('columnconnector', 'twocolumn'));
        $reordered->columns[1]['cells'] = array_reverse($reordered->columns[1]['cells']);
        $this->assertEquals(
            get_string('regradeissuecellorderchanged', 'qtype_columnconnector'),
            $q->validate_can_regrade_with_other_version($reordered)
        );
    }

    /**
     * Regrading: correcting the cell content with the same id is allowed.
     */
    public function test_regrade_cell_content_edited_same_id(): void {
        $q = $this->with_ids(test_question_maker::make_question('columnconnector', 'twocolumn'));
        $edited = $this->with_ids(test_question_maker::make_question('columnconnector', 'twocolumn'));
        $edited->columns[0]['cells'][0]['text'] = '<p>One (corrected)</p>';
        $edited->answerkey = [$this->conn(0, 0, 1, 1), $this->conn(0, 1, 1, 0)];
        $this->assertNull($q->validate_can_regrade_with_other_version($edited));
    }

    /**
     * Regrading: a new cell with another id in the same position prevents regrading.
     */
    public function test_regrade_cell_replaced(): void {
        $q = $this->with_ids(test_question_maker::make_question('columnconnector', 'twocolumn'));
        $replaced = $this->with_ids(test_question_maker::make_question('columnconnector', 'twocolumn'));
        $replaced->columns[1]['cells'][0]['id'] = 'nuus';
        $this->assertEquals(
            get_string('regradeissuecellorderchanged', 'qtype_columnconnector'),
            $q->validate_can_regrade_with_other_version($replaced)
        );
    }

    /**
     * Regrading with content without ids: the cell content is compared position by position.
     */
    public function test_regrade_without_ids_compares_content(): void {
        $q = test_question_maker::make_question('columnconnector', 'twocolumn');
        $reordered = test_question_maker::make_question('columnconnector', 'twocolumn');
        $reordered->columns[0]['cells'] = array_reverse($reordered->columns[0]['cells']);
        $this->assertEquals(
            get_string('regradeissuecellorderchanged', 'qtype_columnconnector'),
            $q->validate_can_regrade_with_other_version($reordered)
        );
    }
}
