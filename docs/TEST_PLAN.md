# Test plan

Tester: ______  Date: ______  Version: ______  Moodle: ______  Database: ______  Browser: ______

## Setup

- Moodle 5.0 to 5.3, PostgreSQL or MariaDB, on a site that is only for testing
- The plugin in `question/type/sketch` (from Moodle 5.1 on `public/question/type/sketch`) and installed under
  *Site administration > Notifications*
- *Site administration > Development > Debugging* on DEVELOPER, and `composer install` in the folder of Moodle. The
  script below needs both.
- Chrome, Edge, Firefox or Safari with a mouse; a tablet with a pen for the cases about touch and pen
- Settings of the plugin at their defaults: all tools, 512 KB, draft saving after 2 seconds. Autosave of the quiz: 1 minute.

From the folder of Moodle (below `public` from Moodle 5.1 on):

```bash
php question/type/sketch/tests/real/seed.php --students=300 --password=choose-one
```

The script takes about half a minute. It prints the addresses of the quizzes and the names of the people. Delete the
course afterwards to remove everything except the people.

## Test data

| Data | Content |
|---|---|
| Students | 300 with names such as `<b>Ann</b>`, D'Arcy, 李 and Мария in six separate groups; every fiftieth is in no group |
| `...teacher`, `...tutor`, `...nogroup` | teacher; non-editing teacher in the group `Lab "B" & <i>co</i>`; non-editing teacher without a group |
| Quiz "Sketch: one attempt" | 4 questions, one finished attempt per student, two of three are marked |
| Quiz "Sketch: each attempt builds on the last" | the same questions; a new attempt starts with the last drawings |
| Drawings | 10 % empty, 20 % with three shapes, the others with 40 to 90 strokes, one of twenty about 400 KB |
| Notes on drawings | every fifth attempt, question 1, one pass each of teacher and tutor, with `p<0.05 & n<30` |

| Question | Content |
|---|---|
| 1 "Ohm circuit" | 900 × 600, all tools |
| 2 "Site plan" | 2400 × 1600, background image and model solution |
| 3 "Ages A & B: p<0.05" | 400 × 300, blank paper |
| 4 "Free fall" | only Pen, Line, Text and Object eraser |

## Automatic tests

| What | Command | Passed when |
|---|---|---|
| Unit tests | `vendor/bin/phpunit --testsuite qtype_sketch_testsuite` | no failures, no deprecations |
| One test | `vendor/bin/phpunit --filter test_repeated_request` | no failures |
| Browser tests | `php admin/tool/behat/cli/run.php --tags=@qtype_sketch` | all scenarios pass |
| JavaScript tests | `node --test 'tests/js/*.test.mjs'` in the plugin, with Node 22.15 or newer | `fail 0` |
| One file of them | `node --test tests/js/marking.test.mjs` | `fail 0` |
| Style | `moodle-plugin-ci phpcs --max-warnings 0 question/type/sketch` | no output |
| JavaScript and styles | `npx grunt amd stylelint` in the plugin | no changes in `amd/build` |

Cases marked (automatic) are also covered by one of these tests.

## Short round

- [ ] TP-01 Start an attempt of "Sketch: one attempt" as `...s1`. Draw a stroke, a rectangle and an arrow, write the label
  `R1 = 10 Ω, n<30`.
- [ ] TP-02 Press *Undo* three times and *Redo* twice. The shapes go and come back in the right order.
- [ ] TP-03 Rub over the stroke with *Rubber*, remove the rectangle with *Object eraser*.
- [ ] TP-04 Go to page 2 and back. The drawing is the same.
- [ ] TP-05 Wait until "Saved in this browser" appears and reload the page. The drawing is there. (automatic)
- [ ] TP-06 Question 4 offers four tools, question 1 offers all.
- [ ] TP-07 Finish the attempt. The review shows the drawings and no tools.
- [ ] TP-08 Open the attempt of `...s1` as teacher, *Make comment or override mark*, *New annotation pass*. Set two pins and
  write a note. "Saved" appears. (automatic)
