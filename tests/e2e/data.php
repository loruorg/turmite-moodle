<?php
// Creates test data on a Moodle site. Prints JSON. run.mjs sends this file to PHP in the container of the site:
//   php -- setup                      turns on "Enrolment on payment", creates a payment account without settings
//   php -- course ACCOUNT COST CURRENCY   creates a user and a course that costs money
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
require_once($CFG->libdir . '/testing/generator/data_generator.php');
require_once($CFG->libdir . '/testing/generator/component_generator_base.php');
\core\session\manager::set_user(get_admin());

[, $command] = $argv;
if ($command === 'setup') {
    \core\plugininfo\enrol::enable_plugin('fee', 1);
    $account = \core_payment\helper::save_payment_account((object) ['name' => 'School account', 'idnumber' => '', 'enabled' => 1]);
    // The test of the settings page needs the default of a site: no private hosts.
    echo json_encode(['account' => $account->get('id'), 'gateways' => $CFG->paygw_plugins_sortorder]);
} else {
    [, , $account, $cost, $currency] = $argv;
    $generator = new testing_data_generator();
    $name = 'student' . bin2hex(random_bytes(4));
    $user = $generator->create_user([
        'username' => $name, 'password' => 'Turmite-testbed-1', 'firstname' => 'Ada', 'lastname' => 'Miller', 'email' => "$name@example.com",
    ]);
    $course = $generator->create_course(['fullname' => 'Introduction to botany', 'shortname' => $name]);
    $enrol = enrol_get_plugin('fee')->add_instance($course, [
        'customint1' => $account, 'cost' => $cost, 'currency' => $currency, 'roleid' => $DB->get_field('role', 'id', ['shortname' => 'student']),
    ]);
    echo json_encode(['user' => $user->id, 'username' => $name, 'course' => $course->id, 'enrol' => $enrol]);
}
