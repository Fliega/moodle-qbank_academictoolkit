@qbank @qbank_academictoolkit
Feature: Leave the toolkit for a while, and keep out whoever has no business there
  In order to trust the toolkit with my questions
  As a teacher
  I need to find my work again after a break, and nobody else may open it

  Background:
    Given the following "categories" exist:
      | name     | category | idnumber | visible |
      | Medicine | 0        | MED      | 0       |
    And the following config values are set as admin:
      | defaultpurpose | full_suite | qbank_academictoolkit |
    And the following "users" exist:
      | username        | firstname | lastname     |
      | marybrindlewood | Mary      | Brindlewood  |
      | tomashgreenaway | Tomash    | O'Greenaway  |
      | ninafarthing    | Nina      | Farthing     |
      | samuelwetherby  | Samuel    | Wetherby     |
    And the following "courses" exist:
      | fullname         | shortname |
      | Statistics A & B | STAT      |
      | Chemistry        | CHEM      |
    And the following "course enrolments" exist:
      | user            | course | role           |
      | marybrindlewood | STAT   | editingteacher |
      | tomashgreenaway | STAT   | teacher        |
      | samuelwetherby  | STAT   | student        |
      | ninafarthing    | CHEM   | editingteacher |
    And the following "activities" exist:
      | activity | name        | course | idnumber |
      | qbank    | Shared bank | STAT   | qbank1   |
    And the following "question categories" exist:
      | contextlevel    | reference | name  |
      | Activity module | qbank1    | Tests |
    And the following "questions" exist:
      | questioncategory | qtype     | name           | questiontext                     | status |
      | Tests            | truefalse | Standard error | The {{value}} depends on {{by}}. | draft  |
    And the following "qbank_academictoolkit > policies" exist:
      | name     | purpose         |
      | Medicine | highstakes_exam |

  Scenario Outline: After a long break people log in and are back at their form
    Given I am on the "<name>" "qbank_academictoolkit > <page>" page logged in as "<user>"
    And I set the field "<field>" to "<value>"
    When the session of "<user>" ends beside the academic toolkit
    And I press "<button>"
    And I set the field "Username" to "<user>"
    And I set the field "Password" to "<user>"
    And I press "Log in"
    Then I should see "<shown>" in the "#region-main" "css_element"
    And the field "<field>" does not match value "<value>"

    Examples:
      | user            | name        | page     | field                         | value | button             | shown              |
      | admin           | Medicine    | policy   | Minimum discrimination        | 0.77  | Save changes       | Edit policy preset |
      | marybrindlewood | Shared bank | settings | Minimum discrimination        | 0.77  | Save changes       | Settings           |
      | marybrindlewood | Shared bank | import   | File format                   | xml   | Check before import| Smart import       |

  Scenario: Every page of the toolkit asks for its own right
    Given I log in as "tomashgreenaway"
    When I am on the "Shared bank" "qbank_academictoolkit > coverage" page
    Then I should see "Coverage matrix" in the "#region-main" "css_element"
    And the academic toolkit refuses the "assembler" page of "Shared bank"
    And the academic toolkit refuses the "settings" page of "Shared bank"
    And the academic toolkit refuses the "import" page of "Shared bank"
    And the academic toolkit refuses the "variants" page of "Standard error"
    And the academic toolkit refuses the "policy" page of "Medicine"
    And the academic toolkit refuses the "readiness" page of "MED"
    And I log out
    And I log in as "samuelwetherby"
    And the academic toolkit refuses the "overview" page of "Shared bank"
    And the academic toolkit refuses the "coverage" page of "Shared bank"

  Scenario: A teacher of another course does not get into the bank
    When I am on the "Shared bank" "qbank_academictoolkit > overview" page logged in as "ninafarthing"
    Then I should see "You cannot enrol yourself in this course"

  Scenario: The readiness page of a hidden category asks for the login first
    When I am on the "MED" "qbank_academictoolkit > readiness" page
    Then "Username" "field" should exist
    And I set the field "Username" to "admin"
    And I set the field "Password" to "admin"
    And I press "Log in"
    And I should see "Department readiness"

  @javascript
  Scenario: A table of variants survives an ended session
    Given I am on the "Standard error" "qbank_academictoolkit > variants" page logged in as "marybrindlewood"
    And I set the field with xpath "//input[@aria-label='Row 1, value']" to "p<0.05 & more"
    And I set the field with xpath "//input[@aria-label='Row 1, by']" to "n"
    When the session of "marybrindlewood" ends beside the academic toolkit
    And I press "Create 1 variant"
    Then I should see "Your session has ended" in the "[data-region='qbat-grid-errors']" "css_element"
    And the field with xpath "//input[@aria-label='Row 1, value']" matches value "p<0.05 & more"
    When "marybrindlewood" logs in again in another tab beside the academic toolkit
    And I press "Create 1 variant"
    Then I should see "1 variant created."
    And I apply question bank filter "Category" with value "Variants - Standard error"
    And I should see "Standard error (V1)"

  @javascript
  Scenario: A review comment survives an ended session and reaches the history once
    Given I am on the "Shared bank" "core_question > question bank" page logged in as "marybrindlewood"
    And I apply question bank filter "Category" with value "Tests"
    And I click on ".qbat-lint-badge" "css_element" in the "Standard error" "table_row"
    And I set the field "Comment for the author" to "Explain p<0.05 & n first"
    When the session of "marybrindlewood" ends beside the academic toolkit
    And I click on "[data-action='qbat-return']" "css_element"
    Then I should see "Your session has ended" in the ".qbat-notice" "css_element"
    And the field "Comment for the author" matches value "Explain p<0.05 & n first"
    When "marybrindlewood" logs in again in another tab beside the academic toolkit
    And I click on "[data-action='qbat-return']" "css_element"
    Then I should see "Explain p<0.05 & n first" in the ".qbat-drawer ul.small" "css_element"
    And I reload the page
    And I click on ".qbat-lint-badge" "css_element" in the "Standard error" "table_row"
    And I should see "Mary Brindlewood" in the ".qbat-drawer ul.small" "css_element"
    And the field "Comment for the author" matches value ""