- [ ] TP-09 Enter 7.5 marks and a comment. The student sees marks, comment, pins and note in the review.
- [ ] TP-10 Edit question 4, change nothing and save. The form and the preview offer the same four tools. The same with
  question 2: size and background stay. (automatic)
- [ ] TP-11 Review of question 2 at 390 pixels width and in dark mode. Nothing is cut off, the page does not scroll sideways.
- [ ] TP-12 Look at the browser console on the attempt, the review and the grading page. No errors of the plugin.

## Drawing, as a student

- [ ] TP-20 A long stroke: draw for half a minute without lifting the pen. It stays when the pen is lifted.
- [ ] TP-21 Switch on *Auto-correct shapes* and draw a rough circle and a rough line slowly. They become an ellipse and a
  straight line.
- [ ] TP-22 Finger on a phone: one finger draws, two fingers move and zoom. No stroke is left by the second finger.
- [ ] TP-23 Pen on a tablet: rest the palm on the screen first, then write. The pen writes, the palm leaves nothing.
- [ ] TP-24 Question 2: zoom to 200 %, move with *Move view* and with the space bar, draw in a corner. The line is where the
  pointer was.
- [ ] TP-25 Fill the whole length of a text label with emojis. The label is kept after a page change.
- [ ] TP-26 Draw 1,000 short lines. Drawing stays quick, all lines are there after a page change.
- [ ] TP-27 Go on until "The drawing has reached its size limit" appears. The last stroke is taken back. *Next page* twice
  without a change: all shapes are still there.
- [ ] TP-28 Second quiz, second attempt: the drawings of the first attempt are there. Object eraser and *Undo* work on them.
- [ ] TP-69 Two sketch questions and an essay on one page. Write a label in the first drawing, click at once into another
  place of it and write a second one, then a label in the second drawing. Each one is in its own drawing and complete.
  (automatic)
- [ ] TP-70 Phone: choose *Text* or *Stamps*, put one finger down and a second one to zoom. No label and no symbol is left
  behind. A short tap sets one. (automatic)
- [ ] TP-71 Hold the space bar for two seconds over the drawing. The page does not scroll. Change to another window while it
  is held, come back and draw: the view stays where it is. (automatic)
- [ ] TP-72 Store a drawing of 400 KB, then set the maximum drawing size to 32 KB. In a second attempt that builds on the
  first, shapes can be deleted; a new one is refused. (automatic)

## Lost connection and ended session

- [ ] TP-30 Draw a line, wait for the autosave (network tab: `autosave.ajax.php`), draw two more lines, wait 3 seconds, reload.
  All three lines are there and "Unsaved drawing restored from this browser" appears.
- [ ] TP-31 Draw two lines, switch the network off, press *Next page*. Switch it on again and open the attempt. The lines are
  there.
- [ ] TP-32 Draw a line, log out in a second tab, press *Next page*, log in again and open the attempt. The line is there.
- [ ] TP-33 After TP-32, press *Next page* and come back. No message, and *Application > IndexedDB > qtype_sketch* of the
  browser tools holds no copy of this question.
- [ ] TP-34 Close the browser within a second after a stroke and open the attempt again. The stroke is there.
- [ ] TP-35 Leave a copy as in TP-31, log out, open a sketch question as `...s2` in the same browser. The copy of the first
  person is gone, and `...s2` sees only the own drawing.
- [ ] TP-36 Set *Local draft saving* to *Off*. No copy is made; pages and autosave work as before.
- [ ] TP-37 Open the attempt in two tabs, draw in both, press *Next page* in the first and then in the second. Moodle refuses
  the second with "You have entered data outside the normal sequence". The drawing of the first tab is stored.
- [ ] TP-38 Browser A: draw three lines, wait for the autosave, draw a fourth and delete it with *Undo*, close the window. A
  minute later, open the attempt in browser B, delete one line and press *Next page*. Open the attempt in browser A again: the
  deleted line stays away. Repeat it with the clock of A set one hour ahead.
