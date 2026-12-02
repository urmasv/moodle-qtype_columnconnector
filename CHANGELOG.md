# Changelog

All notable changes are recorded in this file.
The dates follow the version stamp in `version.php` (YYYYMMDD).

## 1.2.4 — 2026-12-02

- Tests: the coverage information of the PHPUnit test classes is now given as `@covers`
  tags in the class docblock instead of PHPUnit attributes, so that the code checker
  passes on Moodle 4.1 and 4.5 (PHPUnit 9) as well as on Moodle 5.x.
- No code or database changes.

## 1.2.3 — 2026-12-02

- Review: formulas in "The correct answer is" are now rendered like in the cells,
  not shown as raw code (the text is passed through the Moodle filters, e.g. MathJax).
- Code comments, PHPDoc, database field descriptions (`db/install.xml`), test texts and
  the sample questions translated into English, following the Moodle coding style
  (English for all code, comments and documentation). The sample file was renamed from
  `samples/columnconnector-naidised.xml` to `samples/columnconnector-samples.xml`.
- The JavaScript build files (`amd/build`) rebuilt with Moodle's grunt, because the
  header comment and the source maps contain the source comments; the code itself is
  unchanged.
- This changelog translated into English.
- No database changes.

## 1.2.2 — 2026-12-01

- Preparation for Moodle Marketplace: the Marketplace package contains only the
  English language pack (`lang/en`); translations are managed in Moodle's translation
  tool AMOS. The German, Spanish, French, Russian and Ukrainian language packs were
  removed from the GitHub repository; the Estonian language pack (`lang/et`) stays on GitHub.
- `README.md` is now in English; the Estonian guide is in the file `README.et.md`.
- No code or database changes.

## 1.2.1 — 2026-10-27

- Regrading: cells now have persistent ids that are kept when cells are edited and
  moved. Regrading with another version is allowed only if every column has the same
  cells in the same order (correcting the cell content is allowed).
  New cells and cells replaced on import (XML, H5P) get a new random id.
  The upgrade script and restoring old backups derive the id from the cell content, so
  reordering of old versions that were converted separately can be detected. Position-based
  ids (`c0r0` etc., release before 1.2.1) are not treated as an identity; for them
  the cell content is compared.
- The restore identity comparison leaves out the cell ids, so questions with identical
  content and the content of old backups are linked to existing questions as before.
- The upgrade script and restore also fix cell ids that are duplicated within a column or
  malformed (e.g. from a corrupted backup), as a normal save does.
- The grading settings check is shared by the form, saving and XML import
  (signs of the points, number of columns, empty columns, empty answer key); an invalid import
  is rejected with an error message (also a number of columns outside the allowed range, which is not clamped silently).
- The cell content (incl. hyperlinks) is no longer inside the button: the cell has a separate
  selection button, and links are independent controls.
- `get_random_guess_score()` returns `null` (the score of a random guess cannot be
  estimated reasonably).
- Restore: `convert_backup_to_questiondata()` brings the data of older backups
  (cells without ids, separate instructions) into the same form that is saved on restore, so
  that repeated restores do not create duplicates in the question bank. Added tests for
  repeated restores with a shared question (also with an old-format backup).
- Statistics: for every cell pair both connected and unconnected responses
  (and attempts without a response) are now counted; added a response analysis test with real attempts.
- H5P import: the size of the uploaded file and the total size of the extracted files are limited
  by the site setting `moodlecourse | maxbytes` (0 = the site upload limit); only h5p.json,
  content/content.json and the referenced images are extracted from the archive; the content folder
  may contain at most the number of cells + 1 files.

## 1.2.0 — 2026-10-27

Security
- H5P import: the path of an image file must stay inside the `content` folder of the package
  (previously server files could be read with a `../` path); only web images are imported.
- Cell HTML is cleaned on save and on display; the editor cleans the HTML before
  displaying it (scripts, event attributes and `javascript:` links are removed).
- An image URL must be an `http(s)` address.
- The answer key is no longer sent to the browser: the correctness of the lines is computed on the server, and
  the missing connections are sent only if the right answer may be shown.

Fixes
- In adaptive mode the question stays editable after "Check".
- The form requires at least one correct connection and checks the signs of the points.
- On Moodle XML import, connections to missing cells are dropped from the answer key.
- Removed the unused field "instructions" (the upgrade script moves the instructions into the question text
  if it is empty); XML import and restoring old backups do the same.
- Removed redundant file restoring from restore; core restores the cell images itself.
- Statistics response analysis: `get_possible_responses()` and `classify_response()`.
- Accessibility: removing a connection with the keyboard (selecting the same pair again),
  Escape cancels the selection, screen reader announcements and a text summary in review,
  image cells without a name get a position-based name.
- The container id is unique (`get_outer_question_div_unique_id()`); the settings are passed
  to JavaScript as a data attribute (Moodle's `js_call_amd` size limit).
- The editor link dialog is inside the form (not `window.prompt()`).
- The renderer uses `$this->page`, not the global `$PAGE`.

Compatibility and quality
- Tested locally on Moodle 5.3+ (PHP 8.3, PostgreSQL 17) and Moodle 4.5;
  `$plugin->supported = [401, 503]`.
- Coding standard (moodle, moodle-extra), PHPDoc, ESLint and Stylelint without errors;
  JavaScript built with Moodle's grunt together with source maps.
- Unit tests fixed and extended (question, question type, walkthroughs in different
  behaviours, H5P import, backup and restore).
- GitHub CI setup: Moodle 4.1, 4.5, 5.0 and 5.3 (5.3 with PHP 8.3 and 8.4 and PostgreSQL 17).

## 1.1.1 — 2026-06-28

- The H5P import now reads both the new **H5P.ColumnConnector 2.0** format
  (dynamic `columns` list, `image` object with the fields `file`/`imageExtra`/`position`/
  `size`/`align`, `correctToPrevious`) and the old 1.3 format.
  Both uploaded images and images referenced by URL are brought along on import.

## 1.1.0 — 2026-06-27

- In-form **"Import from H5P"** (.h5p) directly on the question creation/editing
  form: the file is extracted, and the content (columns, cells, connections, images)
  is loaded into the visual editor. Does not use AJAX.

## 1.0.x — 2026-06

- Number of columns/rows raised from 2–4 to **2–7**.
- Cell images: **upload** with the Moodle file manager (in addition to an external
  URL), image **size** (small/medium/large) both above the text and on the
  left, image **position** (above the text / left of the text) and **alignment**
  (left/centre) for an image above the text.
- Rich text tools for the cell text (bold/italic/underline, lists,
  link, alignment).
- Coloured lines in review: correct (blue), incorrect (red) and
  optional display of missing connections (amber).
- Lines are redrawn when the width of the work area changes (collapsing the course index/
  block drawer) using `ResizeObserver`.
- **7 language files**: et, en, de, fr, es, ru, uk.
- Own icon (`pix/icon.svg`).

## 1.0.0

- First port of H5P.ColumnConnector as a Moodle question type: data model,
  grading formula, interactive line drawing (student), visual editor
  (teacher), Moodle XML import/export, backup/restore, unit tests.
