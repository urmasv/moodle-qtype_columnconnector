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
 * Import logic H5P.ColumnConnector -> qtype_columnconnector.
 *
 * @package    qtype_columnconnector
 * @copyright  2026 Urmas Vessin
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Converts H5P.ColumnConnector content into the model of this question type.
 */
class qtype_columnconnector_h5p_importer {
    /** @var string[] column group names in H5P (columns 1–7). */
    public const COLUMN_NAMES = [
        'columnOne', 'columnTwo', 'columnThree', 'columnFour',
        'columnFive', 'columnSix', 'columnSeven',
    ];

    /** @var string[] ordinal names (0-based index -> name). */
    public const ORDINALS = ['One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven'];

    /**
     * Pure conversion: H5P content.json array -> [numcolumns, model, image references].
     * Does not use the Moodle API, so it can be tested separately. Recognises both the new
     * (2.0, dynamic `columns` list) and the old (1.3, columnOne..Four) format.
     *
     * @param array $h5p decoded content.json
     * @return array [int $numcolumns, array $model, array $imagerefs]
     *   $imagerefs = list of ['col'=>int, 'row'=>int, 'path'=>string] (H5P image files)
     */
    public static function convert(array $h5p) {
        // 2.0: the columns are a dynamic list `columns`. 1.3: fixed columnOne..Four.
        if (isset($h5p['columns']) && is_array($h5p['columns'])) {
            return self::convert_v2($h5p);
        }
        return self::convert_v13($h5p);
    }

    /**
     * Convert H5P.ColumnConnector 2.0 content.
     *
     * @param array $h5p
     * @return array [int, array, array]
     */
    protected static function convert_v2(array $h5p) {
        $rawcolumns = array_values($h5p['columns']);
        $numcolumns = max(2, min(7, count($rawcolumns)));

        $columns = [];
        $imagerefs = [];
        for ($c = 0; $c < $numcolumns; $c++) {
            $col = (isset($rawcolumns[$c]) && is_array($rawcolumns[$c])) ? $rawcolumns[$c] : [];
            $cells = [];
            $rawcells = (isset($col['cells']) && is_array($col['cells'])) ? $col['cells'] : [];
            foreach ($rawcells as $row => $cell) {
                $cell = is_array($cell) ? $cell : [];
                $image = (isset($cell['image']) && is_array($cell['image'])) ? $cell['image'] : [];
                $extra = (isset($image['imageExtra']) && is_array($image['imageExtra'])) ? $image['imageExtra'] : [];
                $cells[] = [
                    'text' => (string)($cell['text'] ?? ''),
                    'image' => '',
                    'imageurl' => (string)($extra['url'] ?? ''),
                    'imageposition' => (($image['position'] ?? 'above') === 'left') ? 'left' : 'above',
                    'imageleftsize' => in_array(($image['size'] ?? 'small'), ['medium', 'large'], true)
                        ? $image['size'] : 'small',
                    'imagealign' => (($image['align'] ?? 'center') === 'left') ? 'left' : 'center',
                    'alt' => (string)($extra['alt'] ?? ''),
                ];
                // 2.0 uploaded image: image.file object with a path field.
                if (isset($image['file']) && is_array($image['file']) && !empty($image['file']['path'])) {
                    $imagerefs[] = ['col' => $c, 'row' => (int)$row, 'path' => (string)$image['file']['path']];
                }
            }
            $columns[] = ['title' => (string)($col['title'] ?? ''), 'cells' => $cells];
        }

        // Answer key: correctToPrevious of each cell (except in the first column) refers to the previous column.
        $answerkey = [];
        for ($c = 1; $c < $numcolumns; $c++) {
            $col = (isset($rawcolumns[$c]) && is_array($rawcolumns[$c])) ? $rawcolumns[$c] : [];
            $rawcells = (isset($col['cells']) && is_array($col['cells'])) ? $col['cells'] : [];
            foreach ($rawcells as $row => $cell) {
                if (!is_array($cell) || !isset($cell['correctToPrevious'])) {
                    continue;
                }
                foreach (self::parse_indices($cell['correctToPrevious']) as $onebased) {
                    $answerkey[] = [
                        'from' => ['col' => $c, 'row' => (int)$row],
                        'to' => ['col' => $c - 1, 'row' => $onebased - 1],
                    ];
                }
            }
        }

        return [$numcolumns, ['columns' => $columns, 'answerkey' => $answerkey], $imagerefs];
    }

