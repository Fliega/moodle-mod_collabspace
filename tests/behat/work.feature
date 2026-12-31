@mod @mod_collabspace @javascript @accessibility
Feature: Groups work together in one workspace
  In order to learn from each other
  As a member of a group
  I need to write, draw and program in the same workspace

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | teacher  | Sarah     | Jenkins  |
      | anna     | Anna      | Muster   |
      | ben      | Ben       | Okafor   |
    And the following "courses" exist:
      | fullname         | shortname |
      | Algorithms & Co. | ALGO      |
    And the following "course enrolments" exist:
      | user    | course | role           |
      | teacher | ALGO   | editingteacher |
      | anna    | ALGO   | student        |
      | ben     | ALGO   | student        |
    And the following "groups" exist:
      | name   | course | idnumber |
      | Team A | ALGO   | A        |
    And the following "group members" exist:
      | user | group |
      | anna | A     |
      | ben  | A     |
    And the following "activities" exist:
      | activity    | name         | course | idnumber | editormode | preset_board | preset_code | groupmode |
      | collabspace | Shared notes | ALGO   | doc      | doc        | blank        | blank       | 1         |
      | collabspace | Diagram      | ALGO   | board    | board      | system       | blank       | 1         |
      | collabspace | Median       | ALGO   | code     | code       | blank        | pair        | 1         |

  Scenario: One member writes, the other one reads, answers and comments
    Given I am on the "Shared notes" "collabspace activity" page logged in as anna
    And I click on ".csp-text" "css_element"
    And I type "Sorting takes time."
    And I wait until "Saved" "text" exists
    And I wait "3" seconds
    When I am on the "Shared notes" "collabspace activity" page logged in as ben
    Then I should see "Sorting takes time."
    And the page should meet accessibility standards
    And I click on "Comments" "button"
    And I click on "Comment" "button" in the ".csp-panel" "css_element"
    And I set the field "Your comment" to "How much time?"
    And I click on "Save" "button" in the "dialog" "css_element"
    And I should see "How much time?" in the ".csp-panel" "css_element"
    And I wait "3" seconds
    And I am on the "Shared notes" "collabspace activity" page logged in as anna
    And I click on "Comments" "button"
    And I should see "Ben Okafor" in the ".csp-panel" "css_element"
    And I should see "How much time?" in the ".csp-panel" "css_element"

  Scenario: The texts of a drawing can be read
    Given I am on the "Diagram" "collabspace activity" page logged in as anna
    When I click on "As text" "button"
    Then I should see "Gateway" in the "dialog" "css_element"
    And I should see "Database" in the "dialog" "css_element"

  Scenario: The unit tests of a program run in the browser
    Given I am on the "Median" "collabspace activity" page logged in as anna
    When I click on "Run tests" "button"
    And I wait until "1 of 4 tests passed" "text" exists
    Then I should see "test_odd_number_of_values"
    And the page should meet accessibility standards
