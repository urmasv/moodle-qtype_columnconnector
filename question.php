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
 * Question definition and grading logic for columnconnector.
 *
 * @package    qtype_columnconnector
 * @copyright  2026 Urmas Vessin
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Represents one columnconnector question while a learner is attempting it.
 *
 * @package    qtype_columnconnector
 * @copyright  2026 Urmas Vessin
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_columnconnector_question extends question_graded_automatically {
    /** @var int number of columns (or rows), 2–7. */
    public $numcolumns;
    /** @var string 'columns' or 'rows'. */
    public $layoutmode;
    /** @var string 'curved' or 'straight'. */
    public $linestyle;
    /** @var int whether to show the "Clear connections" button. */
    public $showclear;
    /** @var int whether to show the missing connections to the learner after submission. */
    public $showmissing;
    /** @var float points for a correct connection. */
    public $correctpoints;
    /** @var float points for an incorrect connection. */
    public $incorrectpoints;
    /** @var float points for a missing connection. */
    public $missingpoints;

    /** @var array columns: [['title' => '', 'cells' => [['text' => .., 'imageurl' => .., ..], ..]], ..]. */
    public $columns = [];
    /** @var array answer key of the correct connections: [['from' => ['col', 'row'], 'to' => ['col', 'row']], ..]. */
    public $answerkey = [];

    /** @var array display order per column, set in start_attempt. */
    protected $displayorder = [];

    /**
     * Start a new attempt: shuffle the display order of the cells in each column.
     *
     * @param question_attempt_step $step
     * @param int $variant
     */
    public function start_attempt(question_attempt_step $step, $variant) {
        foreach ($this->columns as $colindex => $column) {
            $order = array_keys($column['cells']);
            shuffle($order);
            $this->displayorder[$colindex] = $order;
            $step->set_qt_var('_order' . $colindex, implode(',', $order));
        }
    }

    /**
     * Restore the attempt state from the database (display order).
     *
     * @param question_attempt_step $step
     */
    public function apply_attempt_state(question_attempt_step $step) {
        foreach ($this->columns as $colindex => $column) {
            $raw = $step->get_qt_var('_order' . $colindex);
            if ($raw === null || $raw === '') {
                $this->displayorder[$colindex] = array_keys($column['cells']);
            } else {
                $this->displayorder[$colindex] = array_map('intval', explode(',', $raw));
            }
        }
    }

    /**
     * Check whether the attempt can be regraded with another version of the question.
     *
     * The attempt state ('_order<column>') and the responses refer to cells by row index.
     * Regrading is allowed only if every column has the same cells
     * in the same order. Cells are identified by their persistent id (correcting the
     * cell content is allowed). If a cell has no reliable id (old
     * content or a position-based id, see qtype_columnconnector::is_reliable_cell_id()),
     * the content of the cells in the same positions must be identical.
     *
     * @param question_definition $otherversion
     * @return string|null
     */
    public function validate_can_regrade_with_other_version(question_definition $otherversion): ?string {
        $basemessage = parent::validate_can_regrade_with_other_version($otherversion);
        if ($basemessage) {
            return $basemessage;
        }

        if (count($this->columns) != count($otherversion->columns)) {
            return get_string('regradeissuestructurechanged', 'qtype_columnconnector');
        }
        foreach ($this->columns as $colindex => $column) {
            $cells = array_values($column['cells'] ?? []);
            $othercells = $otherversion->columns[$colindex]['cells'] ?? null;
            if (!is_array($othercells) || count($cells) != count($othercells)) {
                return get_string('regradeissuestructurechanged', 'qtype_columnconnector');
            }
            $othercells = array_values($othercells);
            foreach ($cells as $row => $cell) {
                if (!self::same_cell($cell, $othercells[$row])) {
                    return get_string('regradeissuecellorderchanged', 'qtype_columnconnector');
                }
            }
        }

        return null;
    }

    /**
     * Whether the cells in the same position in two versions are the same cell.
     *
     * @param mixed $a
     * @param mixed $b
     * @return bool
     */
    protected static function same_cell($a, $b) {
        $a = is_array($a) ? $a : [];
        $b = is_array($b) ? $b : [];
        $ida = trim((string)($a['id'] ?? ''));
        $idb = trim((string)($b['id'] ?? ''));
        if (qtype_columnconnector::is_reliable_cell_id($ida) && qtype_columnconnector::is_reliable_cell_id($idb)) {
            return $ida === $idb;
        }
        // No reliable id: compare the content.
        return qtype_columnconnector::cell_content_signature($a) === qtype_columnconnector::cell_content_signature($b);
    }

    /**
     * Return the display order of the cells in a column.
     *
     * @param int $colindex
     * @return array row indexes in display order
     */
    public function get_display_order($colindex) {
        if (isset($this->displayorder[$colindex])) {
            return $this->displayorder[$colindex];
        }
        return isset($this->columns[$colindex]) ? array_keys($this->columns[$colindex]['cells']) : [];
    }

    /**
     * Expected response fields.
     *
     * @return array
     */
    public function get_expected_data() {
        return ['answer' => PARAM_RAW];
    }

    /**
     * Whether the response is complete (at least one connection).
     *
     * @param array $response
     * @return bool
     */
    public function is_complete_response(array $response) {
        return count($this->decode_response($response)) > 0;
    }

    /**
     * Whether the response can be graded.
     *
     * @param array $response
     * @return bool
     */
    public function is_gradable_response(array $response) {
        return $this->is_complete_response($response);
    }

    /**
     * Error message if the response cannot be graded.
     *
     * @param array $response
     * @return string
     */
    public function get_validation_error(array $response) {
        if ($this->is_gradable_response($response)) {
            return '';
        }
        return get_string('pleaseconnect', 'qtype_columnconnector');
    }

    /**
     * Whether two responses are the same (regardless of direction and order).
     *
     * @param array $prevresponse
     * @param array $newresponse
     * @return bool
     */
    public function is_same_response(array $prevresponse, array $newresponse) {
        return self::connection_keys($this->decode_response($prevresponse))
            == self::connection_keys($this->decode_response($newresponse));
    }

    /**
     * Response that gives full marks.
     *
     * @return array
     */
    public function get_correct_response() {
        return ['answer' => json_encode(array_values($this->answerkey))];
    }

    /**
     * Human-readable summary of the response.
     *
     * @param array $response
     * @return string
     */
    public function summarise_response(array $response) {
        $connections = $this->decode_response($response);
        if (empty($connections)) {
            return '';
        }
        $parts = [];
        foreach ($connections as $c) {
            $parts[] = $this->describe_connection($c);
        }
        return implode('; ', $parts);
    }

    /**
     * Classify the response for the statistics.
     *
     * Every pair of cells in neighbouring columns is a separate part with two response classes:
     * "connected" (the connection was made) and "notconnected" (the connection was not made). The ids of
     * the parts and classes match the output of qtype_columnconnector::get_possible_responses().
     * For an attempt without a response, every part is "no response".
     *
     * @param array $response
     * @return question_classified_response[]
     */
    public function classify_response(array $response) {
        $made = [];
        foreach ($this->decode_response($response) as $conn) {
            $made[self::connection_key($conn)] = true;
        }

        $classified = [];
        foreach ($this->get_response_pairs() as $key => $pair) {
            if (empty($made)) {
                $classified[$key] = question_classified_response::no_response();
                continue;
            }
            $class = isset($made[$key]) ? 'connected' : 'notconnected';
            [$label, $fraction] = $this->get_pair_class_details($pair['conn'], $class);
            $classified[$key] = new question_classified_response($class, $label, $fraction);
        }
        return $classified;
    }

    /**
     * All pairs of cells in neighbouring columns (the parts of the statistics).
     *
     * @return array key => ['conn' => connection]
     */
    public function get_response_pairs() {
        $pairs = [];
        $numcolumns = count($this->columns);
        for ($c = 0; $c < $numcolumns - 1; $c++) {
            foreach (array_keys($this->columns[$c]['cells'] ?? []) as $r1) {
                foreach (array_keys($this->columns[$c + 1]['cells'] ?? []) as $r2) {
                    $conn = ['from' => ['col' => $c, 'row' => $r1], 'to' => ['col' => $c + 1, 'row' => $r2]];
                    $pairs[self::connection_key($conn)] = ['conn' => $conn];
                }
            }
        }
        return $pairs;
    }

    /**
     * Label and fraction of the response class of a cell pair.
     *
     * Connected pair: correctpoints if correct, incorrectpoints if incorrect.
     * Unconnected pair: missingpoints for a missing correct connection, otherwise 0.
     * The fraction is the points divided by the maximum points.
     *
     * @param array $conn
     * @param string $class 'connected' or 'notconnected'
     * @return array [label, fraction]
     */
    public function get_pair_class_details(array $conn, $class) {
        $correct = isset($this->get_answerkey_map()[self::connection_key($conn)]);
        if ($class === 'connected') {
            $points = $correct ? (float)$this->correctpoints : (float)$this->incorrectpoints;
            $string = 'statsconnected';
        } else {
            $points = $correct ? (float)$this->missingpoints : 0.0;
            $string = 'statsnotconnected';
        }
        $maxpoints = $this->get_max_points();
        $label = get_string($string, 'qtype_columnconnector', $this->describe_connection($conn));
        return [$label, $maxpoints > 0 ? $points / $maxpoints : 0];
    }

    /**
     * Grade the response.
     *
     * @param array $response
     * @return array [fraction, question_state]
     */
    public function grade_response(array $response) {
        $result = self::grade_connections(
            $this->answerkey,
            $this->decode_response($response),
            (float)$this->correctpoints,
            (float)$this->incorrectpoints,
            (float)$this->missingpoints
        );
        return [$result['fraction'], question_state::graded_state_for_fraction($result['fraction'])];
    }

    /**
     * Access check for the question files.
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
        if ($component == 'qtype_columnconnector' && $filearea == 'cellimages') {
            // The cell images are linked to the id of this question.
            return reset($args) == $this->id;
        }
        // The question text and general feedback are handled by the base class.
        return parent::check_file_access($qa, $options, $component, $filearea, $args, $forcedownload);
    }

    /**
     * State of the learner's connections: whether each connection is correct or incorrect.
     *
     * @param array $connections normalised connections
     * @return array [['from' => .., 'to' => .., 'status' => 'correct'|'incorrect'], ..]
     */
    public function get_connection_feedback(array $connections) {
        $correctmap = $this->get_answerkey_map();
        $out = [];
        foreach ($connections as $conn) {
            $conn['status'] = isset($correctmap[self::connection_key($conn)]) ? 'correct' : 'incorrect';
            $out[] = $conn;
        }
        return $out;
    }

    /**
     * Correct connections that the learner did not make.
     *
     * @param array $connections normalised connections
     * @return array
     */
    public function get_missing_connections(array $connections) {
        $made = array_flip(self::connection_keys($connections));
        $missing = [];
        foreach ($this->answerkey as $conn) {
            if (!isset($made[self::connection_key($conn)])) {
                $missing[] = $conn;
            }
        }
        return $missing;
    }

    /**
     * Short description of a connection, e.g. "Tallinn – Estonia".
     *
     * @param array $conn
     * @return string
     */
    public function describe_connection(array $conn) {
        return $this->describe_cell($conn['from']) . ' – ' . $this->describe_cell($conn['to']);
    }

    /**
     * Short description of a cell (text, alt text or position).
     *
     * @param array $pos ['col' => .., 'row' => ..]
     * @return string
     */
    public function describe_cell($pos) {
        $col = $pos['col'];
        $row = $pos['row'];
        if (isset($this->columns[$col]['cells'][$row])) {
            $cell = $this->columns[$col]['cells'][$row];
            $text = trim(html_to_text($cell['text'] ?? '', 0, false));
            if ($text !== '') {
                return $text;
            }
            if (trim((string)($cell['alt'] ?? '')) !== '') {
                return trim($cell['alt']);
            }
        }
        $a = (object)['col' => $col + 1, 'row' => $row + 1];
        return get_string($this->layoutmode === 'rows' ? 'cellpositionrows' : 'cellposition', 'qtype_columnconnector', $a);
    }

    /**
     * Whether the cell exists in this question.
     *
     * @param array $pos ['col' => .., 'row' => ..]
     * @return bool
     */
    protected function cell_exists($pos) {
        return isset($this->columns[$pos['col']]['cells'][$pos['row']]);
    }

    /**
     * Keys of the correct connections.
     *
     * @return array key => true
     */
    protected function get_answerkey_map() {
        $map = [];
        foreach ($this->answerkey as $conn) {
            $map[self::connection_key($conn)] = true;
        }
        return $map;
    }

    /**
     * Maximum points (number of correct connections × points for a correct connection).
     *
     * @return float
     */
    protected function get_max_points() {
        return max(0, count($this->get_answerkey_map()) * (float)$this->correctpoints);
    }

    /**
     * Decode the submitted response into an array of normalised connections.
     *
     * @param array $response
     * @return array [['from' => ['col', 'row'], 'to' => ['col', 'row']], ..]
     */
    public function decode_response(array $response) {
        if (empty($response['answer'])) {
            return [];
        }
        return self::decode_connections($response['answer']);
    }

    /**
     * Decode connections from a JSON string or an array (duplicates are removed).
     *
     * @param mixed $raw JSON string or array
     * @return array normalised connections
     */
    public static function decode_connections($raw) {
        if (is_string($raw)) {
            $data = json_decode($raw, true);
        } else {
            $data = $raw;
        }
        if (!is_array($data)) {
            return [];
        }
        $out = [];
        $seen = [];
        foreach ($data as $item) {
            $conn = self::normalize_connection($item);
            if ($conn === null) {
                continue;
            }
            $key = self::connection_key($conn);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $conn;
        }
        return $out;
    }

    /**
     * Convert one connection to the form ['from' => ['col', 'row'], 'to' => ['col', 'row']].
     *
     * Checks that the columns are neighbours. Returns null if invalid.
     *
     * @param mixed $item
     * @return array|null
     */
    public static function normalize_connection($item) {
        if (!is_array($item) || !isset($item['from']) || !isset($item['to'])) {
            return null;
        }
        $from = $item['from'];
        $to = $item['to'];
        if (!is_array($from) || !is_array($to) || !isset($from['col'], $from['row'], $to['col'], $to['row'])) {
            return null;
        }
        $from = ['col' => (int)$from['col'], 'row' => (int)$from['row']];
        $to = ['col' => (int)$to['col'], 'row' => (int)$to['row']];
        if ($from['col'] < 0 || $from['row'] < 0 || $to['col'] < 0 || $to['row'] < 0) {
            return null;
        }
        if (abs($from['col'] - $to['col']) !== 1) {
            return null;
        }
        return ['from' => $from, 'to' => $to];
    }

    /**
     * Direction-independent key of a connection.
     *
     * @param array $conn
     * @return string
     */
    public static function connection_key($conn) {
        $a = $conn['from'];
        $b = $conn['to'];
        if ([$b['col'], $b['row']] < [$a['col'], $a['row']]) {
            [$a, $b] = [$b, $a];
        }
        return $a['col'] . ':' . $a['row'] . '-' . $b['col'] . ':' . $b['row'];
    }

    /**
     * Sorted keys of the connections.
     *
     * @param array $connections
     * @return array
     */
    public static function connection_keys($connections) {
        $keys = array_map([self::class, 'connection_key'], $connections);
        sort($keys);
        return $keys;
    }

    /**
     * Pure grading logic (equivalent to the H5P.ColumnConnector formula).
     *
     * Does not depend on Moodle, so that it can be tested separately.
     *
     * @param array $answerkey correct connections
     * @param array $response the learner's connections (normalised)
     * @param float $cp points for a correct connection
     * @param float $ip points for an incorrect connection
     * @param float $mp points for a missing connection
     * @return array [fraction, score, incorrect, missing, points, maxpoints]
     */
    public static function grade_connections(array $answerkey, array $response, $cp, $ip, $mp) {
        $correctmap = [];
        foreach ($answerkey as $conn) {
            $correctmap[self::connection_key($conn)] = true;
        }

        $seen = [];
        $score = 0;
        $incorrect = 0;
        foreach ($response as $conn) {
            $key = self::connection_key($conn);
            if (isset($correctmap[$key]) && empty($seen[$key])) {
                $seen[$key] = true;
                $score++;
            } else {
                $incorrect++;
            }
        }

        $maxscore = count($correctmap);
        $missing = 0;
        foreach ($correctmap as $key => $unused) {
            if (empty($seen[$key])) {
                $missing++;
            }
        }

        $rawpoints = ($score * $cp) + ($incorrect * $ip) + ($missing * $mp);
        $points = max(0, $rawpoints);
        $maxpoints = max(0, $maxscore * $cp);

        if ($maxpoints > 0) {
            $fraction = (float) min(1, max(0, $points / $maxpoints));
        } else {
            $fraction = 0.0;
        }

        return [
            'fraction' => $fraction,
            'score' => $score,
            'incorrect' => $incorrect,
            'missing' => $missing,
            'points' => $points,
            'maxpoints' => $maxpoints,
        ];
    }
}
