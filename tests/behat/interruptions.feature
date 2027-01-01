@mod @mod_collabspace @javascript
Feature: Nothing is lost when something comes in between
  In order to rely on the workspace
  As a member of a group or a teacher
  I need my work and my place after a break, a change of my group or a change of a program

  Background:
    Given the following "users" exist:
      | username         | firstname | lastname |
      | marybrindlewood  | Mary      | Brindle  |
      | annaquillfeather | Anna      | Muster   |
      | ben              | Ben       | Okafor   |
      | cho              | Cho       | Lin      |
    And the following "courses" exist:
      | fullname         | shortname |
      | Algorithms & Co. | ALGO      |
    And the following "course enrolments" exist:
      | user             | course | role           |
      | marybrindlewood  | ALGO   | editingteacher |
      | annaquillfeather | ALGO   | student        |
      | ben              | ALGO   | student        |
      | cho              | ALGO   | student        |
    And the following "groups" exist:
      | name   | course | idnumber |
      | Team A | ALGO   | A        |
      | Team B | ALGO   | B        |
    And the following "group members" exist:
      | user             | group |
      | annaquillfeather | A     |
      | ben              | A     |
      | annaquillfeather | B     |
      | cho              | B     |
    And the following "activities" exist:
      | activity    | name         | course | idnumber | editormode | preset_code | groupmode | grade |
      | collabspace | Shared notes | ALGO   | doc      | doc        | blank       | 1         | 100   |
      | collabspace | Median       | ALGO   | code     | code       | pair        | 1         | 0     |

  Scenario: The login ends while somebody writes, and the text is saved after a new login in another tab
    Given I am on the "Shared notes" "collabspace activity" page logged in as annaquillfeather
    And I click on ".csp-text" "css_element"
    And I type "Before the break."
    And I wait "3" seconds
    When the session of "annaquillfeather" ends for the workspace
    And I type " After the break, p<0.05."
    And I wait until ".csp-status-ended" "css_element" exists
    And I click on "Log in" "link" in the ".csp-banners" "css_element"
    And I switch to a second window
    And I set the field "Username" to "annaquillfeather"
    And I set the field "Password" to "annaquillfeather"
    And I press "Log in"
    And I wait to be redirected
    And I switch to the main window
    And I wait until ".csp-status-ended" "css_element" does not exist
    And I wait "2" seconds
    And I am on the "Shared notes" "collabspace activity" page logged in as ben
    Then I should see "Before the break."
    And I should see "After the break, p<0.05."

  Scenario: Somebody is taken out of the group while the page is open
    Given I am on the "Shared notes" "collabspace activity" page logged in as ben
    And I click on ".csp-text" "css_element"
    And I type "Still a member."
    And I wait "3" seconds
    When "ben" is taken out of the group "A" of the workspace
    And I type " Not any more."
    And I wait until ".csp-status-refused" "css_element" exists
    Then "Load again" "button" should exist in the ".csp-banners" "css_element"
    And I am on the "Shared notes" "collabspace activity" page logged in as annaquillfeather
    And I should see "Still a member."
    And I should not see "Not any more."

  Scenario: The receipt does not call somebody deleted who has only left the group
    Given I am on the "Shared notes" "collabspace activity" page logged in as annaquillfeather
    And I click on ".csp-text" "css_element"
    And I type "Written by Anna."
    And I wait "3" seconds
    And I am on the "Shared notes" "collabspace activity" page logged in as ben
    And I click on "More" "button" in the ".csp-actions" "css_element"
    And I click on "//*[@role='menuitem'][contains(., 'Hand in')]" "xpath_element"
    And I click on "Hand in" "button" in the "dialog" "css_element"
    And I should see "Anna Muster" in the "#region-main" "css_element"
    When "annaquillfeather" is taken out of the group "A" of the workspace
    And I reload the page
    Then I should see "SHA-256"
    And I should see "100" in the "Participant" "table_row"
    And I should not see "Deleted user"

  Scenario: A teacher grades the second group of somebody after a long break
    Given I am on the "Shared notes" "collabspace activity" page logged in as annaquillfeather
    And I am on the "Shared notes" "collabspace activity" page logged in as cho
    And I am on the "Shared notes" "collabspace activity" page logged in as marybrindlewood
    And I navigate to "Grading" in current page administration
    And I click on "Anna Muster" "link"
    And I click on "Team B" "link" in the "#region-main" "css_element"
    And I set the field "Grade (out of 100)" to "12"
    When the session of "marybrindlewood" ends for the workspace
    And I press "Save changes"
    And I set the field "Username" to "marybrindlewood"
    And I set the field "Password" to "marybrindlewood"
    And I press "Log in"
    Then the field "Grade (out of 100)" matches value ""
    And I set the field "Grade (out of 100)" to "85"
    And I click on "Grade and feedback for all 2 members of the group" "checkbox"
    And I press "Save changes"
    And I should see "Saved for 2 people."
    And I am on the "Shared notes" "collabspace activity" page logged in as cho
    And I should see "Your grade: 85.00"
    And I am on the "Shared notes" "collabspace activity" page logged in as ben
    And I should not see "Your grade"

  Scenario: The tests run against the program as it is now
    Given I am on the "Median" "collabspace activity" page logged in as annaquillfeather
    And I click on "Run tests" "button"
    And I wait until "1 of 4 tests passed" "text" exists
    When I click on "main.py" "button"
    And I replace the open program with "median = lambda numbers: sorted(numbers)[1]"
    And I click on "Run tests" "button"
    Then I wait until "2 of 4 tests passed" "text" exists