- [ ] TP-39 Draw, press *Finish attempt*. On the summary, *Application > IndexedDB > qtype_sketch* and the session storage hold
  no copy. The same when the drawing is on the last page and the quiz is submitted at once.
- [ ] TP-29 A quiz with 10 sketch questions, one per page, each with a drawing. Submit it, close the tab before the review has
  loaded, and open the dashboard half an hour later. The browser holds no copy any more. With *Performance info* switched on, the
  dashboard then needs as many database queries as before the quiz. (automatic: the queries of the plugin)

## Notes on a drawing, as a teacher

- [ ] TP-40 Slow server (network tab: 5 seconds delay): draw, and two seconds later draw again and type. Both are saved, no
  message "Changed elsewhere".
- [ ] TP-55 Slow server (5 seconds): type three times into the notes with two seconds between. No message "Changed elsewhere", and
  after *Refresh* the whole text is there.
- [ ] TP-41 Switch the network off, draw and type. "Not saved" appears with one message. Switch it on: "Saved" appears within
  20 seconds, and everything is there after *Refresh*.
- [ ] TP-42 The connection breaks after the server has saved, but before the answer arrives. The next try ends with "Saved".
  (automatic)
- [ ] TP-43 Log out in a second tab, then type a note. The page stays open and says that the session has ended.
- [ ] TP-44 Type a note and close the page at once. The note is stored.
- [ ] TP-45 Open the same pass in two windows and change it in both. The second one is told that the pass was changed
  elsewhere. After *Refresh*, it shows the other text and can be edited. (automatic)
- [ ] TP-46 Draw a pass up to the size limit. The last stroke is refused with a message, the pass stays as it was. (automatic)
- [ ] TP-56 Open the marking window with a slow connection (network limit of the browser) and click *New annotation pass* at once.
  The button is grey until the page is ready; after that, one click makes one pass.
- [ ] TP-47 *New annotation pass* with a double click makes one pass.
- [ ] TP-48 *Compare* fades between the drawing and the model solution of question 2. *Replay* shows the strokes in the order
  in which they were drawn.
- [ ] TP-49 Delete an own pass, and as teacher a pass of the tutor. Both are asked for confirmation first.
- [ ] TP-73 Press the delete button of a pass twice quickly. One question appears. Close it with Escape: the pass is still
  there, and the button asks again. (automatic)
- [ ] TP-74 Type a note, switch the network off and delete the pass. It stays with the note and says "Not saved". Switch the
  network on: the note is saved. (automatic)
- [ ] TP-75 Delete the same pass in two windows. In the second one it disappears too, without an error. (automatic)
- [ ] TP-76 Hide the pass of the tutor, then press *Refresh annotations*. It stays hidden, and the eye button agrees.
  (automatic)
- [ ] TP-77 Log out in a second tab. Type a note in the first one until the message about the session appears, type another
  word, go back to the second tab at once and log in again slowly. The new login works: it is not ended by the page with the
  note. (automatic: nothing is sent from a page in the background)

## Roles

- [ ] TP-50 `...tutor` opens the attempt of a student of the own group, adds a pass and cannot edit the one of the teacher.
  A student of another group: refused, also in the web services. (automatic)
- [ ] TP-51 `...nogroup` sees no attempts and gets "You can only see and annotate the drawings of students..." from the web
  services. (automatic)
- [ ] TP-52 A student opens the review of another student, the reports and the editing form by address: refused. The web
  services are refused, also for the own attempt. (automatic)
- [ ] TP-53 Someone who is not enrolled is sent to the enrolment page, a visitor to the login page.
- [ ] TP-54 An attempt that is still open cannot be annotated. (automatic)

## Questions and administration

- [ ] TP-60 Remove *Highlighter* from the site tools. It disappears from the attempt and from the editing form. Edit question
  1, save, and allow the tool again: it is there as before. (automatic)
- [ ] TP-61 The same with *Highlighter* switched off in question 1 before. It stays off after the tool is allowed again.
  (automatic)
- [ ] TP-62 Set the maximum drawing size to 32 KB. Drawings of 400 KB that are already stored are still shown, and a
  regrade keeps them. A larger new drawing sent by hand is not stored. (automatic)
