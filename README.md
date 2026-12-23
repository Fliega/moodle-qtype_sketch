<!-- Copyright 2026 Fliega (https://github.com/Fliega). GNU GPL v3 or later. -->
# Sketch and diagram

A drawing question type for Moodle: students answer with a vector sketch, teachers mark it up.

![Moodle 5.0 to 5.3](https://img.shields.io/badge/Moodle-5.0%20to%205.3-f98012)
![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777bb4)
[![Moodle Plugin CI](https://github.com/Fliega/moodle-qtype_sketch/actions/workflows/ci.yml/badge.svg)](https://github.com/Fliega/moodle-qtype_sketch/actions/workflows/ci.yml)
![License GPL v3](https://img.shields.io/badge/license-GPL%20v3-blue)

Circuits, free-body diagrams, graphs, molecules, maps, labelled anatomy: a lot of what students should be able to do is easier to draw than to type. `qtype_sketch` gives them a drawing area inside the quiz page, with pen and stylus pressure, shapes, labels and symbols. Teachers mark the drawing by hand, annotate it in their own layer with pins and notes, and compare it with a model solution.

Everything runs in the Moodle page itself, with no iframe, no external scripts and no third-party libraries, so it works on locked-down exam networks.

## Features

- **Drawing tools.** Pen with pressure for styluses (Apple Pencil, Surface Pen, Wacom), highlighter, rubber, object eraser, line, arrow, rectangle, ellipse, text labels and a symbol palette (Ω Σ θ μ ∫ → ° and your own).
- **Rubber that really cuts.** The rubber removes parts of strokes, shapes and labels drawn before it, without touching what is drawn later.
- **Auto-beautify and snap to grid.** Rough lines, boxes and circles become clean shapes; points snap to a 25 px grid.
- **Paper and background.** Blank, grid, dotted or lined paper, optionally under a teacher's background image. Any size from 200 to 4000 px.
- **Works on any screen.** A drawing larger than the space opens in a scrollable window with a navigator. Move it with the Move view tool, Space-drag or two fingers; zoom from 25 % to 300 % with pinch, Ctrl and wheel or the buttons, or press Fit. The view follows the quiz navigation drawer as it opens and closes, and full screen is one click away.
- **No lost work.** Every change goes into the quiz's own autosave. A copy is also kept in the browser, so a reload or a dropped connection restores the drawing.
- **Each attempt builds on the last.** The new attempt starts with the previous drawing, which can also be shown faintly underneath.
- **Tool governance.** The site decides which tools exist, each question decides which of those students get.
- **Annotation passes.** Each grader draws in their own layer with numbered pins and notes, so several teachers can mark the same attempt without overwriting each other. Layers can be hidden; students see them on review.
- **Model comparison and stroke replay.** Blend the model solution with the student's drawing, and replay the drawing in the order it was made.
- **Backups keep the feedback.** With user data, course backups carry the annotation passes and restore them onto the restored attempts, with their authors.
- **Logged and private.** Annotation changes appear in the quiz logs; the privacy provider covers both the teacher and the student.

## Use cases

- Electrical engineering: draw the circuit, mark current direction, compute I. Graders pin the missing ground connection.
- Physics: free-body diagrams with arrows and labelled forces on a dotted grid.
- Mathematics: sketch the graph of a function on grid paper; replay shows whether the asymptotes were drawn first.
- Biology and geography: label a diagram or map provided as background image.
- Language courses: draw and label a scene described in the target language.

## Screenshots

Student attempt with the symbol palette and snap to grid:

![Student attempt](docs/screenshots/attempt.png)

Grading with two annotation passes and the model comparison:

![Grading](docs/screenshots/grading.png)

Student review with the teachers' feedback:

![Review](docs/screenshots/review.png)

## Requirements

- Moodle 5.0, 5.1, 5.2 or 5.3.
- PHP 8.2 or later, as required by Moodle.
- A browser with Pointer Events (all current browsers). Pen pressure needs a stylus and a browser that reports it.

No other plugins or PHP extensions are needed.

## Installation

1. Copy the plugin to `question/type/sketch`. On Moodle 5.1 and later that is `public/question/type/sketch`.
2. Visit *Site administration > Notifications*, or run `php admin/cli/upgrade.php`.
3. Optional: review *Site administration > Plugins > Question types > Sketch and diagram*.

### Quick start

1. In a question bank, add a question of type *Sketch and diagram*.
2. Choose the drawing size and paper, optionally upload a background image and a model solution.
3. Untick tools students should not have for this question.
4. Add the question to a quiz. After the attempt, grade it on the quiz's manual grading page: start an annotation pass, draw, pin, write notes, then enter the mark and comment as usual.

### Settings

| Setting | Default | Purpose |
|---|---|---|
| Tools teachers may offer | all | Tools switched off here disappear from every question. |
| Symbol palette | Ω Σ θ μ ∫ → ° π Δ ≈ ≤ ≥ √ ± | Up to 24 symbols. |
| Maximum drawing size | 512 KB | Largest stored drawing; a dense diagram takes 50 to 150 KB. |
| Local draft saving | 2 s | When the browser copy is written; Off disables it. |
| Default width and height | 900 × 600 | For new questions. |

### Uninstalling

Uninstall from *Site administration > Plugins > Plugins overview*. Questions of this type must be deleted first, as for any question type. The annotation table is removed with the plugin.

## Capabilities

| Capability | Default | Allows |
|---|---|---|
| `qtype/sketch:annotate` | Teacher, Non-editing teacher, Manager | Create and edit own annotation passes on finished attempts. |
| `qtype/sketch:deleteanyannotation` | Teacher, Manager | Delete other graders' passes. |

## Web services

Three AJAX functions serve the grading view. They need a normal login session and `qtype/sketch:annotate` in the quiz context and, with separate groups, a group in common with the student or `moodle/site:accessallgroups`; there is no external consumer, so the plugin creates no service, user or token.

| Function | Purpose |
|---|---|
| `qtype_sketch_get_annotations(questionattemptid)` | Lists the passes on an attempt. |
| `qtype_sketch_save_annotation(questionattemptid, annotationid = 0, drawing = null, notes = null, color = null, expectedmodified = 0)` | Creates a pass (`annotationid` 0) or updates the parts that are not null. With `expectedmodified`, a pass changed elsewhere in the meantime is refused with `errorconflict`. |
| `qtype_sketch_delete_annotation(annotationid)` | Deletes a pass: the author, or `deleteanyannotation`. |

Example response of `qtype_sketch_save_annotation`:

```json
{"id": 31, "userid": 7, "fullname": "Dr. Lena Weber", "color": "#d93025",
 "drawing": "{\"v\":1,\"items\":[{\"id\":\"r3\",\"k\":\"pin\",\"t\":3,\"x\":372,\"y\":112,\"n\":1}]}",
 "notes": "#1: Masseverbindung fehlt.", "timecreated": 1797017000, "timemodified": 1797017042,
 "timestr": "11/12/26, 21:44", "canedit": true, "candelete": true}
```

Errors: `errornoattempt`, `errornotfinished` (the attempt is still being answered), `errornoannotation`, `errornotowner`, `errorconflict`, and the standard capability errors.

## Privacy

Student drawings are question responses and are handled by the question engine and the quiz. This plugin stores annotation passes: the teacher who wrote them, their drawing and notes, on a student's attempt. The privacy provider exports and deletes them for both the teacher and the student.

## Design notes

Some choices differ from what a drawing plugin might be expected to do. They are deliberate.

- **Drawings are stored as a vector model, not as SVG markup.** Each drawing is a list of shapes (kind, coordinates, colour, text) that the server validates value by value and turns into SVG itself. Nothing a browser sends can become markup, script or an external link, so no SVG sanitiser is needed. The ordered list also makes stroke replay possible.
- **Marks and comments use Moodle's manual grading.** The annotation panel adds drawing and notes; the mark and the general comment stay in the standard form, so reports, regrading and gradebook work as usual.
- **Annotations are made on finished attempts only.** Teachers cannot write on a drawing a student is still working on.
- **Annotations travel with the question in backups.** Moodle gives question types a backup hook on the question, not on attempts. Passes are therefore written with their question (only with user data, and only for attempts in the course being backed up), parked during restore, and attached in the after-restore phase, once the attempts exist and their new ids are known. Passes whose attempt or author is not part of the restore are left out rather than attached to the wrong place.
- **Other graders' passes appear with Refresh**, not live. Each pass belongs to one teacher, and saves carry a modification time, so nothing is overwritten.

## Known limitations

- **No Moodle App support yet.** The app shows its standard message for unsupported question types and offers to open the quiz in the browser.
- Pen pressure depends on the device and browser; mouse and touch draw at a constant width.
- Drawings are limited by the site's maximum drawing size. When it is reached the last stroke is refused and the student is told why.

## Roadmap

- Moodle App support for drawing and review.
- Lasso selection and moving of shapes.
- Rubric-style criteria linked to pins.
- Export of an annotated attempt as PDF.

## Contributing

Issues and pull requests are welcome. Please run `moodle-plugin-ci` locally (phpcs, phpdoc, mustache, grunt, PHPUnit and Behat) and keep `amd/build` in sync with `grunt amd`.

## License

GNU GPL v3 or later. Copyright 2026 Fliega ([github.com/Fliega](https://github.com/Fliega)).

Use at your own risk.
