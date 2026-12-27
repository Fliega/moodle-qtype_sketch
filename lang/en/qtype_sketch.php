<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * English strings for qtype_sketch.
 *
 * @package    qtype_sketch
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['annotationsheading'] = 'Annotations and notes';
$string['annotationtools'] = 'Annotation tools';
$string['bgimage'] = 'Background image';
$string['bgimage_help'] = 'An image students draw on, for example a blank circuit board, a map or an axis system. It is scaled to fit the drawing area and cannot be erased. PNG, JPEG, GIF, WebP or SVG.';
$string['bgtemplate'] = 'Paper';
$string['bgtemplate_help'] = 'The sheet under the drawing. Grid and dotted paper use 25 px squares, which is also the snapping distance of "Snap to grid".';
$string['canvas'] = 'Drawing area';
$string['canvasheight'] = 'Height';
$string['canvashelp'] = 'Draw with a mouse, finger or pen. To move the view, use Move view, hold Space or the middle mouse button while dragging, or drag with two fingers; Ctrl and the mouse wheel zoom. With the text tool selected, press Enter to add a label at the centre of the visible area. Ctrl+Z undoes, Ctrl+Y redoes.';
$string['canvasinfo'] = 'Canvas {$a->width} × {$a->height}';
$string['canvassize'] = 'Drawing size';
$string['canvassize_help'] = 'Width and height of the drawing area in pixels, 200 to 4000. Students can zoom from 50 % to 300 % and switch to full screen, so large sizes stay usable on small screens. Changing the size of a question that has attempts keeps existing drawings in place; parts outside the new size are hidden.';
$string['canvaswidth'] = 'Width';
$string['colour'] = 'Colour';
$string['conflicttitle'] = 'Changed elsewhere';
$string['defaultheight'] = 'Default height';
$string['defaultheight_desc'] = 'Height in px of the drawing area of new questions.';
$string['defaultwidth'] = 'Default width';
$string['defaultwidth_desc'] = 'Width in px of the drawing area of new questions.';
$string['deleteduser'] = 'Deleted user';
$string['deletepass'] = 'Delete annotation pass';
$string['deletepass_confirm'] = 'Delete this annotation pass and its notes? Students will no longer see it.';
$string['draftinterval'] = 'Local draft saving';
$string['draftinterval_desc'] = 'How long after the last change a copy of the drawing is kept in the student\'s browser. If the connection drops or the page reloads before the quiz autosave reaches the server, the drawing is restored from this copy. Nothing is sent anywhere.';
$string['draftinterval_off'] = 'Off';
$string['draftrestored'] = 'Unsaved drawing restored from this browser.';
$string['drawingarea'] = 'Drawing area';
$string['drawinglabel'] = 'Drawing for question {$a}';
$string['editpass'] = 'Draw in this pass';
$string['errorcanvassize'] = 'Width and height must be between 200 and 4000 px.';
$string['errorconflict'] = 'This annotation pass was changed in another window. Use Refresh to load the latest version, then make your change again.';
$string['errornoannotation'] = 'The annotation pass does not exist.';
$string['errornoattempt'] = 'The question attempt does not exist or is not a sketch question.';
$string['errornogroupaccess'] = 'You can only see and annotate the drawings of students in your groups.';
$string['errornotfinished'] = 'This attempt is still in progress. Annotations can be added once it is finished.';
$string['errornotools'] = 'Select at least one tool that can draw.';
$string['errornotowner'] = 'Only the author of an annotation pass can change it.';
$string['errorserver'] = 'The server does not answer. Changes marked "Not saved" are kept on this page and sent again. Do not close the page before "Saved" appears.';
$string['errorsession'] = 'Your session has ended. Copy your notes, log in again and reload this page. Changes since the last "Saved" are not stored.';
$string['eventannotationcreated'] = 'Sketch annotation pass created';
$string['eventannotationdeleted'] = 'Sketch annotation pass deleted';
$string['eventannotationspurged'] = 'Orphaned sketch annotations removed';
$string['eventannotationupdated'] = 'Sketch annotation pass updated';
$string['fullscreen'] = 'Full screen';
$string['ghostprevious'] = 'Previous attempt';
$string['ghostprevious_help'] = 'Applies when the quiz setting "Each attempt builds on the last" is on. The new attempt starts with the previous drawing, which students can change; this option also shows the previous drawing faintly underneath, so they can still see what they started from after erasing.';
$string['ghostprevious_label'] = 'Show the previous attempt faintly underneath';
$string['history'] = 'History';
$string['maxresponsekb'] = 'Maximum drawing size (KB)';
$string['maxresponsekb_desc'] = 'Largest stored size of one drawing. Drawings are compact vectors: a dense diagram takes about 50 to 150 KB. When the limit is reached, the last stroke is refused and the student is told why.';
$string['modelanswer'] = 'Model solution';
$string['modelanswer_help'] = 'An image of the expected answer. Graders can blend it with the student\'s drawing using the comparison slider. Students see it only if the quiz shows the right answer on review.';
$string['modelsolution'] = 'Model solution';
$string['newpass'] = 'New annotation pass';
$string['nopasses'] = 'No annotations yet.';
$string['nopasses_grader'] = 'No annotations yet. Start a pass to draw on the response and add notes.';
$string['nositetools'] = 'The site administrator has switched off all drawing tools.';
$string['notes'] = 'Notes';
$string['notes_placeholder'] = 'Feedback for this pass, for example "#1: ground connection missing".';
$string['notsaved'] = 'Not saved';
$string['onion_student'] = 'Showing the student\'s work only';
$string['onion_value'] = 'Student\'s work at {$a} %';
$string['onionskin'] = 'Compare';
$string['pan'] = 'Move view';
$string['passcreated'] = 'Annotation pass created.';
$string['passdeleted'] = 'Annotation pass deleted.';
$string['pinsmany'] = '{$a} pins';
$string['pinsone'] = '1 pin';
$string['pleasedraw'] = 'Please draw your answer.';
$string['pluginname'] = 'Sketch and diagram';
$string['pluginname_help'] = 'Students answer by drawing: freehand ink, shapes, arrows, labels and symbols on a blank, grid, dotted or lined sheet, optionally over a background image. Answers are marked by a teacher, who can annotate the drawing.';
$string['pluginname_link'] = 'question/type/sketch';
$string['pluginnameadding'] = 'Adding a sketch and diagram question';
$string['pluginnameediting'] = 'Editing a sketch and diagram question';
$string['pluginnamesummary'] = 'The student answers with a vector drawing, for example a circuit, a graph, a free-body diagram or a labelled sketch. Marked manually; graders can annotate the drawing with pins and notes.';
$string['privacy:author'] = 'Written by you';
$string['privacy:metadata:annotations'] = 'Annotation passes that teachers draw on sketch responses.';
$string['privacy:metadata:annotations:color'] = 'The colour of the pass.';
$string['privacy:metadata:annotations:drawing'] = 'The strokes, shapes and pins of the pass.';
$string['privacy:metadata:annotations:notes'] = 'Feedback notes written with the pass.';
$string['privacy:metadata:annotations:questionattemptid'] = 'The question attempt the pass is on, which belongs to the student.';
$string['privacy:metadata:annotations:timecreated'] = 'When the pass was created.';
$string['privacy:metadata:annotations:timemodified'] = 'When the pass was last changed.';
$string['privacy:metadata:annotations:userid'] = 'The teacher who wrote the pass.';
$string['privacy:metadata:core_question'] = 'Student drawings are question responses, stored by the question engine.';
$string['privacy:path'] = 'Sketch annotations';
$string['privacy:preference:bgtemplate'] = 'The paper you chose last for a new question.';
$string['privacy:preference:canvasheight'] = 'The height of the drawing area you chose last for a new question.';
$string['privacy:preference:canvaswidth'] = 'The width of the drawing area you chose last for a new question.';
$string['privacy:preference:defaultmark'] = 'The default mark you chose last for a new question.';
$string['privacy:preference:ghostprevious'] = 'Whether you chose to show the previous attempt faintly underneath, the last time you made a new question.';
$string['privacy:student'] = 'On your attempt';
$string['px'] = 'px';
$string['redo'] = 'Redo';
$string['refresh'] = 'Refresh annotations';
$string['replaypause'] = 'Pause';
$string['replayposition'] = 'Replay position';
$string['saved'] = 'Saved';
$string['savedlocally'] = 'Saved in this browser';
$string['saving'] = 'Saving…';
$string['settings_limits'] = 'Limits and drafts';
$string['settings_limits_desc'] = 'Size limits protect the database when thousands of students answer at once.';
$string['settings_tools'] = 'Drawing tools';
$string['settings_tools_desc'] = 'Tools switched off here disappear from every sketch question, including existing ones. Teachers can then switch off further tools per question.';
$string['sitetools'] = 'Tools teachers may offer';
$string['sitetools_desc'] = 'Students get the tools allowed here that the teacher also enabled for the question.';
$string['sketch:annotate'] = 'Annotate sketch responses';
$string['sketch:deleteanyannotation'] = 'Delete any teacher\'s annotation pass';
$string['stamps'] = 'Symbol palette';
$string['stamps_desc'] = 'Symbols students can place with the Symbols tool, separated by spaces. At most 24, each up to 4 characters.';
$string['strokereplay'] = 'Stroke replay';
$string['strokewidth'] = 'Stroke width';
$string['studenttools'] = 'Student tools';
$string['studenttools_help'] = 'Tools students get for this question. Only tools the site administrator allows are listed. Switch off tools that would make the task too easy, for example the shape tools in a freehand sketching exercise.';
$string['studentwork'] = 'Student work';
$string['style'] = 'Style';
$string['summary'] = 'Drawing: {$a->strokes} strokes, {$a->shapes} shapes, {$a->labels} labels';
$string['taskcleanup'] = 'Remove sketch annotations of deleted attempts';
$string['template_blank'] = 'Blank';
$string['template_dotgrid'] = 'Dotted';
$string['template_grid'] = 'Grid';
$string['template_lined'] = 'Lined';
$string['togglepass'] = 'Show or hide this pass';
$string['tool_arrow'] = 'Arrow';
$string['tool_autobeautify'] = 'Auto-beautify';
$string['tool_ellipse'] = 'Ellipse';
$string['tool_grid_snap'] = 'Snap to grid';
$string['tool_highlighter'] = 'Highlighter';
$string['tool_line'] = 'Line';
$string['tool_object_eraser'] = 'Object eraser';
$string['tool_pen'] = 'Pen';
$string['tool_pin'] = 'Pin';
$string['tool_rect'] = 'Rectangle';
$string['tool_rubber_eraser'] = 'Rubber';
$string['tool_stamps'] = 'Symbols';
$string['tool_text'] = 'Text';
$string['toolarge'] = 'The drawing has reached its size limit, so the last change was not kept.';
$string['toolbar'] = 'Drawing tools';
$string['tools'] = 'Tools';
$string['undo'] = 'Undo';
$string['view'] = 'View';
$string['width_bold'] = 'Bold';
$string['width_fine'] = 'Fine';
$string['width_medium'] = 'Medium';
$string['zoomfit'] = 'Fit';
$string['zoomin'] = 'Zoom in';
$string['zoomout'] = 'Zoom out';
$string['zoomreset'] = 'Reset zoom';
