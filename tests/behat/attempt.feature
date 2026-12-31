@quizaccess @quizaccess_shield @javascript
Feature: An attempt with Shield is not disturbed
  In order to finish my exam and to be judged fairly
  As a student
  I need to keep my attempt when something fails, and to be able to paste my own words

  Background:
    Given the following "courses" exist:
      | fullname            | shortname |
      | Advanced Networking | NET2      |
    And the following "users" exist:
      | username | firstname | lastname |
      | student1 | Sofia     | Keller   |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | NET2   | student |
    And the following "activities" exist:
      | activity | name       | course |
      | quiz     | Final exam | NET2   |
    And the following "question categories" exist:
      | contextlevel | reference | name           |
      | Course       | NET2      | Test questions |
    And the following "questions" exist:
      | questioncategory | qtype       | name | questiontext                        |
      | Test questions   | shortanswer | SA1  | Which protocol delivers in order?   |
    And quiz "Final exam" contains the following questions:
      | question | page |
      | SA1      | 1    |
    And the following "quizaccess_shield > settings" exist:
      | quiz       | tier | honeypot | decoy |
      | Final exam | 1    | 0        | 0     |
    And the following config values are set as admin:
      | heartbeatinterval | 10 | quizaccess_shield |
      | homoglyphs        | 0  | quizaccess_shield |
    And I am on the "Final exam" "mod_quiz > View" page logged in as "student1"
    And I press "Attempt quiz"

  Scenario: The attempt stays open when the login ends
    When the login of "student1" has ended during the attempt with Quiz Shield
    And I paste "TCP" into the answer protected by Shield
    And I wait "14" seconds
    Then I should see "Finish attempt"

  Scenario: Own text in another alphabet is not taken for the question
    When I paste "Протокол TCP гарантирует порядок доставки пакетов" into the answer protected by Shield
    Then the last paste should be recorded by Shield as "own text"

  Scenario: Text with the look-alike letters of the watermark is recognised
    When I paste "Which prоtocol delivers in order?" into the answer protected by Shield
    Then the last paste should be recorded by Shield as "question text"

  Scenario: Recorded events keep the login of a student who stays on one page
    When the login of "student1" was unused for "30" minutes during the attempt with Quiz Shield
    And I paste "TCP" into the answer protected by Shield
    And I wait "14" seconds
    Then the login of "student1" should have been extended by Quiz Shield

  Scenario: Two tabs with the same attempt do not interrupt each other
    Given the following "quizaccess_shield > settings" exist:
      | quiz       | tier | honeypot | decoy |
      | Final exam | 2    | 0        | 0     |
    And I am on the "Final exam" "mod_quiz > View" page
    And I press "Continue your attempt"
    And I set the field "I have read the integrity notice." to "1"
    And I press "Start attempt"
    When I open the attempt with Quiz Shield in a second tab
    And I wait "30" seconds
    Then the heartbeats of the attempt should be accepted by Quiz Shield

  Scenario: What was typed last arrives although the student leaves the page at once
    When I set the field with xpath "//div[contains(@class, 'que')]//input[@type='text']" to ""
    And I click on "//div[contains(@class, 'que')]//input[@type='text']" "xpath_element"
    And I type "The Transmission Control Protocol numbers every segment."
    And I press "Finish attempt ..."
    Then I should see "Answer saved"
    And Quiz Shield should have recorded a "typing_burst" event for question 1
    And I press "Submit all and finish"
    And I click on "Submit all and finish" "button" in the "Submit all your answers and finish?" "dialogue"
    And I should see "Finished"
