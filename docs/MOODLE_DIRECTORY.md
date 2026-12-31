# Listing for the Moodle Marketplace

## Name

Sketch and diagram: drawing question type for quizzes

## Short summary

Drawing question type for Moodle 5.0 to 5.3 quizzes: students answer with a circuit, free-body diagram, graph or labelled sketch, by mouse, touch or stylus. Teachers mark by hand and annotate the drawing.

## Description

Draw all forces that act on a box on a slope.

On paper this takes a student two minutes. In an online quiz it takes a phone, a photo, an upload and some luck with the light, and you open 80 attachments one after another.

Sketch and diagram is a question type that puts the sheet of paper into the quiz page. Students draw there with a pen, a finger or the mouse. You see the drawing on the normal grading page of the quiz and write on top of it. A person marks every drawing; nothing is graded automatically.

**The box on the slope, marked**

A student has drawn the weight correctly, straight down. The normal force also points straight up instead of away from the slope, and friction is missing.

You start an annotation pass. In red you draw the right direction of the normal force and put pin 1 there: "at a right angle to the surface". Pin 2 goes where friction should be. Then you slide between the drawing and your own solution and check that nothing is overlooked. You enter 2 of 4 marks, as you would for an essay.

If a colleague marks as well, they draw in a layer of their own. Both layers can be hidden and shown. The student finds them in the review of the quiz, with the pins and notes.

One more thing I like to use: the replay. It shows the strokes in the order in which they were drawn. You can see whether somebody began with the forces or drew the arrows first and thought afterwards.

**What do students draw on?**

Blank, squared, dotted or lined paper, or a picture you upload, such as a map without names or a skeleton. They have a pen, a highlighter, lines, arrows, boxes, ellipses, text and symbols like Ω and θ. A shaky circle can be tidied into a clean one. For each question you decide which tools are there, so a test on freehand curves can do without the straight line.

**And if the connection drops?**

The browser keeps a copy of the unfinished drawing and brings it back after a reload. Once the drawing has arrived in Moodle, the copy is deleted. On shared computers an administrator can switch it off, but then a reload may cost the last strokes.

**Letting them improve it**

Turn on "Each attempt builds on the last" in the quiz. The next attempt then starts with the old drawing, and the student corrects it after reading your notes. This works well for practice sheets.

**Try your own devices first**

I have tested it with 300 students and with mouse, touch and pen events in Chrome, but not with real tablets, not with a real pen and not in Safari. Give five students a practice question on the devices they will use in the exam.

The Moodle App cannot show the question and offers to open the quiz in the browser. Thicker and thinner lines need a stylus and a browser that reports the pressure. Shapes cannot be picked up and moved together afterwards.

**For administrators**

Upload the plugin, run the upgrade, and look once at Site administration > Plugins > Question types > Sketch and diagram. There you limit the tools for the whole site and the size of a drawing. The limit is 512 KB, and even a dense diagram needs only 50 to 150 KB.

It has no dependencies. Non-editing teachers may annotate too, with separate groups only the work of their own groups.

**Drawings and notes as personal data**

A drawing is a quiz answer and is treated like one. The notes of the markers are saved by the plugin, and the Privacy API exports and deletes them both for the marker and for the student. It also exports the form settings an author used last. Nothing is sent outside your Moodle.

## Pictures

The first picture is the header drawing of the README as a still PNG. The others are screenshots of a running Moodle, in this order:

1. Sketch and diagram, a Moodle question type. A student has drawn a box on a slope with its forces. In red, a marker corrects the direction of N and adds the missing friction, with two numbered notes. A second marker agrees. The mark, 2 of 4, is given by hand.
2. A quiz question in physics with a drawing area. On the picture of a box on a slope, a student has drawn two blue arrows and named them normal force and weight = 49 N.
3. A freehand drawing of an animal cell on dotted paper inside a quiz question. The nucleus, a mitochondrion, the rough ER and the membrane are labelled. The tools are above the drawing.
4. The grading page. The teacher has drawn two red arrows on the work of the student and set two numbered pins. The notes on the right say what is wrong at pin 1 and pin 2.
5. The same drawing while the teacher compares it. With the slider in the middle, the model solution in green lies over the faded blue arrows of the student, and friction is only in the green one.
6. What the student sees in the review of the quiz: the drawing with the red corrections, the notes for both pins, a comment by the teacher and the mark, 2 out of 4.

## Tags

drawing question, sketch, diagram, question type, stylus, annotation, manual grading, STEM

## Links

- Source code: https://github.com/Fliega/moodle-qtype_sketch
- Documentation: https://github.com/Fliega/moodle-qtype_sketch#readme
- Issue tracker: https://github.com/Fliega/moodle-qtype_sketch/issues
