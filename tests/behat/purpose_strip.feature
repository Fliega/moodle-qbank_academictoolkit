@qbank @qbank_academictoolkit
Feature: Switch the purpose of a question bank
  In order to see only the tools that fit my bank
  As a teacher
  I need to switch the bank purpose from the question list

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
      | contextlevel    | reference | name        |
      | Activity module | qbank1    | Lagemaße    |
    And the following "questions" exist:
      | questioncategory | qtype     | name           | questiontext                              |
      | Lagemaße         | truefalse | Median Frage   | The median is robust against outliers.    |

  @javascript
  Scenario: Switching the purpose shows a confirmation and survives a reload
    Given I am on the "Statistik Fragen" "core_question > question bank" page logged in as "teacher1"
    And I should see "Bank purpose"
    When I click on "High-stakes exam" "button" in the "[data-region='qbat-strip']" "css_element"
    Then I should see "Bank purpose changed to High-stakes exam."
    And I reload the page
    And the "aria-checked" attribute of "High-stakes exam" "button" should contain "true"
    And the "aria-checked" attribute of "General" "button" should contain "false"

  @javascript @accessibility
  Scenario: The question list with the toolkit strip is accessible
    Given I am on the "Statistik Fragen" "core_question > question bank" page logged in as "teacher1"
    Then the "[data-region='qbat-strip']" "css_element" should meet accessibility standards with "wcag131, wcag143, wcag412" extra tests

  Scenario: The toolkit overview lists the bank state
    Given I am on the "Statistik Fragen" "core_question > question bank" page logged in as "teacher1"
    When I follow "Academic toolkit"
    Then I should see "Overview"
    And I should see "Settings"
