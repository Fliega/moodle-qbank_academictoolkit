@qbank @qbank_academictoolkit
Feature: Manage policy presets
  In order to keep exam banks of a faculty consistent
  As an administrator
  I need to create policy presets and assign them to course categories

  Background:
    Given the following "categories" exist:
      | name     | category | idnumber |
      | Medizin  | 0        | MED      |
      | Business | 0        | BUS      |

  Scenario: Create a policy preset
    Given I log in as "admin"
    And I navigate to "Plugins > Question bank plugins > Academic Toolkit > Policy presets" in site administration
    When I follow "Add policy preset"
    And I set the following fields to these values:
      | Name | Medizin Staatsexamen |
    And I press "Save changes"
    Then I should see "Medizin Staatsexamen"

  @javascript
  Scenario: Assign a locked preset to a category
    Given the following "qbank_academictoolkit > policies" exist:
      | name                 | purpose         |
      | Medizin Staatsexamen | highstakes_exam |
    And I log in as "admin"
    And I navigate to "Plugins > Question bank plugins > Academic Toolkit > Policy presets" in site administration
    When I set the following fields to these values:
      | Category      | Medizin              |
      | Policy preset | Medizin Staatsexamen |
    And I set the field "Lock for teachers" to "1"
    And I press "Assign to category"
    Then I should see "Policy assignment saved."
    And "Medizin" "table_row" should exist

  @javascript @accessibility
  Scenario: The policy page is accessible
    Given I log in as "admin"
    When I navigate to "Plugins > Question bank plugins > Academic Toolkit > Policy presets" in site administration
    Then the page should meet accessibility standards
