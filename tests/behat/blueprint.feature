@qbank @qbank_academictoolkit
Feature: Plan an exam with a blueprint
  In order to build an exam from my question bank
  As a teacher
  I need the rules of a blueprint to stay on the page until they are saved

  Background:
    Given the following config values are set as admin:
      | defaultpurpose | full_suite | qbank_academictoolkit |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Lena      | Müller   | teacher1@example.com |
    And the following "courses" exist:
      | fullname                 | shortname |
      | Grundlagen der Statistik | GDS       |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | GDS    | editingteacher |
    And the following "activities" exist:
      | activity | name             | course | idnumber |
      | qbank    | Statistik Fragen | GDS    | qbank1   |
    And the following "question categories" exist:
      | contextlevel    | reference | name     |
      | Activity module | qbank1    | Lagemaße |
    And the following "questions" exist:
      | questioncategory | qtype       | name           | template |
      | Lagemaße         | truefalse   | Median Frage   |          |
      | Lagemaße         | multianswer | Lückentext     |          |

  @javascript
  Scenario: Only questions of the bank list are counted
    Given I am on the "Statistik Fragen" "core_question > question bank" page logged in as "teacher1"
    When I follow "Academic toolkit"
    And I click on "Exam assembler" "link" in the "region-main" "region"
    And I set the field "Questions" to "2"
    Then I should see "2 / 2" in the "[data-region='qbat-ring-value']" "css_element"

  @javascript
  Scenario: The rules stay when the session has ended
    Given I am on the "Statistik Fragen" "core_question > question bank" page logged in as "teacher1"
    And I follow "Academic toolkit"
    And I click on "Exam assembler" "link" in the "region-main" "region"
    And I set the field "Blueprint name" to "Midterm A & B"
    And the session of "teacher1" ends beside the academic toolkit
    When I set the field "Questions" to "7"
    Then I should see "session" in the "[data-region='qbat-errors']" "css_element"
    And the field "Blueprint name" matches value "Midterm A & B"
    And the field "Questions" matches value "7"
