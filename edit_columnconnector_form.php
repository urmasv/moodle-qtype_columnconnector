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
 * Editing form for the columnconnector question.
 *
 * @package    qtype_columnconnector
 * @copyright  2026 Urmas Vessin
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/question/type/columnconnector/questiontype.php');

/**
 * Editing form for the columnconnector question.
 *
 * Columns, cells and correct connections are edited with a visual editor
 * (AMD module qtype_columnconnector/editor) that writes the assembled model
 * to a hidden field. The teacher does not see the JSON.
 */
class qtype_columnconnector_edit_form extends question_edit_form {
    /**
     * Name of the question type.
     *
     * @return string
     */
    public function qtype() {
        return 'columnconnector';
    }

    /**
     * Add the type-specific fields.
     *
     * @param MoodleQuickForm $mform
     */
    protected function definition_inner($mform) {
        global $PAGE;

        // Visual editor at the top: columns, cells, correct connections.
        $mform->addElement(
            'header',
            'columnconnectorcontent',
            get_string('contenteditor', 'qtype_columnconnector')
        );
        $mform->setExpanded('columnconnectorcontent');

        // Import from an existing H5P.ColumnConnector file (within the form, without AJAX).
        // Shown only if an administrator has enabled it (off by default).
        if (get_config('qtype_columnconnector', 'enableh5pimport')) {
            $mform->addElement(
                'filepicker',
                'h5pimport',
                get_string('h5pimport', 'qtype_columnconnector'),
                null,
                ['accepted_types' => ['.h5p'], 'maxbytes' => qtype_columnconnector_h5p_importer::get_max_bytes()]
            );
            $mform->addHelpButton('h5pimport', 'h5pimport', 'qtype_columnconnector');
            $mform->registerNoSubmitButton('loadh5p');
            $mform->addElement(
                'submit',
                'loadh5p',
                get_string('h5pimportload', 'qtype_columnconnector')
            );
        }

        // Layout (columns/rows) — in the content section, before the number of columns.
        $mform->addElement(
            'select',
            'layoutmode',
            get_string('layoutmode', 'qtype_columnconnector'),
            [
                'columns' => get_string('layoutcolumns', 'qtype_columnconnector'),
                'rows' => get_string('layoutrows', 'qtype_columnconnector'),
            ]
        );
        $mform->setDefault('layoutmode', 'columns');

        $mform->addElement(
            'select',
            'numcolumns',
            get_string('numcolumns', 'qtype_columnconnector'),
            ['2' => '2', '3' => '3', '4' => '4', '5' => '5', '6' => '6', '7' => '7']
        );
        $mform->setDefault('numcolumns', 2);
        $mform->addHelpButton('numcolumns', 'numcolumns', 'qtype_columnconnector');

        // Upload of the cell images (counterpart of the H5P image field).
        $mform->addElement(
            'filemanager',
            'cellimages',
            get_string('cellimages', 'qtype_columnconnector'),
            null,
            qtype_columnconnector::cellimages_options()
        );
        $mform->addHelpButton('cellimages', 'cellimages', 'qtype_columnconnector');

        // Hidden field into which the editor writes the assembled model.
        $mform->addElement('hidden', 'contentjson', '');
        $mform->setType('contentjson', PARAM_RAW);

        // Container in which the AMD editor renders itself.
        // The editor settings and texts are passed as a data attribute (not as js_call_amd
        // parameters) to avoid Moodle's size limit for the parameters.
        $editorconfig = [
        'rootSelector' => '#cc-editor-root',
        'inputId' => 'id_contentjson',
        'numColumnsId' => 'id_numcolumns',
        'layoutSelectId' => 'id_layoutmode',
        'cellImagesInputId' => 'id_cellimages',
        'strings' => [
            'columnTitle' => get_string('columntitle', 'qtype_columnconnector'),
            'rowTitle' => get_string('rowtitle', 'qtype_columnconnector'),
            'cell' => get_string('cell', 'qtype_columnconnector'),
            'cellText' => get_string('celltext', 'qtype_columnconnector'),
            'imageUrl' => get_string('imageurl', 'qtype_columnconnector'),
            'imagePosition' => get_string('imageposition', 'qtype_columnconnector'),
            'imageAbove' => get_string('imageabove', 'qtype_columnconnector'),
            'imageLeft' => get_string('imageleft', 'qtype_columnconnector'),
            'imageLeftSize' => get_string('imageleftsize', 'qtype_columnconnector'),
            'sizeSmall' => get_string('sizesmall', 'qtype_columnconnector'),
            'sizeMedium' => get_string('sizemedium', 'qtype_columnconnector'),
            'sizeLarge' => get_string('sizelarge', 'qtype_columnconnector'),
            'imageAlignLeft' => get_string('imagealignleft', 'qtype_columnconnector'),
            'imageAlignCenter' => get_string('imagealigncenter', 'qtype_columnconnector'),
            'alt' => get_string('imagealt', 'qtype_columnconnector'),
            'addCell' => get_string('addcell', 'qtype_columnconnector'),
            'removeCell' => get_string('removecell', 'qtype_columnconnector'),
            'moveUp' => get_string('moveup', 'qtype_columnconnector'),
            'moveDown' => get_string('movedown', 'qtype_columnconnector'),
            'correctConnections' => get_string('correctconnections', 'qtype_columnconnector'),
            'correctConnectionsRow' => get_string('correctconnectionsrow', 'qtype_columnconnector'),
            'noConnection' => get_string('noconnection', 'qtype_columnconnector'),
            'connectionCount' => get_string('connectioncount', 'qtype_columnconnector'),
            'noNeighbourCells' => get_string('noneighbourcells', 'qtype_columnconnector'),
            'cellFallback' => get_string('cellfallback', 'qtype_columnconnector'),
            'column' => get_string('column', 'qtype_columnconnector'),
            'row' => get_string('row', 'qtype_columnconnector'),
            'numColumns' => get_string('numcolumns', 'qtype_columnconnector'),
            'numRows' => get_string('numrows', 'qtype_columnconnector'),
            'uploadedImage' => get_string('uploadedimage', 'qtype_columnconnector'),
            'noImage' => get_string('noimage', 'qtype_columnconnector'),
            'refreshImages' => get_string('refreshimages', 'qtype_columnconnector'),
            'rteBold' => get_string('rtebold', 'qtype_columnconnector'),
            'rteItalic' => get_string('rteitalic', 'qtype_columnconnector'),
            'rteUnderline' => get_string('rteunderline', 'qtype_columnconnector'),
            'rteBullet' => get_string('rtebullet', 'qtype_columnconnector'),
            'rteNumbered' => get_string('rtenumbered', 'qtype_columnconnector'),
            'rteAlignLeft' => get_string('rtealignleft', 'qtype_columnconnector'),
            'rteAlignCenter' => get_string('rtealigncenter', 'qtype_columnconnector'),
            'rteAlignRight' => get_string('rtealignright', 'qtype_columnconnector'),
            'rteLink' => get_string('rtelink', 'qtype_columnconnector'),
            'rteLinkPrompt' => get_string('rtelinkprompt', 'qtype_columnconnector'),
            'rteClear' => get_string('rteclear', 'qtype_columnconnector'),
            'ok' => get_string('ok'),
            'cancel' => get_string('cancel'),
            'loadError' => get_string('editorloaderror', 'qtype_columnconnector'),
        ],
        ];
        $mform->addElement('html', html_writer::div('', 'cc-editor-root', [
            'id' => 'cc-editor-root',
            'data-cc-editor' => '1',
            'data-config' => json_encode($editorconfig),
        ]));
        $PAGE->requires->js_call_amd('qtype_columnconnector/editor', 'init', ['#cc-editor-root']);

        // Settings below.
        $mform->addElement(
            'header',
            'columnconnectorheader',
            get_string('columnconnectorsettings', 'qtype_columnconnector')
        );

        $mform->addElement(
            'select',
            'linestyle',
            get_string('linestyle', 'qtype_columnconnector'),
            [
                'curved' => get_string('linecurved', 'qtype_columnconnector'),
                'straight' => get_string('linestraight', 'qtype_columnconnector'),
            ]
        );
        $mform->setDefault('linestyle', 'curved');

        $mform->addElement(
            'advcheckbox',
            'showclear',
            get_string('showclear', 'qtype_columnconnector')
        );
        $mform->setDefault('showclear', 1);

        $mform->addElement(
            'advcheckbox',
            'showmissing',
            get_string('showmissing', 'qtype_columnconnector')
        );
        $mform->setDefault('showmissing', 0);
        $mform->addHelpButton('showmissing', 'showmissing', 'qtype_columnconnector');

        $mform->addElement(
            'text',
            'correctpoints',
            get_string('correctpoints', 'qtype_columnconnector'),
            ['size' => 6]
        );
        $mform->setType('correctpoints', PARAM_FLOAT);
        $mform->setDefault('correctpoints', 1);
        $mform->addHelpButton('correctpoints', 'correctpoints', 'qtype_columnconnector');

        $mform->addElement(
            'text',
            'incorrectpoints',
            get_string('incorrectpoints', 'qtype_columnconnector'),
            ['size' => 6]
        );
        $mform->setType('incorrectpoints', PARAM_FLOAT);
        $mform->setDefault('incorrectpoints', -1);

        $mform->addElement(
            'text',
            'missingpoints',
            get_string('missingpoints', 'qtype_columnconnector'),
            ['size' => 6]
        );
        $mform->setType('missingpoints', PARAM_FLOAT);
        $mform->setDefault('missingpoints', 0);
    }

