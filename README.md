<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/hero-dark.svg"><img src="docs/images/hero-light.svg" width="100%" alt="Sketch and diagram, a Moodle question type. A student has drawn a box on a slope with its forces. In red, a marker corrects the direction of N and adds the missing friction, with two numbered notes. A second marker agrees. The mark, 2 of 4, is given by hand."></picture>

<p align="center">
<a href="https://github.com/Fliega/moodle-qtype_sketch/releases"><img src="docs/images/button-download.svg" width="124" alt="Download"></a>
<a href="docs/design-notes.md"><img src="docs/images/button-design.svg" width="188" alt="Why it works this way"></a>
</p>

Students draw in the quiz, with a pen, a finger or a mouse. You mark on top of the drawing, as you would on paper: draw, put a
numbered pin where it matters, and write the note beside it.

> [!NOTE]
> A person marks every drawing. There is no automatic grading.

### At the student's desk

Pen, highlighter, shapes, text and symbols on blank, grid, dotted or lined paper, or on a picture of yours such as a map or a
skeleton. Rough lines and circles can be straightened, and lines can snap to a grid. A copy stays in the browser, so a reload
or a lost connection does not cost the drawing.

### At yours

Every marker has a layer of their own, and layers can be hidden. Slide between the drawing and your model solution, or replay
the strokes in the order in which they were drawn. Students see the layers and notes in the review. Marks and comments use the
normal manual grading of the quiz.

<details>
<summary><b>Drawing it again, better</b>: a new attempt can start from the last one</summary>

<br>

With the quiz setting *Each attempt builds on the last*, the earlier drawing is the starting point. It can also stand faintly in
the background.

</details>

<details>
<summary><b>How large can a drawing be?</b> 512 KB. A dense diagram takes about 50 to 150 KB.</summary>

<br>

An administrator can change the limit. When it is reached, the last stroke is refused and the student is told why. The area can
be 200 to 4000 pixels wide and high.

</details>

<details>
<summary><b>What to expect of pens, shared computers and the app</b></summary>

<br>

Pressure needs a stylus and a browser that reports it; mouse and touch draw with an even width. The copy in the browser is
deleted once the drawing has arrived, or when another person opens such a question there. You can switch it off. The Moodle app
offers to open the quiz in the browser instead.

</details>

## Quality

<details>
<summary>39 unit tests, and one stroke with 200,000 movements. Not tried with real tablets and pens, or on Safari.</summary>

<br>

| What | How much (version 1.0.7) |
|---|---|
| Unit tests | 39 tests with 247 checks, Moodle 5.3, PostgreSQL and MariaDB |
| Browser tests | 7 scenarios with 125 steps in Chrome on 5.3; in Firefox with version 1.0.6 |
| JavaScript tests | 37 tests in Node.js 22, among them pinching, lost answers and an ended login |
| Drawing (1.0.5) | mouse, touch and pen events in Chrome, 1,000 lines, a drawing at the size limit with 1,104 shapes |
| Outages (1.0.5) | slow, refusing and silent server, reload, ended session, one attempt on two devices |
| Trial (1.0.5) | 300 students, 4 questions, two quizzes with 300 attempts each, with marking by hand, backup and restore |
| Roles (1.0.5) | pages, reports and web services called as manager, teacher, tutor of one group, student and visitor |

Not tested: real phones, tablets and pens, Safari,
screen readers in this version, and more than 300 students at the same moment. Try your own devices with the
[test plan](docs/TEST_PLAN.md).

</details>

**Install** on Moodle 5.0 to 5.3: upload the ZIP under *Site administration > Plugins > Install plugins*, or copy it to
`question/type/sketch` (from Moodle 5.1 `public/question/type/sketch`).

---

[Reference](docs/reference.md) | [Web services](docs/web-services.md) | [Changes](CHANGELOG.md) | [Help](SUPPORT.md) | [Security](SECURITY.md) | [Contribute](CONTRIBUTING.md) | [GPL v3 or later](LICENSE), by [Fliega](http://fliega.com), no warranty