- [ ] TP-63 Export the questions as Moodle XML and import them. Size, paper, tools and images are the same. (automatic)
- [ ] TP-64 Back up the course with users and restore it twice. Drawings, marks, passes and their authors are the same; each
  copy has its own. (automatic)
- [ ] TP-65 Copy the quiz, reset the course, delete an attempt. `php admin/cli/scheduled_task.php
  --execute='\qtype_sketch\task\cleanup_annotations'` reports the passes without an attempt and removes only them. (automatic)
- [ ] TP-66 Export and delete the data of a student and of the tutor. The drawings and the passes are in the export and gone
  after the deletion. (automatic)
- [ ] TP-67 Regrade the first quiz. No mark changes.
- [ ] TP-68 As `...teacher`, make a new sketch question with 1200 by 800 pixels and dotted paper, and export the data of this
  person under *Data requests*. The user preferences list the default mark, 1200, 800, "Dotted" and the choice for the
  previous attempt. The export of a student has none of them. (automatic)
- [ ] TP-78 Mark an attempt, edit the question (size 1200 by 800, other tools) and regrade with the new version. The
  drawing, the mark and the passes are the same. (automatic)
- [ ] TP-79 Unpack a course backup and write an unknown paper and an unknown tool into `questions.xml`. The restored question
  opens with blank paper and the known tools. (automatic)

## Real test

The trial with realistic data, on a running site with the course of the script.

1. Create the data with 300 students. Run cron once.
2. As a student in Chrome, go through TP-01 to TP-07, TP-20 to TP-28 and TP-30 to TP-36.
3. As teacher, mark ten attempts with notes, among them two of the large drawings, and go through TP-40 to TP-49.
4. Go through the roles with the addresses of a review, the reports, the editing form and the web services.
5. Reports, regrade, backup and two restores, copy, privacy export and deletion, course reset, cleanup task.
6. Pictures of attempt, review and grading page at 390, 768, 1366 and 1920 pixels, light and dark.
7. Update: install the last release, run the script with it, then install the new version. Compare drawings, marks and
  passes before and after.

| Measured with version 1.0.5, Moodle 5.3, PostgreSQL 18, laptop with containers | Figure | Limit |
|---|---|---|
| Stroke with 200,000 movements | 4 to 5 s including the movements, 43 KB stored | kept |
| 1,000 lines | 105 KB | kept, no pause while drawing |
| Drawing at the limit | 1,104 shapes, 524,237 bytes | the same after two page changes |
| Review of an attempt with 4 questions | 0.33 s, 90 database reads | 1 s |
| Preferences page before a quiz with 10 drawings, first page after it, later pages | 26, 28 and 26 database reads | no extra reads on later pages |
| Editing form | 0.36 s | 1.5 s |
| Results and responses of 300 attempts | 0.39 s and 0.34 s | 3 s |
| Backup with 300 students, two quizzes | 15 s, 13.5 MB | 2 min |
| Restore of it | 14 s, 2,404 answers the same | 5 min |

## Tracing a bug

- **A drawing is missing.** *Responses* report of the quiz: does the step exist? The drawing is in
  `question_attempt_step_data`, name `answer`, as JSON with `"v":1`. Is it there but not shown, the JSON is broken or larger
  than 4 MB.
- **It was not saved.** Network tab: did `processattempt.php` or `autosave.ajax.php` answer? Is there a copy in the browser under
  *Application > IndexedDB > qtype_sketch* or in the local storage under `qtype_sketch:user:attempt:question`?
- **Notes are not saved.** Network tab, `service.php?info=qtype_sketch_save_annotation`: the `errorcode` in the answer is
  explained in [Web services](web-services.md). The passes are in the table `qtype_sketch_annotations`.
- **The drawing is in the wrong place or too small.** Zoom of the browser and of the operating system, width of the window,
  theme. Try the theme Boost.
- **A bug report** needs the versions of Moodle, plugin and browser, mouse, finger or pen, the size of the drawing, the
  messages of the browser console, and the answer as JSON if the person agrees.