    /**
     * Prepare the saved data for the form.
     *
     * @param object $question
     * @return object
     */
    protected function data_preprocessing($question) {
        $question = parent::data_preprocessing($question);

        if (!empty($question->options)) {
            $options = $question->options;
            $question->numcolumns = $options->numcolumns;
            $question->layoutmode = $options->layoutmode;
            $question->linestyle = $options->linestyle;
            $question->showclear = $options->showclear;
            $question->correctpoints = $options->correctpoints;
            $question->incorrectpoints = $options->incorrectpoints;
            $question->missingpoints = $options->missingpoints;
            $question->showmissing = $options->showmissing ?? 0;
            $question->contentjson = $options->content ?? '';
        }

        // Prepare the cell images draft area (loads the existing files).
        $draftitemid = file_get_submitted_draft_itemid('cellimages');
        file_prepare_draft_area(
            $draftitemid,
            $this->context->id,
            'qtype_columnconnector',
            'cellimages',
            !empty($question->id) ? (int)$question->id : null,
            qtype_columnconnector::cellimages_options()
        );
        $question->cellimages = $draftitemid;

        return $question;
    }

    /**
     * Handle the in-form "Load from H5P" button: read the .h5p, convert it and fill in the form.
     */
    public function definition_after_data() {
        parent::definition_after_data();
        $mform = $this->_form;

        // Import works only if an administrator has enabled it.
        if (!get_config('qtype_columnconnector', 'enableh5pimport')) {
            return;
        }

        if (!optional_param('loadh5p', false, PARAM_RAW)) {
            return;
        }

        global $USER;
        $draftid = file_get_submitted_draft_itemid('h5pimport');
        if (!$draftid) {
            return;
        }
        $usercontext = context_user::instance($USER->id);
        $fs = get_file_storage();
        $files = $fs->get_area_files($usercontext->id, 'user', 'draft', $draftid, 'id', false);
        $file = $files ? reset($files) : null;
        if (!$file) {
            return;
        }

        // The images are saved into the same cell images draft area that the file manager uses.
        $cellimagesdraft = file_get_submitted_draft_itemid('cellimages');

        try {
            [$numcolumns, $contentjson, $instructions] =
                qtype_columnconnector_h5p_importer::import_stored_file(
                    $file,
                    $cellimagesdraft,
                    $this->context
                );
        } catch (moodle_exception $e) {
            $mform->setElementError('h5pimport', $e->getMessage());
            return;
        }

        if (!empty($numcolumns) && $mform->elementExists('numcolumns')) {
            $mform->getElement('numcolumns')->setValue((string)$numcolumns);
        }
        if ($mform->elementExists('contentjson')) {
            $mform->getElement('contentjson')->setValue($contentjson);
        }
        // H5P "Instructions for the learner" -> Moodle question text.
        if ($instructions !== '' && $mform->elementExists('questiontext')) {
            $mform->getElement('questiontext')->setValue(
                ['text' => $instructions, 'format' => FORMAT_HTML]
            );
        }
        // The cell images are already in the draft area; the file manager and the editor show them.
    }

