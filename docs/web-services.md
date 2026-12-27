# Web services of Sketch and Diagram

Three AJAX functions serve the grading view. They need a normal login session and `qtype/sketch:annotate` in the context
of the quiz and, with separate groups, a group in common with the student or `moodle/site:accessallgroups`. There is no
external consumer, so the plugin creates no service, user or token.

| Function | Purpose |
| --- | --- |
| `qtype_sketch_get_annotations(questionattemptid)` | Lists the passes on an attempt |
| `qtype_sketch_save_annotation(questionattemptid, annotationid = 0, drawing = null, notes = null, color = null, expectedmodified = 0)` | Creates a pass (`annotationid` 0) or updates the parts that are not null. With `expectedmodified`, a pass changed elsewhere in the meantime is refused with `errorconflict`. A repeated request with the drawing and the notes that are already stored is accepted. |
| `qtype_sketch_delete_annotation(annotationid)` | Deletes a pass. Allowed for the author, or with `qtype/sketch:deleteanyannotation`. |

Example response of `qtype_sketch_save_annotation`:

```json
{"id": 31, "userid": 7, "fullname": "Dr. Lena Weber", "color": "#d93025",
 "drawing": "{\"v\":1,\"items\":[{\"id\":\"r3\",\"k\":\"pin\",\"t\":3,\"x\":372,\"y\":112,\"n\":1}]}",
 "notes": "#1: Masseverbindung fehlt.", "timecreated": 1797017000, "timemodified": 1797017042,
 "timestr": "11/12/26, 21:44", "canedit": true, "candelete": true}
```

Errors: `errornoattempt`, `errornotfinished` (the attempt is still being answered), `errornoannotation`,
`errornotowner`, `errorconflict`, `toolarge` (the drawing is over the limit of the site), and the standard capability errors.
