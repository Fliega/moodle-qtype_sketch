# Listing for the Moodle plugins directory

## Name

Sketch and diagram: drawing question type for quizzes

## Short summary

Drawing question type for Moodle 5.0 to 5.3 quizzes: students answer with a circuit, free-body diagram, graph or labelled sketch, by mouse, touch or stylus. Teachers mark by hand and annotate the drawing.

## Description

Ask a physics class for a free-body diagram in an online quiz and most students end up photographing a sheet of paper. The photo is crooked, the file is large, and the teacher has to open an attachment for every attempt.

With this question type the sheet is part of the quiz page. Students draw their answer, the quiz saves it with its normal autosave, and the teacher finds it on the manual grading page.

### The drawing area

- Pen, highlighter, line, arrow, rectangle, ellipse, text labels and a palette of symbols such as ohm, theta and pi
- A rubber for parts of a stroke and a second eraser for whole objects
- Rough boxes, circles and lines can be tidied into clean shapes, and objects can snap to a grid
- Blank, squared, dotted or lined paper, with a background image if the teacher uploads one, for example a blank map or an anatomical outline
- Zoom from 25% to 300%, full screen, and pinch zoom on touch devices

A stylus draws thicker or thinner lines with pressure if the device and browser report it. A copy of unfinished work is kept in the student's browser, so a reload or a lost connection does not mean starting again.

### Marking is done by a teacher

There is no automatic marking. You enter the mark and comment as for an essay question, with some help for looking at drawings:

- Draw on top of the answer in your own layer, called an annotation pass, and place numbered pins with notes
- Let a second marker add a separate pass on the same attempt
- Blend the drawing with your model solution using a slider
- Replay the strokes in the order in which they were drawn

Students see the annotations when they review the attempt. The model solution appears for them only if the quiz shows the right answer.

### Subjects and tasks

Circuits, force diagrams, molecules, function sketches, labelled biology drawings, map work and simple flow charts are typical. For practice over several rounds, the quiz setting that lets each attempt build on the last also works here: the new attempt starts from the previous drawing.

### Permissions

Non-editing teachers, teachers and managers may annotate finished attempts (`qtype/sketch:annotate`). Everyone edits only their own passes. Teachers and managers may also delete passes written by others (`qtype/sketch:deleteanyannotation`). If a quiz uses separate groups, a marker without access to all groups can annotate only the work of students in their own groups. Writing questions follows the normal question bank permissions.

### Data protection

Drawings are stored on your site as quiz answers. The plugin adds one table for annotation passes, with the author, the drawing, the notes and the times. Through the Moodle Privacy API these passes can be exported and deleted for the teacher who wrote them and for the student concerned. No data is sent to an outside service. On shared computers, administrators can switch off the draft copy in the browser with the setting Local draft saving.

### Setting it up

1. Install the plugin and complete the upgrade.
2. Under Site administration > Plugins > Question types > Sketch and diagram, choose the tools teachers may offer, the symbols and the largest size of a drawing.
3. In a question bank, create a question of the type Sketch and diagram. Set the size and paper, and add a background image or model solution if you need one.
4. Preview the question, then add it to a quiz.

### Before you install

- Moodle 5.0 or later is required. No other plugin is needed.
- The Moodle App cannot display the question. Students have to use a browser.
- A drawing may take up to 512 KB unless you change the limit. A dense diagram needs about 50 to 150 KB. When the limit is reached, the last stroke is refused and the student is told why.
- Shapes cannot be selected and moved as a group after drawing.
- Passes by other markers appear after choosing Refresh.

## Tags

drawing question, sketch, diagram, question type, stylus, annotation, manual grading, STEM

## Links

- Source code: https://github.com/Fliega/moodle-qtype_sketch
- Documentation: https://github.com/Fliega/moodle-qtype_sketch#readme
- Issue tracker: https://github.com/Fliega/moodle-qtype_sketch/issues
