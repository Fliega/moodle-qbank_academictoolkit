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
      | quiz     | Klausur          | GDS    | quiz1    |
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

  @javascript
  Scenario Outline: A blueprint is not lost when it cannot be sent
    Given I am on the "Statistik Fragen" "core_question > question bank" page logged in as "teacher1"
    And I follow "Academic toolkit"
    And I click on "Exam assembler" "link" in the "region-main" "region"
    And I set the field "Blueprint name" to "Midterm A & B"
    And I set the field "Questions" to "2"
    And I should see "2 / 2" in the "[data-region='qbat-ring-value']" "css_element"
    And <fault> beside the academic toolkit
    When I press "Save blueprint"
    Then I should see "<message>" in the "[data-region='qbat-errors']" "css_element"
    And the field "Blueprint name" matches value "Midterm A & B"
    And the field "Questions" matches value "2"

    Examples:
      | fault                          | message                                    |
      | the session of "teacher1" ends | session                                    |
      | the connection is lost         | The server cannot be reached at the moment |

  @javascript
  Scenario: The rules stay when the server refuses them
    Given I am on the "Statistik Fragen" "core_question > question bank" page logged in as "teacher1"
    And I follow "Academic toolkit"
    And I click on "Exam assembler" "link" in the "region-main" "region"
    And I set the field "Blueprint name" to "Midterm A & B"
    And I set the field "Questions" to "7"
    And I set the field "Add to quiz" to "Klausur"
    When I press "Assemble exam"
    Then I should see "Rule 1 asks for 7 questions but only 2 are eligible"
    And the field "Blueprint name" matches value "Midterm A & B"
    And the field "Questions" matches value "7"
    And the field "Add to quiz" matches value "Klausur"
    When I set the field "Questions" to "2"
    And I press "Assemble exam"
    Then I should see "2 questions were added to the quiz."

  @javascript
  Scenario: A blueprint can be sent again after the sending was stopped
    Given I am on the "Statistik Fragen" "core_question > question bank" page logged in as "teacher1"
    And I follow "Academic toolkit"
    And I click on "Exam assembler" "link" in the "region-main" "region"
    And I set the field "Blueprint name" to "Midterm"
    And I set the field "Questions" to "2"
    And sending the blueprint is stopped beside the academic toolkit
    And I press "Save blueprint"
    And I wait "3" seconds
    When I press "Save blueprint"
    Then I should see "sent already, but no answer has arrived" in the "[data-region='qbat-errors']" "css_element"
    When I press "Save blueprint"
    Then I should see "Blueprint saved."
