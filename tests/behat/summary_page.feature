@local @local_quiz_summary_option
Feature: Skip the summary of attempt page
  In order to finish a quiz in one step when the teacher chose it
  As a student
  I need Finish attempt on the last page to submit the attempt when the summary page is hidden

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email               |
      | student  | Student   | One      | student@example.com |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user    | course | role    |
      | student | C1     | student |
    And the following "activities" exist:
      | activity | name        | course | idnumber | navmethod |
      | quiz     | Quiz hidden | C1     | quizh    | free      |
      | quiz     | Quiz shown  | C1     | quizs    | free      |
    And the following "question categories" exist:
      | contextlevel    | reference | name           |
      | Activity module | quizh     | Test questions |
    And the following "questions" exist:
      | questioncategory | qtype     | name | questiontext   |
      | Test questions   | truefalse | TF1  | First question |
    And quiz "Quiz hidden" contains the following questions:
      | question | page |
      | TF1      | 1    |
    And quiz "Quiz shown" contains the following questions:
      | question | page |
      | TF1      | 1    |
    And I am on the "Quiz hidden" "quiz activity editing" page logged in as "admin"
    And I set the field "Summary page" to "Hide"
    And I press "Save and display"
    And I log out

  Scenario: Finish attempt on the last page submits the attempt when the summary page is hidden
    Given I am on the "Quiz hidden" "mod_quiz > View" page logged in as "student"
    When I press "Attempt quiz"
    And I click on "Finish attempt ..." "button" in the "region-main" "region"
    Then I should not see "Summary of attempt"
    And I should see "Finish review"

  Scenario: Finish attempt on the last page opens the summary page when it is shown
    Given I am on the "Quiz shown" "mod_quiz > View" page logged in as "student"
    When I press "Attempt quiz"
    And I click on "Finish attempt ..." "button" in the "region-main" "region"
    Then I should see "Summary of attempt"
    And I should not see "Finish review"
