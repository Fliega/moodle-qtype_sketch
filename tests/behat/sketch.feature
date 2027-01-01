# Copyright 2026 Fliega (http://fliega.com). GNU GPL v3 or later.
@qtype @qtype_sketch
Feature: Sketch and diagram questions
  In order to assess diagrams, circuits and graphs
  As a teacher
  I need students to draw their answers and to annotate them when grading

  Background:
    Given the following "users" exist:
      | username | firstname | lastname  |
      | teacher  | Lena      | Weber     |
      | student  | Lukas     | Schneider |
    And the following "courses" exist:
      | fullname                      | shortname | category |
      | Grundlagen der Elektrotechnik | ET1       | 0        |
    And the following "course enrolments" exist:
      | user    | course | role           |
      | teacher | ET1    | editingteacher |
      | student | ET1    | student        |
    And the following "question categories" exist:
      | contextlevel | reference | name           |
      | Course       | ET1       | Test questions |
    And the following "questions" exist:
      | questioncategory | qtype  | name       | template |
      | Test questions   | sketch | sketch-001 | plain    |

  @javascript @accessibility
  Scenario: Preview a sketch question with the drawing tools
    When I am on the "sketch-001" "core_question > preview" page logged in as teacher
    Then I should see "Draw a series circuit"
    And "Pen" "button" should exist in the ".qtype-sketch-toolbar" "css_element"
    And "Rubber" "button" should exist in the ".qtype-sketch-toolbar" "css_element"
    And I should see "Canvas 900 × 600"
    And the page should meet accessibility standards

  Scenario: Tools switched off by the administrator are not offered to teachers
    Given the following config values are set as admin:
      | sitetools | pen,text,rubber_eraser | qtype_sketch |
    When I am on the "sketch-001" "core_question > edit" page logged in as teacher
    Then I should see "Student tools"
    And the field "tools[pen]" matches value "1"
    And "tools[highlighter]" "field" should not exist

  @javascript
  Scenario: Tools that a question does not offer stay switched off when it is edited again
    Given I am on the "sketch-001" "core_question > edit" page logged in as teacher
    And I expand all fieldsets
    And I set the field "Question name" to "sketch-002"
    And I set the field "tools[highlighter]" to "0"
    And I set the field "tools[stamps]" to "0"
    And I press "id_submitbutton"
    When I am on the "sketch-002" "core_question > edit" page
    And I expand all fieldsets
    Then the field "tools[highlighter]" matches value "0"
    And the field "tools[stamps]" matches value "0"
    And the field "tools[pen]" matches value "1"

  @javascript @_switch_window
  Scenario: A teacher annotates a submitted drawing
    Given the following "activities" exist:
      | activity | name   | course | idnumber |
      | quiz     | Quiz 1 | ET1    | quiz1    |
    And quiz "Quiz 1" contains the following questions:
      | question   | page |
      | sketch-001 | 1    |
    And user "student" has attempted "Quiz 1" with responses:
      | slot | response                                                                                                    |
      | 1    | {"v":1,"items":[{"id":"a1","k":"rect","t":1,"x":100,"y":100,"w":200,"h":80,"c":"#1d4ed8","sw":4}]} |
    When I am on the "Quiz 1 > student > Attempt 1" "mod_quiz > Attempt review" page logged in as teacher
    Then I should see "Not yet graded"
    And I follow "Make comment or override mark"
    And I switch to "commentquestion" window
    And I wait until "//button[@data-action='newpass' and not(@disabled)]" "xpath_element" exists
    And I press "New annotation pass"
    Then I should see "Lena Weber" in the ".qtype-sketch-panel" "css_element"
    And "Pen" "button" should exist in the ".qtype-sketch-toolbar--grading" "css_element"
    And I set the field "Notes" to "#1: Masseverbindung fehlt."
    And I wait "2" seconds
    And I should see "Saved" in the ".qtype-sketch-panel" "css_element"

  @javascript
  Scenario: A drawing that was not sent yet comes back after a reload
    Given the following "activities" exist:
      | activity | name   | course | idnumber |
      | quiz     | Quiz 1 | ET1    | quiz1    |
    And quiz "Quiz 1" contains the following questions:
      | question   | page |
      | sketch-001 | 1    |
    And I am on the "Quiz 1" "mod_quiz > View" page logged in as student
    And I press "Attempt quiz"
    And I click on ".qtype-sketch [data-region='viewport']" "css_element"
    And I wait until the page is ready
    And I should not see "Unsaved drawing restored from this browser."
    When I reload the page
    Then I should see "Unsaved drawing restored from this browser."
    And "Undo" "button" should exist in the ".qtype-sketch-toolbar" "css_element"

  @javascript
  Scenario: Two drawings and an essay on one page keep their labels apart
    Given the following "questions" exist:
      | questioncategory | qtype  | name   | template |
      | Test questions   | sketch | Graph  | plain    |
      | Test questions   | essay  | Report | plain    |
    And the following "activities" exist:
      | activity | name   | course | idnumber |
      | quiz     | Quiz 2 | ET1    | quiz2    |
    And quiz "Quiz 2" contains the following questions:
      | question   | page |
      | sketch-001 | 1    |
      | Graph      | 1    |
      | Report     | 1    |
    And I am on the "Quiz 2" "mod_quiz > View" page logged in as student
    And I press "Attempt quiz"
    When I click on "Text" "button" in the "(//div[contains(concat(' ', @class, ' '), ' qtype-sketch ')])[1]" "xpath_element"
    And I click "-80" right and "-60" below the middle of drawing "1"
    And I type "n<30 & R1"
    And I click "-80" right and "40" below the middle of drawing "1"
    And I type "below"
    And I press the enter key
    And I click on "Text" "button" in the "(//div[contains(concat(' ', @class, ' '), ' qtype-sketch ')])[2]" "xpath_element"
    And I click "-80" right and "0" below the middle of drawing "2"
    And I type "second sheet"
    And I press the enter key
    And I set the field with xpath "//div[contains(@class, 'essay')]//textarea" to "See both drawings"
    And I follow "Finish attempt ..."
    And I press "Submit all and finish"
    And I click on "Submit all and finish" "button" in the "Submit all your answers and finish?" "dialogue"
    Then I should see "n<30 & R1" in the "(//div[contains(concat(' ', @class, ' '), ' qtype-sketch ')])[1]" "xpath_element"
    And I should see "below" in the "(//div[contains(concat(' ', @class, ' '), ' qtype-sketch ')])[1]" "xpath_element"
    And I should see "second sheet" in the "(//div[contains(concat(' ', @class, ' '), ' qtype-sketch ')])[2]" "xpath_element"
    And I should not see "second sheet" in the "(//div[contains(concat(' ', @class, ' '), ' qtype-sketch ')])[1]" "xpath_element"
    And I should see "See both drawings"

  @javascript @_switch_window
  Scenario: A teacher hides a pass, changes their mind about deleting it, and deletes it in the end
    Given the following "activities" exist:
      | activity | name   | course | idnumber |
      | quiz     | Quiz 1 | ET1    | quiz1    |
    And quiz "Quiz 1" contains the following questions:
      | question   | page |
      | sketch-001 | 1    |
    And user "student" has attempted "Quiz 1" with responses:
      | slot | response                                                                                           |
      | 1    | {"v":1,"items":[{"id":"a1","k":"rect","t":1,"x":100,"y":100,"w":200,"h":80,"c":"#1d4ed8","sw":4}]} |
    And I am on the "Quiz 1 > student > Attempt 1" "mod_quiz > Attempt review" page logged in as teacher
    And I follow "Make comment or override mark"
    And I switch to "commentquestion" window
    And I wait until "//button[@data-action='newpass' and not(@disabled)]" "xpath_element" exists
    And I press "New annotation pass"
    And I click on "Pin" "button" in the ".qtype-sketch-toolbar--grading" "css_element"
    And I click "-60" right and "-60" below the middle of drawing "1"
    And I should see "#1" in the ".qtype-sketch [data-region=viewport]" "css_element"
    When I click on "Show or hide this pass" "button"
    Then I should not see "#1" in the ".qtype-sketch [data-region=viewport]" "css_element"
    When I click on "Delete annotation pass" "button" in the ".qtype-sketch-panel" "css_element"
    And I press the escape key
    Then "[data-pass-id]" "css_element" should exist
    When I click on "Delete annotation pass" "button" in the ".qtype-sketch-panel" "css_element"
    And I click on "Delete" "button" in the ".modal.show" "css_element"
    Then "[data-pass-id]" "css_element" should not exist
    And I should see "Annotation pass deleted"
