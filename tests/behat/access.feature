@quizaccess @quizaccess_shield @javascript
Feature: Findings of Shield reach only the people they are meant for
  In order to treat students fairly
  As an institution
  I need findings, timelines and leaks to stay with the staff who are responsible for the student

  Background:
    Given the following "courses" exist:
      | fullname             | shortname |
      | Advanced Networking  | NET2      |
      | Software Engineering | SE1       |
    And the following "users" exist:
      | username  | firstname | lastname |
      | lena      | Lena      | Müller   |
      | omar      | Omar      | Haddad   |
      | ingrid    | Ingrid    | Berg     |
      | sofia     | Sofia     | Keller   |
      | noah      | Noah      | O'Brien  |
      | colleague | Paul      | Fischer  |
    And the following "roles" exist:
      | shortname   | name        | archetype |
      | invigilator | Invigilator |           |
    And the following "role capabilities" exist:
      | role        | mod/quiz:view | quizaccess/shield:liveproctor | moodle/site:accessallgroups |
      | invigilator | allow         | allow                         | allow                       |
    And the following "course enrolments" exist:
      | user      | course | role           |
      | lena      | NET2   | editingteacher |
      | omar      | NET2   | teacher        |
      | ingrid    | NET2   | invigilator    |
      | sofia     | NET2   | student        |
      | noah      | NET2   | student        |
      | colleague | SE1    | editingteacher |
    And the following "groups" exist:
      | name    | course | idnumber |
      | Monday  | NET2   | MON      |
      | Tuesday | NET2   | TUE      |
    And the following "group members" exist:
      | user  | group |
      | omar  | MON   |
      | sofia | MON   |
      | noah  | TUE   |
    And the following "activities" exist:
      | activity | name       | course | groupmode |
      | quiz     | Final exam | NET2   | 1         |
      | quiz     | Mock exam  | NET2   | 0         |
    And the following "question categories" exist:
      | contextlevel | reference | name           |
      | Course       | NET2      | Test questions |
    And the following "questions" exist:
      | questioncategory | qtype | name | questiontext                    |
      | Test questions   | essay | E1   | Describe the TCP handshake.     |
    And quiz "Final exam" contains the following questions:
      | question | page |
      | E1       | 1    |
    And quiz "Mock exam" contains the following questions:
      | question | page |
      | E1       | 1    |
    And the following "quizaccess_shield > settings" exist:
      | quiz       | tier |
      | Final exam | 1    |
      | Mock exam  | 1    |
    And user "sofia" has started an attempt at quiz "Final exam"
    And user "noah" has started an attempt at quiz "Final exam"
    And the following "quizaccess_shield > events" exist:
      | quiz       | user  | type | slot | evidence                 |
      | Final exam | sofia | copy | 1    | {"chars":12,"intext":1}  |
      | Final exam | noah  | copy | 1    | {"chars":27,"intext":1}  |
    And the following "quizaccess_shield > snapshots" exist:
      | quiz       | user  | slot | chars | delta  | second |
      | Final exam | sofia | 1    | 60    | typed  | 10     |
      | Final exam | sofia | 1    | 460   | pasted | 20     |

  Scenario: The tutor of one group works with the attempts of that group only
    Given I am on the "Final exam" "quizaccess_shield > Report" page logged in as "omar"
    Then I should see "Sofia Keller"
    And I should not see "Noah O'Brien"
    When I follow "Live console"
    Then I should see "Sofia Keller" in the "[data-region=qsh-card]" "css_element"
    And I should not see "Noah O'Brien"
    When I follow "Inspect"
    Then I should see "Sofia Keller"
    And I should see "chars: 12"
    When I am on the "Final exam > noah" "quizaccess_shield > Attempt" page
    Then I should not see "Noah O'Brien"
    And I should not see "chars: 27"

  Scenario: The decoder names a student of the own group and keeps silent about others
    Given I am on the "Final exam" "quizaccess_shield > Decoder" page logged in as "omar"
    When I enter a leak of "sofia" from "Final exam" into the decoder of Quiz Shield
    And I press "Decode"
    Then I should see "Sofia Keller"
    When I enter a leak of "noah" from "Final exam" into the decoder of Quiz Shield
    And I press "Decode"
    Then I should see "No watermark found."
    And I should not see "Noah O'Brien"

  Scenario: An invigilator watches the running attempts and is not sent to refused pages
    Given I am on the "Final exam" "quiz activity" page logged in as "ingrid"
    And I should not see "Open the Shield integrity report"
    When I follow "Open the Shield live console"
    Then I should see "Sofia Keller"
    And I should see "Noah O'Brien"
    And I should not see "Inspect"
    And I should not see "Question heatmap" in the ".nav-tabs" "css_element"
    And I should not see "Leak decoder"
    And the "Report" page of "Final exam" should be refused by Quiz Shield
    And the "Attempt" page of "Final exam > sofia" should be refused by Quiz Shield
    And the "Decoder" page of "Final exam" should be refused by Quiz Shield

  Scenario Outline: Students, guests and teachers of other courses are refused everywhere
    Given I am on the "Homepage" page logged in as "<user>"
    Then the "Report" page of "Final exam" should be refused by Quiz Shield
    And the "Live" page of "Final exam" should be refused by Quiz Shield
    And the "Heatmap" page of "Final exam" should be refused by Quiz Shield
    And the "Decoder" page of "Final exam" should be refused by Quiz Shield
    And the "Attempt" page of "Final exam > sofia" should be refused by Quiz Shield

    Examples:
      | user      |
      | sofia     |
      | colleague |
      | guest     |

  Scenario: An attempt is not shown through the address of another quiz
    Given I am on the "Final exam > sofia" "quizaccess_shield > Attempt" page logged in as "lena"
    And I should see "chars: 12"
    When I am on the "Final exam > sofia > Mock exam" "quizaccess_shield > Attempt" page
    Then I should not see "Sofia Keller"
    And I should not see "chars: 12"

  Scenario: A teacher goes through the construction of an essay
    Given I am on the "Final exam > sofia" "quizaccess_shield > Attempt" page logged in as "lena"
    When I press "Load timeline"
    Then I should see "60 characters typed, 400 characters pasted."
    And "[aria-label='Move through the timeline']" "css_element" should exist