    /**
     * Convert H5P.ColumnConnector 1.3 content (fixed columnOne..Four).
     *
     * @param array $h5p
     * @return array [int, array, array]
     */
    protected static function convert_v13(array $h5p) {
        $numcolumns = max(2, min(7, (int)($h5p['behaviour']['columns'] ?? 2)));

        $columns = [];
        $imagerefs = [];
        for ($c = 0; $c < $numcolumns; $c++) {
            $col = isset($h5p[self::COLUMN_NAMES[$c]]) && is_array($h5p[self::COLUMN_NAMES[$c]])
                ? $h5p[self::COLUMN_NAMES[$c]] : [];
            $cells = [];
            $rawcells = (isset($col['cells']) && is_array($col['cells'])) ? $col['cells'] : [];
            foreach ($rawcells as $row => $cell) {
                $cell = is_array($cell) ? $cell : [];
                $cells[] = [
                    'text' => (string)($cell['text'] ?? ''),
                    'image' => '',
                    'imageurl' => (string)($cell['imageUrl'] ?? ''),
                    'imageposition' => (($cell['imagePosition'] ?? 'above') === 'left') ? 'left' : 'above',
                    'imageleftsize' => in_array(($cell['imageLeftSize'] ?? 'small'), ['medium', 'large'], true)
                        ? $cell['imageLeftSize'] : 'small',
                    'imagealign' => (($cell['imageAlign'] ?? 'center') === 'left') ? 'left' : 'center',
                    'alt' => (string)($cell['alt'] ?? ''),
                ];
                // H5P image file (image object with a path field) -> reference for later extraction.
                if (isset($cell['image']) && is_array($cell['image']) && !empty($cell['image']['path'])) {
                    $imagerefs[] = ['col' => $c, 'row' => (int)$row, 'path' => (string)$cell['image']['path']];
                }
            }
            $columns[] = ['title' => (string)($col['title'] ?? ''), 'cells' => $cells];
        }

        // Answer key: from the correctToColumn<previous> field of each cell (except in the first column).
        $answerkey = [];
        for ($c = 1; $c < $numcolumns; $c++) {
            $field = 'correctToColumn' . self::ORDINALS[$c - 1];
            $col = isset($h5p[self::COLUMN_NAMES[$c]]) && is_array($h5p[self::COLUMN_NAMES[$c]])
                ? $h5p[self::COLUMN_NAMES[$c]] : [];
            $rawcells = (isset($col['cells']) && is_array($col['cells'])) ? $col['cells'] : [];
            foreach ($rawcells as $row => $cell) {
                if (!is_array($cell) || !isset($cell[$field])) {
                    continue;
                }
                foreach (self::parse_indices($cell[$field]) as $onebased) {
                    $answerkey[] = [
                        'from' => ['col' => $c, 'row' => (int)$row],
                        'to' => ['col' => $c - 1, 'row' => $onebased - 1],
                    ];
                }
            }
        }

        return [$numcolumns, ['columns' => $columns, 'answerkey' => $answerkey], $imagerefs];
    }

    /**
     * Extract 1-based indexes from a string (e.g. "[1,3]", "1 3", "2").
     *
     * @param mixed $value
     * @return int[]
     */
    public static function parse_indices($value) {
        $out = [];
        if (!is_string($value) && !is_numeric($value)) {
            return $out;
        }
        if (preg_match_all('/\d+/', (string)$value, $m)) {
            foreach ($m[0] as $n) {
                $n = (int)$n;
                if ($n > 0) {
                    $out[] = $n;
                }
            }
        }
        return $out;
    }

    /**
     * Largest allowed import size in bytes.
     *
     * Based on the site setting moodlecourse | maxbytes (the default course upload
     * limit). In Moodle the value 0 means the site upload limit; the result never
     * exceeds the site or PHP upload limit.
     *
     * @return int
     */
    public static function get_max_bytes() {
        global $CFG;
        return (int)get_max_upload_file_size((int)($CFG->maxbytes ?? 0), (int)get_config('moodlecourse', 'maxbytes'));
    }

