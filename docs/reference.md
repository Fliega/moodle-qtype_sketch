# Sketch and diagram: reference

## Features

### Drawing

- Pen with pressure for styluses, highlighter, rubber, object eraser, line, arrow, rectangle, ellipse, text labels and a
  symbol palette
- The rubber removes parts of strokes, shapes and labels drawn before it, without affecting what is drawn later
- Automatic correction of rough lines, boxes and circles to clean shapes, and snapping to a 25 px grid
- Blank, grid, dotted or lined paper, optionally with a background image provided by the teacher
- Drawing areas from 200 to 4000 px in width and height, with zoom from 25% to 300%, a navigator and full screen
- A copy of the drawing in the browser that restores it after a reload or an interrupted connection
- With *Each attempt builds on the last*, a new attempt starts with the previous drawing, which can also be shown
  faintly in the background

### Grading

- Annotation passes: each grader draws in a separate layer with numbered pins and notes, so that several teachers can
  mark the same attempt
- Layers can be hidden, and students see them on review
- Comparison of the model solution with the drawing of the student, and replay of the strokes in their original order

### Administration

- Drawing tools can be limited for the site and for each question
- Changes to annotations appear in the logs of the quiz

## Compatibility

| | |
| --- | --- |
| Component | `qtype_sketch` |
| Install path | `question/type/sketch` |
| Moodle | 5.0 to 5.3 LTS |
| PHP | 8.2 or later, as required by the Moodle release |
| Databases | PostgreSQL and MariaDB (tested) |
| Release | 1.0.6 (stable) |
| Dependencies | None |

The browser has to support Pointer Events, as all current browsers do. Pen pressure needs a stylus and a browser that
reports it.

## Installation

1. Download the ZIP file from the [releases page](https://github.com/Fliega/moodle-qtype_sketch/releases) and upload it
   under *Site administration > Plugins > Install plugins*. Alternatively, copy the plugin to `question/type/sketch`
   (`public/question/type/sketch` in Moodle 5.1 and later).
2. Open *Site administration > Notifications* and complete the installation.

Before the plugin can be uninstalled, all questions of this type have to be deleted. The annotations are removed with
the plugin.

## Configuration

*Site administration > Plugins > Question types > Sketch and diagram*

| Setting | Default | Purpose |
| --- | --- | --- |
| Tools teachers may offer | All | Tools switched off here disappear from every question |
| Symbol palette | Ω Σ θ μ ∫ → ° π Δ ≈ ≤ ≥ √ ± | Up to 24 symbols |
| Maximum drawing size | 512 KB | Largest stored drawing. A dense diagram takes about 50 to 150 KB. |
| Local draft saving | 2 seconds | When the copy in the browser is written. *Off* disables it. |
| Default width and height | 900 × 600 px | For new questions |

## Quick start

1. In a question bank, add a question of type *Sketch and diagram*.
2. Choose the drawing size and paper, and optionally upload a background image and a model solution.
3. Deselect tools that students should not have for this question.
4. Add the question to a quiz. After the attempt, open the manual grading page of the quiz, start an annotation pass,
   and enter the mark and comment as usual.

## Capabilities

| Capability | Default roles | Purpose |
| --- | --- | --- |
| `qtype/sketch:annotate` | Non-editing teacher, editing teacher, manager | Create and edit own annotation passes on finished attempts |
| `qtype/sketch:deleteanyannotation` | Editing teacher, manager | Delete annotation passes of other graders |

## Web services

Three AJAX functions serve the grading view. They need a login session and `qtype/sketch:annotate` in the context of the
quiz. With separate groups, they also need a group in common with the student or `moodle/site:accessallgroups`.
Parameters, responses and errors are described in [Web services](web-services.md).

| Function | Purpose |
| --- | --- |
| `qtype_sketch_get_annotations` | List the annotation passes on an attempt |
| `qtype_sketch_save_annotation` | Create or update a pass |
| `qtype_sketch_delete_annotation` | Delete a pass |

## Security and privacy

- Drawings are stored as a list of shapes that the server validates and converts to SVG itself. Markup sent by a browser
  is never stored or displayed.
- Drawings of students are question responses and are handled by the question engine and the quiz.
- The plugin stores annotation passes: the teacher who wrote them, their drawing and notes, on the attempt of a student.
  The Privacy API exports and deletes them for both the teacher and the student.
- The settings an author chose last for new questions are kept as user preferences and are part of data exports.
- A copy of an unfinished drawing is kept in the browser of the student unless *Local draft saving* is off. It is deleted
  on the next page of the site after the drawing has arrived on the server, when another person opens a question of
  this type in the same browser, or when the student opens one more than a day later.

## Backup and restore

Questions are included in backups and can be exchanged as Moodle XML. Course backups with user data also contain the
annotation passes and restore them to the restored attempts with their authors. Passes whose attempt or author is not
part of the restore are left out.

## Known limitations

- The Moodle App is not supported. It shows its standard message for unsupported question types and offers to open the
  quiz in the browser.
- Pen pressure depends on the device and browser; mouse and touch draw with a constant width.
- Drawings are limited by the maximum drawing size of the site. When it is reached, the last stroke is refused and the
  student is told why.
- Annotation passes of other graders appear after *Refresh*, not immediately.
- Drawings are graded manually. There is no automatic grading.

## Roadmap

- Moodle App support for drawing and review
- Lasso selection and moving of shapes
- Criteria linked to pins, similar to a rubric
- Export of an annotated attempt as PDF
