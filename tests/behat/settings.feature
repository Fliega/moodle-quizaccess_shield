@quizaccess @quizaccess_shield @javascript
Feature: Configure Shield for a quiz
  In order to protect a quiz against solver tools
  As a teacher
  I need to turn Shield on and pick a mode in the quiz settings

  Background:
    Given the following "courses" exist:
      | fullname                     | shortname |
      | Grundlagen der Statistik     | STAT1     |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Lena      | Müller   |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | STAT1  | editingteacher |
    And the following "activities" exist:
      | activity | name       | course |
      | quiz     | Endprüfung | STAT1  |

  Scenario: Turn Shield on with the active proctor mode
    Given I am on the "Endprüfung" "quiz activity editing" page logged in as "teacher1"
    And I expand all fieldsets
    When I set the following fields to these values:
      | Use Shield | Yes                                      |
      | Mode       | Active proctor (disclosure and heartbeat) |
    And I press "Save and display"
    Then I should see "Open the Shield integrity report"
    And I am on the "Endprüfung" "quiz activity editing" page
    And I expand all fieldsets
    And the field "Mode" matches value "Active proctor (disclosure and heartbeat)"

  Scenario: Canvas option only shows for high security
    Given I am on the "Endprüfung" "quiz activity editing" page logged in as "teacher1"
    And I expand all fieldsets
    When I set the field "Use Shield" to "Yes"
    And I set the field "Mode" to "Silent (forensics and anti-scraping)"
    Then I should not see "Draw question text on a canvas"
    And I set the field "Mode" to "High security (canvas text, strict heartbeat)"
    And I should see "Draw question text on a canvas"
