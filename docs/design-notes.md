# Design notes for Sketch and Diagram

Reasons for design decisions that differ from what might be expected of a drawing plugin.

- **Drawings are stored as a vector model, not as SVG markup.** Each drawing is a list of shapes (kind, coordinates,
  colour, text) that the server validates value by value and converts to SVG itself. Nothing a browser sends can become
  markup, script or an external link, so no SVG sanitiser is needed. The ordered list also makes the replay of strokes
  possible.
- **Marks and comments use the manual grading of Moodle.** The annotation panel adds drawing and notes. The mark and the
  general comment stay in the standard form, so reports, regrading and the gradebook work as usual.
- **Annotations are made on finished attempts only.** Teachers cannot write on a drawing a student is still working on.
- **Annotations are backed up with the question.** Moodle gives question types a backup hook on the question, not on
  attempts. Passes are therefore written with their question (only with user data, and only for attempts in the course
  being backed up), kept aside during restore, and attached in the after-restore phase, once the attempts exist and
  their new ids are known. Passes whose attempt or author is not part of the restore are left out rather than attached
  to the wrong place.
- **Passes of other graders appear with *Refresh*, not immediately.** Each pass belongs to one teacher, and saves carry
  a modification time, so nothing is overwritten.
- **Orphaned passes are removed by a scheduled task.** It runs once a day and deletes passes whose attempt no longer
  exists.
