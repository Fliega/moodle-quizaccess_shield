@quizaccess @quizaccess_shield @accessibility
Feature: Shield reports for teachers
  In order to review integrity findings
  As a teacher
  I need to open the attempts list, the heatmap, the live console and the decoder

  Background:
    Given the following "courses" exist:
      | fullname             | shortname |
      | Advanced Networking  | NET2      |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | James     | Carter   |
      | student1 | Sofia     | Keller   |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | NET2   | editingteacher |
      | student1 | NET2   | student        |
    And the following "activities" exist:
      | activity | name       | course |
      | quiz     | Final exam | NET2   |
    And the following "question categories" exist:
      | contextlevel | reference | name           |
      | Course       | NET2      | Test questions |
    And the following "questions" exist:
      | questioncategory | qtype     | name | questiontext                          |
      | Test questions   | truefalse | TF1  | TCP guarantees in-order delivery.     |
    And quiz "Final exam" contains the following questions:
      | question | page |
      | TF1      | 1    |
    And the following "quizaccess_shield > settings" exist:
      | quiz       | tier |
      | Final exam | 2    |

  Scenario: Teacher opens the report pages
    Given I am on the "Final exam" "quiz activity" page logged in as "teacher1"
    When I follow "Open the Shield integrity report"
    Then I should see "Shield: Final exam"
    And I should see "Attempts sorted by score"
    And I follow "Question heatmap"
    And I should see "No question-level telemetry yet."
    And I follow "Leak decoder"
    And I set the field "Leaked text" to "Some text without a watermark"
    And I press "Decode"
    And I should see "No watermark found."

  @javascript
  Scenario: Live console loads and meets accessibility standards
    Given I am on the "Final exam" "quiz activity" page logged in as "teacher1"
    When I follow "Open the Shield integrity report"
    And I follow "Live console"
    Then I should see "No running attempts match."
    And the page should meet accessibility standards

  Scenario: Students cannot open the report
    Given I am on the "Final exam" "quiz activity" page logged in as "student1"
    Then I should not see "Open the Shield integrity report"
    And I should see "This quiz records integrity information"

  Scenario: Students confirm the integrity notice before the attempt
    Given I am on the "Final exam" "quiz activity" page logged in as "student1"
    When I press "Attempt quiz"
    Then I should see "Integrity notice"
    And I press "Start attempt"
    And I should see "Please confirm that you have read the integrity notice."
    And I set the field "I have read the integrity notice." to "1"
    And I press "Start attempt"
    And I should see "TCP guarantees in-order delivery."

  Scenario: Course overview lists Shield quizzes
    Given I am on the "Advanced Networking" "Course" page logged in as "teacher1"
    When I navigate to "Quiz integrity (Shield)" in current page administration
    Then I should see "Final exam"

  Scenario: Course overview shows special characters of a quiz name once
    Given the following "activities" exist:
      | activity | name           | course |
      | quiz     | Risk & control | NET2   |
    And the following "quizaccess_shield > settings" exist:
      | quiz           | tier |
      | Risk & control | 1    |
    And I am on the "Advanced Networking" "Course" page logged in as "teacher1"
    When I navigate to "Quiz integrity (Shield)" in current page administration
    Then I should see "Risk & control"
    And I should not see "&amp;"
