<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Test data of the Turmite gateway.
 *
 * @package    paygw_turmite
 * @copyright  2026 Turmite <contact@turmite.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class paygw_turmite_generator extends component_generator_base {
    /** @var string[] Settings of a gateway that is ready. */
    public const CONFIG = ['url' => 'https://pay.example.com', 'apikey' => 'tm_test', 'ipnsecret' => 'secret'];

    /**
     * Creates a course that costs money, and its payment account with this gateway.
     *
     * @param array $data cost, currency and config
     * @return stdClass course, accountid and itemid (ID of the enrolment instance)
     */
    public function create_paid_course(array $data = []): stdClass {
        global $DB;

        $account = $this->datagenerator->get_plugin_generator('core_payment')->create_payment_account(['gateways' => 'turmite']);
        \core_payment\helper::save_payment_gateway((object) [
            'accountid' => $account->get('id'),
            'gateway' => 'turmite',
            'enabled' => 1,
            'config' => json_encode($data['config'] ?? self::CONFIG),
        ]);
        $course = $this->datagenerator->create_course();
        $itemid = enrol_get_plugin('fee')->add_instance($course, [
            'customint1' => $account->get('id'),
            'cost' => $data['cost'] ?? 12.5,
            'currency' => $data['currency'] ?? 'EUR',
            'roleid' => $DB->get_field('role', 'id', ['shortname' => 'student']),
        ]);
        return (object) ['course' => $course, 'accountid' => (int) $account->get('id'), 'itemid' => (int) $itemid];
    }

    /**
     * Creates an order with an invoice.
     *
     * @param array $data fields of paygw_turmite_orders, with userid
     * @return stdClass the order
     */
    public function create_order(array $data): stdClass {
        global $DB;

        $time = time();
        $data += [
            'accountid' => 0, 'component' => 'enrol_fee', 'paymentarea' => 'fee', 'itemid' => 0,
            'amount' => '12.5', 'currency' => 'EUR',
            'invoiceid' => '4522625843', 'invoiceurl' => 'https://pay.example.com/i/abc', 'status' => 'waiting',
            'timeexpires' => $time + DAYSECS, 'timecreated' => $time, 'timemodified' => $time,
        ];
        $id = $DB->insert_record('paygw_turmite_orders', (object) $data);
        return $DB->get_record('paygw_turmite_orders', ['id' => $id], '*', MUST_EXIST);
    }
}
