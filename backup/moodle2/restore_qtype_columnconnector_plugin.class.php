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
 * Restore support for columnconnector.
 *
 * @package    qtype_columnconnector
 * @copyright  2026 Urmas Vessin
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/type/columnconnector/questiontype.php');

/**
 * Restores the type-specific data of a columnconnector question.
 */
class restore_qtype_columnconnector_plugin extends restore_qtype_plugin {
    /**
     * Describe the paths to restore.
     *
     * @return restore_path_element[]
     */
    protected function define_question_plugin_structure() {
        $paths = [];
        $elename = 'columnconnector';
        $elepath = $this->get_pathfor('/columnconnector');
        $paths[] = new restore_path_element($elename, $elepath);
        return $paths;
    }

    /**
     * Process a columnconnector record during restore.
     *
     * Version 1.1 backups may contain a separate field "instructions". If the question
     * text is empty, the instructions are moved into the question text (as in the upgrade script).
     *
     * @param array $data
     */
    public function process_columnconnector($data) {
        global $DB;

        $data = (object)$data;
        $oldid = $data->id;
        $questioncreated = $this->get_mappingid('question_created', $this->get_old_parentid('question'));

        if (!$questioncreated) {
            return;
        }
        $data->questionid = $this->get_new_parentid('question');

        if (isset($data->instructions) && !html_is_blank($data->instructions)) {
            $questiontext = $DB->get_field('question', 'questiontext', ['id' => $data->questionid]);
            if (html_is_blank((string)$questiontext)) {
                $DB->update_record('question', (object)[
                    'id' => $data->questionid,
                    'questiontext' => $data->instructions,
                    'questiontextformat' => (int)($data->instructionsformat ?? FORMAT_HTML),
                ]);
            }
        }
        unset($data->instructions, $data->instructionsformat);

        // Cell ids are missing in older backups (the same conversion as in the upgrade script).
        $data->content = qtype_columnconnector::add_missing_cell_ids($data->content ?? null);

        $newitemid = $DB->insert_record('qtype_columnconnector', $data);
        $this->set_mapping('qtype_columnconnector', $oldid, $newitemid);
    }

    /**
     * Convert the backup data into the question data structure for the identity comparison.
     *
     * On restore, Moodle compares the backup data with the existing questions to avoid
     * duplicates. The data of older (1.1) backups is brought into the same form that
     * process_columnconnector() and the upgrade script save to the database: the cells get
     * ids and the instructions replace an empty question text.
     *
     * @param array $backupdata
     * @return stdClass
     */
    public static function convert_backup_to_questiondata(array $backupdata): stdClass {
        $questiondata = parent::convert_backup_to_questiondata($backupdata);
        $options = $questiondata->options ?? new stdClass();

        if (isset($options->content)) {
            $options->content = qtype_columnconnector::add_missing_cell_ids($options->content);
        }
        if (
            isset($options->instructions) && !html_is_blank($options->instructions)
                && html_is_blank((string)($questiondata->questiontext ?? ''))
        ) {
            $questiondata->questiontext = $options->instructions;
            $questiondata->questiontextformat = (int)($options->instructionsformat ?? FORMAT_HTML);
        }
        unset($options->instructions, $options->instructionsformat);
        $questiondata->options = $options;

        return $questiondata;
    }

    /**
     * Remove from the identity hash the fields that are not part of the question definition.
     *
     * In addition to the core exclusions, the cell ids are removed from the content JSON: they are
     * technical identifiers specific to a question (new cells get a random id). Without this,
     * two otherwise identical questions would differ on restore and the content of an old backup would not
     * match the upgraded question.
     *
     * @param stdClass $questiondata
     * @param array $excludefields
     * @return stdClass
     */
    public static function remove_excluded_question_data(stdClass $questiondata, array $excludefields = []): stdClass {
        $questiondata = parent::remove_excluded_question_data($questiondata, $excludefields);
        if (isset($questiondata->options) && is_object($questiondata->options) && isset($questiondata->options->content)) {
            // The hash is calculated from a copy, but options is a shared object: change a copy of it.
            $questiondata->options = clone $questiondata->options;
            $questiondata->options->content = qtype_columnconnector::strip_cell_ids($questiondata->options->content);
        }
        return $questiondata;
    }

    /**
     * Fields excluded from the identity hash.
     *
     * The fields id and questionid are excluded by core. The instructions fields of version 1.1
     * backups are no longer in the question data, so they are excluded from the comparison.
     *
     * @return array
     */
    protected function define_excluded_identity_hash_fields(): array {
        return [
            '/options/instructions',
            '/options/instructionsformat',
        ];
    }
}