    /**
     * Normalise a relative path inside the package (without "..", "." and empty parts).
     *
     * @param string $path
     * @return string|null normalised path or null if the path is not allowed
     */
    public static function normalise_package_path($path) {
        if (!is_string($path) || $path === '' || strpos($path, "\0") !== false) {
            return null;
        }
        $parts = explode('/', str_replace('\\', '/', ltrim($path, '/\\')));
        foreach ($parts as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                return null;
            }
        }
        return implode('/', $parts);
    }

    /**
     * Import an uploaded .h5p from a Moodle draft file.
     *
     * The archive is not extracted as a whole: first the file size and the archive
     * listing are checked, then only h5p.json, content/content.json and the images
     * referenced by the cells are extracted. Limits:
     * - the size of the uploaded file and the total size of the extracted files do not exceed
     *   the value of get_max_bytes();
     * - the content folder (except content.json) has at most the number of cells + 1 files
     *   (the image of the task itself and the image of each cell).
     *
     * @param stored_file $file uploaded .h5p
     * @param int $cellimagesdraftid itemid of the cell images draft area
     * @param context $context form context
     * @return array [int $numcolumns, string $contentjson, string $instructions]
     * @throws moodle_exception if the file is not a valid H5P.ColumnConnector or exceeds the limits
     */
    public static function import_stored_file($file, $cellimagesdraftid, $context) {
        global $CFG, $USER;
        require_once($CFG->libdir . '/filelib.php');

        $maxbytes = self::get_max_bytes();
        if ($file->get_filesize() > $maxbytes) {
            throw new moodle_exception('h5pimporttoolarge', 'qtype_columnconnector', '', display_size($maxbytes));
        }

        $packer = get_file_packer('application/zip');
        $tmpdir = make_request_directory();
        $zippath = $tmpdir . '/package.h5p';
        $tmpdir .= '/extract';
        if (!$file->copy_content_to($zippath) || !mkdir($tmpdir)) {
            throw new moodle_exception('h5pimporterror', 'qtype_columnconnector');
        }

        // Archive listing: file name => extracted size.
        $list = $packer->list_files($zippath);
        if (!is_array($list)) {
            throw new moodle_exception('h5pimporterror', 'qtype_columnconnector');
        }
        $entries = [];
        foreach ($list as $info) {
            if (empty($info->is_directory)) {
                $entries[ltrim($info->pathname, '/')] = (int)$info->size;
            }
        }
        if (!isset($entries['h5p.json'], $entries['content/content.json'])) {
            throw new moodle_exception('h5pimporterror', 'qtype_columnconnector');
        }
        $unpacked = $entries['h5p.json'] + $entries['content/content.json'];
        if ($unpacked > $maxbytes) {
            throw new moodle_exception('h5pimportunpackedtoolarge', 'qtype_columnconnector', '', display_size($maxbytes));
        }
        self::extract_files($packer, $zippath, $tmpdir, ['h5p.json', 'content/content.json'], $maxbytes);

        $contentpath = $tmpdir . '/content/content.json';
        $h5pjsonpath = $tmpdir . '/h5p.json';
        if (!file_exists($contentpath) || !file_exists($h5pjsonpath)) {
            throw new moodle_exception('h5pimporterror', 'qtype_columnconnector');
        }

        $h5pjson = json_decode(file_get_contents($h5pjsonpath), true);
        if (!is_array($h5pjson) || ($h5pjson['mainLibrary'] ?? '') !== 'H5P.ColumnConnector') {
            throw new moodle_exception('h5pimportwrongtype', 'qtype_columnconnector');
        }

        $content = json_decode(file_get_contents($contentpath), true);
        if (!is_array($content)) {
            throw new moodle_exception('h5pimporterror', 'qtype_columnconnector');
        }

        [$numcolumns, $model, $imagerefs] = self::convert($content);

        // Limit on the number of files: the image of the task itself + the image of each cell.
        $numcells = 0;
        foreach ($model['columns'] as $column) {
            $numcells += count($column['cells']);
        }
        $maxfiles = $numcells + 1;
        $contentfiles = 0;
        foreach (array_keys($entries) as $name) {
            if (strpos($name, 'content/') === 0 && $name !== 'content/content.json') {
                $contentfiles++;
            }
        }
        if ($contentfiles > $maxfiles) {
            throw new moodle_exception('h5pimporttoomanyfiles', 'qtype_columnconnector', '', $maxfiles);
        }

        // Extract only the referenced images, if their total size fits within the limit.
        $onlyfiles = [];
        foreach ($imagerefs as $ref) {
            $path = self::normalise_package_path($ref['path']);
            if ($path === null || !isset($entries['content/' . $path]) || isset($onlyfiles['content/' . $path])) {
                continue;
            }
            $onlyfiles['content/' . $path] = true;
            $unpacked += $entries['content/' . $path];
        }
        if ($unpacked > $maxbytes) {
            throw new moodle_exception('h5pimportunpackedtoolarge', 'qtype_columnconnector', '', display_size($maxbytes));
        }
        if ($onlyfiles) {
            self::extract_files($packer, $zippath, $tmpdir, array_keys($onlyfiles), $maxbytes);
        }

        // Instructions for the learner: at the top level in 2.0, in the behaviour group in 1.3. They are
        // brought into the Moodle question text (see definition_after_data of the form).
        $instructions = '';
        if (isset($content['instructions']) && is_string($content['instructions'])) {
            $instructions = $content['instructions'];
        } else if (
            isset($content['behaviour']['instructions'])
                && is_string($content['behaviour']['instructions'])
        ) {
            $instructions = $content['behaviour']['instructions'];
        }

        // Save the image files into the cell images draft area and set cell.image.
        if ($imagerefs) {
            $fs = get_file_storage();
            $usercontext = context_user::instance($USER->id);
            foreach ($imagerefs as $ref) {
                $src = self::resolve_package_file($tmpdir . '/content', $ref['path']);
                if ($src === null) {
                    continue;
                }
                $filename = clean_param(basename($src), PARAM_FILE);
                if ($filename === '' || !file_mimetype_in_typegroup(mimeinfo('type', $filename), 'web_image')) {
                    continue;
                }
                // Avoid name conflicts in the draft area.
                if ($fs->file_exists($usercontext->id, 'user', 'draft', $cellimagesdraftid, '/', $filename)) {
                    $filename = uniqid() . '_' . $filename;
                }
                $filerecord = [
                    'contextid' => $usercontext->id,
                    'component' => 'user',
                    'filearea' => 'draft',
                    'itemid' => $cellimagesdraftid,
                    'filepath' => '/',
                    'filename' => $filename,
                ];
                $fs->create_file_from_pathname($filerecord, $src);
                $model['columns'][$ref['col']]['cells'][$ref['row']]['image'] = $filename;
            }
        }

        return [$numcolumns, json_encode($model), $instructions];
    }

    /**
     * Extract only the given files from the archive and check the actual total size.
     *
     * The sizes in the archive listing may be wrong, therefore the actual size of the whole
     * temporary folder is checked after extraction.
     *
     * @param file_packer $packer
     * @param string $zippath archive path
     * @param string $targetdir target folder
     * @param array $onlyfiles files to extract
     * @param int $maxbytes allowed total size
     * @throws moodle_exception if extraction fails or the size exceeds the limit
     */
    protected static function extract_files($packer, $zippath, $targetdir, array $onlyfiles, $maxbytes) {
        if ($packer->extract_to_pathname($zippath, $targetdir, $onlyfiles, null, true) !== true) {
            throw new moodle_exception('h5pimporterror', 'qtype_columnconnector');
        }
        $total = 0;
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($targetdir, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $item) {
            if ($item->isFile()) {
                $total += $item->getSize();
            }
        }
        if ($total > $maxbytes) {
            throw new moodle_exception('h5pimportunpackedtoolarge', 'qtype_columnconnector', '', display_size($maxbytes));
        }
    }

    /**
     * Find a file referenced in the H5P package, allowing only files inside the content folder of the package.
     *
     * Protects against paths like "../../config.php" and against absolute paths.
     *
     * @param string $basedir content folder of the extracted package
     * @param string $relpath relative path in content.json
     * @return string|null absolute path of the file or null if the file is not allowed
     */
    public static function resolve_package_file($basedir, $relpath) {
        $base = realpath($basedir);
        if ($base === false || !is_string($relpath) || $relpath === '' || strpos($relpath, "\0") !== false) {
            return null;
        }
        $candidate = realpath($base . DIRECTORY_SEPARATOR . ltrim($relpath, '/\\'));
        if ($candidate === false || !is_file($candidate) || !is_readable($candidate)) {
            return null;
        }
        if (strpos($candidate, $base . DIRECTORY_SEPARATOR) !== 0) {
            return null;
        }
        return $candidate;
    }
}