    /**
     * Validate the form data.
     *
     * @param array $data
     * @param array $files
     * @return array errors
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);

        // Errors in the content structure (invalid JSON, missing columns, invalid connections) are checked
        // here; points, number of columns, empty columns and an empty answer key by the shared check
        // qtype_columnconnector::validate_question_data(), which is also used when saving.
        $numcolumns = (int)($data['numcolumns'] ?? 2);
        $sharedcontent = question_bank::get_qtype('columnconnector')->build_content((object)[
            'numcolumns' => $numcolumns,
            'contentjson' => $data['contentjson'] ?? '',
        ]);
        $errors = array_merge(qtype_columnconnector::validate_question_data(
            $data['numcolumns'] ?? null,
            $data['correctpoints'] ?? null,
            $data['incorrectpoints'] ?? null,
            $data['missingpoints'] ?? null,
            $sharedcontent
        ), $errors);
        if ($numcolumns < qtype_columnconnector::MIN_COLUMNS || $numcolumns > qtype_columnconnector::MAX_COLUMNS) {
            return $errors;
        }

        $decoded = json_decode($data['contentjson'] ?? '', true);
        if (!is_array($decoded)) {
            $errors['numcolumns'] = get_string('errorinvalidcontent', 'qtype_columnconnector');
            return $errors;
        }

        $columns = $decoded['columns'] ?? null;
        if (!is_array($columns) || count($columns) < $numcolumns) {
            $errors['numcolumns'] = get_string('errormissingcolumns', 'qtype_columnconnector');
            return $errors;
        }

        for ($i = 0; $i < $numcolumns; $i++) {
            $cells = $columns[$i]['cells'] ?? null;
            if (!is_array($cells) || count($cells) < 1) {
                $errors['numcolumns'] = get_string('erroremptycolumn', 'qtype_columnconnector', $i + 1);
                return $errors;
            }
        }

        $answerkey = (isset($decoded['answerkey']) && is_array($decoded['answerkey'])) ? $decoded['answerkey'] : [];
        foreach ($answerkey as $item) {
            $conn = qtype_columnconnector_question::normalize_connection($item);
            if ($conn === null) {
                $errors['numcolumns'] = get_string('erroranswerkey', 'qtype_columnconnector');
                return $errors;
            }
            foreach (['from', 'to'] as $end) {
                $col = $conn[$end]['col'];
                $row = $conn[$end]['row'];
                if ($col >= $numcolumns || !isset($columns[$col]['cells'][$row])) {
                    $errors['numcolumns'] = get_string('erroranswerkeyindex', 'qtype_columnconnector');
                    return $errors;
                }
            }
        }
        return $errors;
    }
}
