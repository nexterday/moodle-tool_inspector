@tool @tool_inspector @javascript
Feature: Find out why somebody cannot see something
  In order to help people without long searches
  As a teacher or a member of the support team
  I need the exact cause and a text I can send

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email             |
      | sam      | Sam       | Student  | sam@example.com   |
      | kim      | Kim       | Student  | kim@example.com   |
      | tess     | Tess      | Teacher  | tess@example.com  |
      | mia      | Mia       | Manager  | mia@example.com   |
    And the following "courses" exist:
      | fullname  | shortname |
      | Biology 1 | BIO       |
      | History 1 | HIS       |
    And the following "course enrolments" exist:
      | user | course | role           |
      | sam  | BIO    | student        |
      | kim  | BIO    | student        |
      | tess | BIO    | editingteacher |
    And the following "system role assigns" exist:
      | user | role    | contextlevel |
      | mia  | manager | System       |
    And the following "groups" exist:
      | name  | course | idnumber |
      | Lab A | BIO    | LABA     |
    And the following "group members" exist:
      | user | group |
      | kim  | LABA  |
    And the following "activities" exist:
      | activity | course | name         | idnumber | visible |
      | page     | BIO    | Cell reading | cells    | 1       |
      | page     | BIO    | Secret page  | secret   | 0       |

  Scenario: A teacher finds the cause from the menu of an activity and gets a reply
    Given I am on the "Secret page" "page activity" page logged in as tess
    When I navigate to "Inspector" in current page administration
    And I set the field "Person" to "Sam"
    And I press "Inspect"
    Then I should see "Sam Student cannot open \"Secret page\""
    And I should see "The activity is hidden."
    And I should see "Confirmed"
    And the field "Reply to send" matches multiline:
      """
      Hello Sam,

      This is about "Secret page".

      The activity is hidden at the moment. Your teacher decides when it is shown.

      Please write to us if it still does not work.
      """
    And I should not see "Report for a ticket"
    And I should not see "Stored values"
    And I follow "Open the settings of the activity"
    And I should see "Common module settings"

  Scenario: Support staff finds a person by username and sees the stored values
    Given I am on the "tool_inspector > One person" page logged in as mia
    And I should see "Choose a person."
    When I set the field "Quick start" to "sam"
    And I press "Inspect"
    Then I should see "Sam Student can open \"this site\""
    And I set the field "Course" to "History"
    And I should see "Sam Student cannot open \"History 1\""
    And I should see "The person is not enrolled in this course"
    And the field "Report for a ticket" does not match value ""

  Scenario: Several people with the same name
    Given I am on the "BIO" "tool_inspector > One person" page logged in as tess
    When I set the field "Quick start" to "Student"
    And I press "Inspect"
    Then I should see "Several people fit."

  Scenario: A whole class in groups
    Given I am on the "cells" "tool_inspector > Whole class" page logged in as tess
    When I press "Check 3 people"
    Then I should see "0 of 3 people cannot open or use this activity."
    And I am on the "secret" "tool_inspector > Whole class" page
    And I press "Check 3 people"
    And I should see "2 of 3 people cannot open or use this activity."
    And I should see "The activity is hidden."
    And I set the field "Search in names and causes" to "Kim"
    And I should not see "Sam Student"
    And I follow "Kim Student"
    And I should see "Kim Student cannot open \"Secret page\""

  Scenario: The path of a permission
    Given I am on the "cells" "tool_inspector > Permissions" page logged in as tess
    When I set the field "Person" to "Sam"
    And I set the field "Permission" to "page:view"
    And I press "Inspect"
    Then I should see "Sam Student has this permission"
    And I should see "Role \"Student\", given in"

  Scenario: Condition of the course and of the site
    Given I am on the "BIO" "tool_inspector > Health" page logged in as tess
    Then I should see "No problem found"
    And I should not see "Web services" in the ".tool_inspector-menu" "css_element"
    And I am on the "tool_inspector > Site" page logged in as mia
    And I should see "Search the whole site for damaged data"
    And I press "Search the whole site for damaged data"
    And I should not see "Search the whole site for damaged data"
    And I am on the "tool_inspector > Messages" page
    And I set the field "Message as it was shown" to "Sorry, but you do not currently have permissions to do that (Manage activities)."
    And I press "Find"
    And I should see "The person lacks the permission named in the message."
    And I am on the "tool_inspector > Web services" page
    And I should see "Choose an account and a web service."

  Scenario: Learners do not get the inspector
    Given I am on the "cells" "Activity" page logged in as sam
    Then "Inspector" "link" should not exist

  @accessibility
  Scenario: The pages meet accessibility standards
    Given I am on the "secret" "tool_inspector > One person" page logged in as mia
    When I set the field "Person" to "Sam"
    And I press "Inspect"
    Then I should see "The activity is hidden."
    And the ".tool_inspector-menu" "css_element" should meet accessibility standards
    And the ".tool_inspector-result" "css_element" should meet accessibility standards
    And I am on the "secret" "tool_inspector > Whole class" page
    And I press "Check 3 people"
    And I should see "2 of 3 people"
    And the ".tool_inspector-class" "css_element" should meet accessibility standards
    And I am on the "tool_inspector > Site" page
    And the ".tool_inspector-result" "css_element" should meet accessibility standards
