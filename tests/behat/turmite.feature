@paygw @paygw_turmite
Feature: Crypto payments with a Turmite server
  In order to sell access to a course
  As an administrator
  I connect a payment account to my Turmite server

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Student   | 1        | student1@example.com |
      | manager1 | Manager   | 1        | manager1@example.com |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | manager1 | C1     | manager |
    And the following "core_payment > payment accounts" exist:
      | name     | gateways |
      | Account1 | turmite  |

  @javascript
  Scenario: The gateway needs a URL, a key and a secret
    Given I log in as "admin"
    And I navigate to "Payments > Payment accounts" in site administration
    And I click on "Turmite crypto payments" "link" in the "Account1" "table_row"
    When I set the following fields to these values:
      | Enable      | 1                       |
      | Turmite URL | ftp://pay.example.com   |
    And I press "Save changes"
    Then I should see "The URL must look like https://pay.example.com."
    And I should see "Required" in the "API key" "form_row"
    And I should see "Required" in the "IPN secret" "form_row"
    And I set the following fields to these values:
      | Turmite URL | https://pay.example.com |
      | API key     | tm_test                 |
      | IPN secret  | secret                  |
    And I press "Save changes"
    And I should see "Account1"
    And I should not see "The URL must look like"

  @javascript
  Scenario: A user sees a plain sentence when the payment cannot start
    Given I log in as "admin"
    And I navigate to "Plugins > Enrolments > Manage enrol plugins" in site administration
    And I click on "Enable" "link" in the "Enrolment on payment" "table_row"
    And I am on the "Course 1" "enrolment methods" page logged in as "manager1"
    And I select "Enrolment on payment" from the "Add method" singleselect
    And I set the following fields to these values:
      | Payment account | Account1 |
      | Enrolment fee   | 123.45   |
      | Currency        | Euro     |
    And I press "Add method"
    And I am on the "Course 1" "course" page logged in as "student1"
    When I press "Select payment type"
    And I should see "Crypto" in the "Select payment type" "dialogue"
    And I click on "Proceed" "button" in the "Select payment type" "dialogue"
    Then I should see "The crypto payment could not start."

  Scenario: The administrator sees the orders
    When I log in as "admin"
    And I navigate to "Reports > Turmite payments" in site administration
    Then I should see "Nothing to display"
