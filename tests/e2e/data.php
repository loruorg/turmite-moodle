<?php
// Creates test data on a Moodle site. Prints JSON. run.mjs sends this file to PHP in the container of the site:
//   php -- setup                      turns on "Enrolment on payment", creates a payment account without settings
//   php -- course ACCOUNT COST CURRENCY   creates a user and a course that costs money
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
require_once($CFG->libdir . '/ddllib.php');
require_once($CFG->libdir . '/testing/generator/data_generator.php');
require_once($CFG->libdir . '/testing/generator/component_generator_base.php');
\core\session\manager::set_user(get_admin());

[, $command] = $argv;
if ($command === 'setup') {
    \core\plugininfo\enrol::enable_plugin('fee', 1);
    $account = \core_payment\helper::save_payment_account((object) ['name' => 'School account', 'idnumber' => '', 'enabled' => 1]);
    // All sites use one Turmite server, so each one needs its own order IDs.
    $first = $CFG->branch * 1000;
    if (!$DB->record_exists_select('paygw_turmite_orders', 'id >= ?', [$first])) {
        $DB->import_record('paygw_turmite_orders', (object) [
            'id' => $first, 'accountid' => 0, 'component' => '-', 'paymentarea' => '-', 'itemid' => 0, 'userid' => 0, 'amount' => '0',
            'currency' => 'EUR', 'status' => 'expired', 'timecreated' => 0, 'timemodified' => 0,
        ]);
        $DB->get_manager()->reset_sequence(new xmldb_table('paygw_turmite_orders'));
        $DB->delete_records('paygw_turmite_orders', ['id' => $first]);
    }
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
