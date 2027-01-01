<!-- Copyright 2026 Fliega (http://fliega.com). GNU GPL v3 or later. -->
# Changelog

## 1.0.7 (2027-01-01)

Fixed for students:

- Firefox: a label was lost when the next one was started before the first was confirmed.
- Zooming with two fingers left a label field, a symbol or a pin where the first finger had touched.
- A finger that was lifted outside of the drawing turned the next touch into a zoom.
- The page scrolled while the space bar was held to move the view, and the view went on moving after a change of the window.
- A drawing from before the size limit was lowered could not be made smaller: every change was refused.
- Drawings of more than 4 MB, which the server cannot read, are refused also when the size limit is set higher.

Fixed for teachers:

- After the session had ended, the page with the notes could end a new login in another tab. It now sends nothing while it
  is in the background.
- Error messages showed program lines. They now say in plain words what was not saved and why.
- A pass that could not be deleted lost the changes that were not saved yet. Deleting a pass somebody else had deleted ended
  in an error.
- Two quick clicks on the delete button opened two questions.
- After *Refresh annotations*, a hidden pass was shown as visible on its button, and text typed in that moment was lost.
- The hint in the field for notes was cut off at its first quotation mark.
- Restore: unknown paper and tools in a backup edited by hand are replaced.

## 1.0.6 (2026-12-27)

- Marking: a click on *New annotation pass* or *Refresh annotations* right after the page had opened was lost on slow connections. The two
  buttons can be used only once the page is ready for them.
- All browser tests also run in Firefox now.

## 1.0.5 (2026-12-26)

Fixed for students:

- Strokes drawn after the last autosave of the quiz were lost when the page was reloaded: the copy in the browser was thrown away as soon as the server had stored anything. The newer copy is now restored.
- A drawing was lost when *Next* or *Finish attempt* was pressed without a connection or after the session had ended, because the copy was deleted before the server had the drawing. It now stays until the drawing has arrived, also after logging in again.
- Strokes that were deleted on a second device came back when the attempt was opened again on the first one, because of the copy in its browser. The copy is now ignored when the server has an answer that is newer.
- The copy in the browser is deleted as soon as the next page shows that the drawing has arrived. Until now it stayed until the question or its review was opened again. Moodle asks for this with one query per page until the attempt is finished, for a day at most.
- With a pen, nothing was drawn while the palm rested on the screen.
- With automatic correction switched on, a very long stroke (about 100,000 movements and more) disappeared.
- Drawings with more than 5,000 shapes were cut without a message. The last change is now refused, as at the size limit.
- A text label whose last emoji was cut off by the length limit made the whole drawing unreadable for the server.

Fixed for teachers:

- The editing form of a question showed all tools as switched on, also those the teacher had switched off. Saving the question for any other reason then offered all tools to the students. Please check the tools of questions that were edited after they had been restricted: the plugin cannot tell this from an intended change.
- Notes on a drawing were lost without a warning when the server did not answer or the session had ended. The pass now shows "Not saved", keeps the change, tries again and tells the reason.
- Changes made while an earlier one was still being saved ended in the message "Changed elsewhere", although nobody else had changed the pass.
- With a slow server and several quick changes, a pass could still end in "Changed elsewhere", and the last text was not saved.
- Notes written just before the page was closed were not saved.
- A pass over the size limit was stored as an empty drawing. It is now refused, and the stored one stays.
- When an administrator lowered the maximum drawing size, larger drawings that were already stored were no longer shown. The limit now only applies to new drawings, and the server checks it too.
- Editing a question also switched on the tools that the administrator hides at the moment. The earlier choice is kept.
- Privacy: the settings an author chose last for new questions (default mark, size, paper, previous attempt) are named in the privacy registry and included in data exports. They were missing in both.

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
