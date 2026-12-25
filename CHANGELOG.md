<!-- Copyright 2026 Fliega (https://github.com/Fliega). GNU GPL v3 or later. -->
# Changelog

## 1.0.4 (2026-12-25)

- A question can be restored with the command line tools of Moodle. Restoring stopped with "Class qtype_sketch not found" before.
- Notes on a drawing may contain text such as "n<30".
- Teachers see the model answer while they grade, also when the review options hide the right answer.
- One long stroke is kept, up to the size limit of the whole drawing.
- An answer that was not changed is no longer saved as a new one when the page prints it differently.
- Layout: drawings and their tools never widen the page of a quiz, and small labels and buttons are larger.

## 1.0.3 (2026-12-23)

Security release. Updating is recommended for every site.

- In activities with separate groups, teachers without access to all groups can load, save and delete annotation passes only for students of their own groups, as in the quiz itself.
- Checking a broken drawing path no longer takes very long. A prepared answer could keep the server busy.
- The web service that lists annotation passes names the capability it needs (it was already checked).
- Tests load the question engine helpers they use, and the template of a pass is valid on its own.

## 1.0.2 (2026-12-12)

- Fixed: Fit could keep resizing the drawing, or jump back to 100 %, with classic scrollbars (Windows). Fit now stays fitted, and scrollbars appearing no longer count as a layout change.

## 1.0.1 (2026-12-12)

- Fixed: starting or saving an annotation pass failed with a type error ("must be of type int, string given").
- Drawings larger than the available space open in a scrollable window instead of being shrunk below 75 %.
- Move view tool, Space or middle-button dragging, two-finger pan and pinch zoom, Ctrl and wheel zoom, and a Fit button.
- Navigator in the corner showing the visible part of a large drawing.
- The view adapts when the quiz navigation drawer or another page drawer opens or closes.
- Review pages get the same zoom, Fit, Move view and full screen controls.

## 1.0.0 (2026-12-11)

First release for Moodle 5.0 to 5.3.

- Vector drawing question with pen (pressure), highlighter, rubber, object eraser, line, arrow, rectangle, ellipse, text and symbols.
- Auto-beautify, snap to grid, zoom from 50 % to 300 %, full screen.
- Blank, grid, dotted and lined paper; background image; model solution.
- Site and question level tool governance.
- Quiz autosave integration and local draft recovery.
- "Each attempt builds on the last" support with a faint previous drawing.
- Multi-teacher annotation passes with pins, notes, layer visibility and conflict detection.
- Model comparison slider and stroke replay for graders.
- Events, privacy provider, backup and restore of questions and annotation passes, Moodle XML import and export, cleanup task.
