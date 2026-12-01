# Column connector (qtype_columnconnector)

*English · [Eesti keeles](README.et.md)*

A Moodle question type where the learner **connects cells in neighbouring
columns with lines**. There are 2–7 columns (or rows); each cell may contain
rich text and an image. The answer is graded against the correct connections
defined by the author. The behaviour mirrors the H5P content type
**H5P.ColumnConnector**.

## Features

- **2–7 columns/rows** (vertical or horizontal layout).
- **Visual authoring editor**: column titles, adding/removing/reordering
  cells, choosing the correct connections with checkboxes.
- **Rich text** in cells (bold, italic, underline, lists, link, alignment).
- **Cell images**: upload with the Moodle file manager or use an external URL;
  image size (small/medium/large), position (above the text / left of the
  text) and alignment (left/centre) for an image placed above the text.
- **Grading** with separate points for correct, incorrect and missing
  connections; coloured lines in review and optional display of missing
  connections.
- **H5P import** directly on the form: load an existing `.h5p`
  (H5P.ColumnConnector 1.3 **and** 2.0) into the editor.
- **Languages**: the English language pack is included; translations are
  maintained in Moodle's translation tool AMOS
  ([lang.moodle.org](https://lang.moodle.org/)). The GitHub repository also
  contains the Estonian language pack.

## Requirements

- Moodle 4.1 to 5.3 (`$plugin->requires = 2022112800`, `$plugin->supported = [401, 503]`).
- PHP according to the Moodle version: Moodle 4.1 PHP 7.4–8.1, Moodle 4.5 PHP 8.1–8.3,
  Moodle 5.0–5.1 PHP 8.2+, Moodle 5.2–5.3 PHP 8.3–8.4.
- The Moodle 5.3 database requirements also apply here (e.g. PostgreSQL 17, MariaDB 11.4, MySQL 8.4).

## Installation

1. Copy the plugin folder named `columnconnector` into the question types folder:
   - Moodle 5.1 and later: `public/question/type/columnconnector`
     (so that the file is `public/question/type/columnconnector/version.php`);
   - Moodle 4.1–5.0: `question/type/columnconnector`.
2. Sign in as an administrator and run the database upgrade
   (Site administration → Notifications) or `php admin/cli/upgrade.php`.
3. When upgrading, purge the caches (Site administration → Development → Purge caches).

When installing from a ZIP file (Site administration → Plugins → Install plugins), Moodle
renames the archive's root folder itself according to `version.php`, so the
`moodle-qtype_columnconnector-main.zip` downloaded from GitHub also works.

## Upgrading from version 1.1

The separate “Instructions for the learner” field has been removed – the instructions belong
in the question text. The upgrade script moves existing instructions into the question text
if the question text is empty; otherwise the question text is left unchanged. The same is done
when importing old Moodle XML files and when restoring old backups.

## Usage

Add a new **“Column connector”** question to the question bank. Set the number of
columns and the layout, fill in the column titles and cells, and on each cell in
columns 2–7 mark the correct connections to the cells of the previous column
(at least one connection is required).
Optionally import the content from an existing `.h5p` file with the **“Import from H5P”**
field (an administrator must enable it in the plugin settings).

The learner selects a cell and then a cell in a neighbouring column. Selecting the same pair
again removes the connection; a connection can also be removed by clicking the line.
Everything also works with the keyboard (Tab, Enter/Space, Escape cancels the selection),
and changes are announced to screen readers.

In review, the correctness of the learner's lines is shown according to the quiz review
option “Whether correct”. Missing correct connections are shown only if both the quiz review
option “Right answer” and the question setting “Show missing connections” are enabled.

## Grading

    points   = correct × correctpoints + incorrect × incorrectpoints
               + missing × missingpoints
    points   = max(0, points)
    fraction = points / (total_correct × correctpoints)   (0..1)

The points for a correct connection must be greater than zero; the points for an incorrect
and a missing connection must be zero or negative.

Connections are direction-independent (A–B = B–A); duplicates are ignored.
The display order of the cells is shuffled at the start of each attempt;
grading uses the stable cell indices, so shuffling does not affect the result.

## Regrading and statistics

Each cell has a persistent id that is kept when the cell is edited or moved. Regrading
a quiz with a new version of the question is allowed only if every column has the same
cells in the same order; correcting cell content and the correct connections is allowed.

In the response analysis, every cell pair of neighbouring columns is a separate part,
counting how many learners connected that pair and how many left it unconnected.

## Sample questions

`samples/columnconnector-naidised.xml` contains sample questions in Moodle XML
format (import them into the question bank).

## Licence

GNU GPL v3 or later — see [LICENSE](LICENSE).

## Author

© 2026 Urmas Vessin. The behaviour and data model are derived from the H5P content type H5P.ColumnConnector.
