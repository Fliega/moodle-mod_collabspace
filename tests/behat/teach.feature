@mod @mod_collabspace @javascript @accessibility
Feature: Teachers follow, grade and collect the work of groups
  In order to support and grade the work of groups
  As a teacher
  I need to see how the work came about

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

  Scenario: A teacher creates a whiteboard
    Given I am on the "ALGO" "Course" page logged in as teacher
    When I add a collabspace activity to course "ALGO" section "1" and I fill the form with:
      | Name       | Mind map |
      | Whiteboard | board    |
    And I am on the "Mind map" "collabspace activity" page logged in as anna
    Then I should see "Show everything"

  Scenario: A grade with feedback appears above the workspace
    Given the following "activities" exist:
      | activity    | name         | course | idnumber | grade | groupmode |
      | collabspace | Shared notes | ALGO   | doc      | 100   | 1         |
    And I am on the "Shared notes" "collabspace activity" page logged in as anna
    And I click on ".csp-text" "css_element"
    And I type "Sorting takes time."
    And I wait "3" seconds
    And I am on the "Shared notes" "collabspace activity" page logged in as teacher
    Then I should see "Team A"
    And the page should meet accessibility standards
    When I navigate to "Grading" in current page administration
    And the page should meet accessibility standards
    And I click on "Anna Muster" "link"
    And I should see "Contributions"
    And I set the field "Grade (out of 100)" to "85"
    And I set the field "Feedback" to "Name the algorithm."
    And I click on "Grade and feedback for all 2 members of the group" "checkbox"
    And I press "Save changes"
    And I should see "Saved for 2 people."
    And I am on the "Shared notes" "collabspace activity" page logged in as ben
    Then I should see "Your grade: 85.00"
    And I should see "Name the algorithm."

  Scenario: Drafts of the first phase come together in the group phase
    Given the following "activities" exist:
      | activity    | name   | course | idnumber | jigsaw | groupmode |
      | collabspace | Review | ALGO   | doc      | 1      | 1         |
    And I am on the "Review" "collabspace activity" page logged in as anna
    And I should see "First phase: you work alone."
    And I click on ".csp-text" "css_element"
    And I type "Draft of Anna."
    And I wait "3" seconds
    And I am on the "Review" "collabspace activity" page logged in as ben
    And I should not see "Draft of Anna."
    And I am on the "Review" "collabspace activity" page logged in as teacher
    When I click on "Start group phase" "button"
    And I click on "Start group phase" "button" in the "dialog" "css_element"
    And I wait "2" seconds
    And I am on the "Review" "collabspace activity" page logged in as ben
    Then I should see "Draft of Anna."

  Scenario: Handed in work is closed, and the receipt proves what it was
    Given the following "activities" exist:
      | activity    | name   | course | idnumber | groupmode |
      | collabspace | Report | ALGO   | doc      | 1         |
    And I am on the "Report" "collabspace activity" page logged in as anna
    And I click on ".csp-text" "css_element"
    And I type "Final text."
    And I wait "3" seconds
    When I click on "More" "button" in the ".csp-actions" "css_element"
    And I click on "//*[@role='menuitem'][contains(., 'Hand in')]" "xpath_element"
    And I click on "Hand in" "button" in the "dialog" "css_element"
    Then I should see "SHA-256"
    And I should see "It was not changed after it was handed in."
    And the page should meet accessibility standards
    And I am on the "Report" "collabspace activity" page logged in as ben
    And I should see "This workspace was handed in. It can only be read."
