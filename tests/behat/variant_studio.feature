@qbank @qbank_academictoolkit
Feature: Preview question variants
  In order to check my values before I create variants
  As a teacher
  I need a preview that shows every value as plain text

  Background:
    Given the following "users" exist:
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
      | questioncategory | qtype     | name         | questiontext                                                                    |
      | Lagemaße         | truefalse | Median Frage | <p><span class="hint" title="{{measure}}">Hint</span> The {{measure}} is robust.</p> |

  @javascript
  Scenario: A value with quotes and markup stays plain text in the preview
    Given I am on the "Statistik Fragen" "core_question > question bank" page logged in as "teacher1"
    And I click on "High-stakes exam" "button" in the "[data-region='qbat-strip']" "css_element"
    And I should see "Bank purpose changed to High-stakes exam."
    And I apply question bank filter "Category" with value "Lagemaße"
    And I choose "Generate variants" action for "Median Frage" in the question bank
    When I set the field with xpath "//*[@data-region='qbat-grid-body']//input" to "\" id=\"broken $& <u>mean</u>"
    Then I should see "$& <u>mean</u>" in the "[data-region='qbat-preview'] mark" "css_element"
    And the "title" attribute of "[data-region='qbat-preview'] .hint" "css_element" should contain "$& <u>mean</u>"
    And "[data-region='qbat-preview'] #broken" "css_element" should not exist
    And "[data-region='qbat-preview'] u" "css_element" should not exist
