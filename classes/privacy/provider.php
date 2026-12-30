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

namespace paygw_turmite\privacy;

use context;
use context_user;
use core_payment\privacy\paygw_provider;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\core_userlist_provider;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Describes, exports and deletes the personal data of the Turmite gateway.
 *
 * An order can exist without a payment in Moodle, so the orders are in the context of the user. The payment subsystem also asks for
 * the data of the paid orders in its own contexts.
 *
 * @package    paygw_turmite
 * @copyright  2026 Turmite <contact@turmite.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\plugin\provider,
    core_userlist_provider,
    paygw_provider {
    #[\Override]
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('paygw_turmite_orders', [
            'userid' => 'privacy:metadata:orders:userid',
            'component' => 'privacy:metadata:orders:item',
            'paymentarea' => 'privacy:metadata:orders:item',
            'itemid' => 'privacy:metadata:orders:item',
            'amount' => 'privacy:metadata:orders:amount',
            'currency' => 'privacy:metadata:orders:amount',
            'invoiceid' => 'privacy:metadata:orders:invoice',
            'invoiceurl' => 'privacy:metadata:orders:invoice',
            'returnurl' => 'privacy:metadata:orders:returnurl',
            'status' => 'privacy:metadata:orders:status',
            'timecreated' => 'privacy:metadata:orders:timecreated',
            'timemodified' => 'privacy:metadata:orders:timemodified',
        ], 'privacy:metadata:orders');
        $collection->add_database_table('paygw_turmite_events', [
            'turmiteid' => 'privacy:metadata:events:turmiteid',
            'status' => 'privacy:metadata:events:status',
            'received' => 'privacy:metadata:events:received',
            'paycurrency' => 'privacy:metadata:events:received',
            'txhash' => 'privacy:metadata:events:txhash',
            'timecreated' => 'privacy:metadata:events:timecreated',
        ], 'privacy:metadata:events');
        $collection->add_external_location_link('turmite', [
            'orderid' => 'privacy:metadata:turmite:orderid',
            'amount' => 'privacy:metadata:orders:amount',
            'description' => 'privacy:metadata:turmite:description',
        ], 'privacy:metadata:turmite');
        return $collection;
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;

        $contextlist = new contextlist();
        if ($DB->record_exists('paygw_turmite_orders', ['userid' => $userid])) {
            $contextlist->add_user_context($userid);
        }
        return $contextlist;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if ($context instanceof context_user) {
            $sql = 'SELECT userid FROM {paygw_turmite_orders} WHERE userid = :userid';
            $userlist->add_from_sql('userid', $sql, ['userid' => $context->instanceid]);
        }
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;

        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist as $context) {
            if (!$context instanceof context_user || (int) $context->instanceid !== $userid) {
                continue;
            }
            foreach ($DB->get_records('paygw_turmite_orders', ['userid' => $userid], 'id') as $order) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'paygw_turmite'), 'order-' . $order->id],
                    self::describe($order)
                );
            }
        }
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(context $context) {
        if ($context instanceof context_user) {
            self::delete_orders('userid = :userid', ['userid' => $context->instanceid]);
        }
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist as $context) {
            if ($context instanceof context_user && (int) $context->instanceid === $userid) {
                self::delete_orders('userid = :userid', ['userid' => $userid]);
            }
        }
    }

    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist) {
        $context = $userlist->get_context();
        if ($context instanceof context_user && in_array($context->instanceid, $userlist->get_userids())) {
            self::delete_orders('userid = :userid', ['userid' => $context->instanceid]);
        }
    }

    /**
     * Exports the order of a payment in Moodle.
     *
     * @param context $context
     * @param array $subcontext place of the payment in the export
     * @param \stdClass $payment row of the payments table
     */
    public static function export_payment_data(context $context, array $subcontext, \stdClass $payment) {
        global $DB;

        $subcontext[] = get_string('gatewayname', 'paygw_turmite');
        foreach ($DB->get_records('paygw_turmite_orders', ['paymentid' => $payment->id]) as $order) {
            writer::with_context($context)->export_data($subcontext, self::describe($order));
        }
    }

    /**
     * Deletes the orders of payments in Moodle.
     *
     * @param string $paymentsql query that selects the IDs of the payments
     * @param array $paymentparams parameters of the query
     */
    public static function delete_data_for_payment_sql(string $paymentsql, array $paymentparams) {
        self::delete_orders("paymentid IN ($paymentsql)", $paymentparams);
    }

    /**
     * Deletes orders with their payment updates.
     *
     * @param string $where condition on paygw_turmite_orders
     * @param array $params
     */
    private static function delete_orders(string $where, array $params): void {
        global $DB;

        $orders = "SELECT id FROM {paygw_turmite_orders} WHERE $where";
        $DB->delete_records_select('paygw_turmite_events', "orderid IN ($orders)", $params);
        $DB->delete_records_select('paygw_turmite_orders', $where, $params);
    }

    /**
     * The data of an order in a form that a person can read.
     *
     * @param \stdClass $order row of paygw_turmite_orders
     * @return \stdClass
     */
    private static function describe(\stdClass $order): \stdClass {
        global $DB;

        $updates = $DB->get_records('paygw_turmite_events', ['orderid' => $order->id], 'id');
        return (object) [
            'item' => "$order->component, $order->paymentarea, $order->itemid",
            'amount' => "$order->amount $order->currency",
            'status' => get_string('status_' . $order->status, 'paygw_turmite'),
            'invoiceid' => $order->invoiceid,
            'invoiceurl' => $order->invoiceurl,
            'returnurl' => $order->returnurl,
            'timecreated' => transform::datetime($order->timecreated),
            'timemodified' => transform::datetime($order->timemodified),
            'updates' => array_values(array_map(static fn(\stdClass $event): array => [
                'turmiteid' => $event->turmiteid,
                'status' => $event->status,
                'received' => trim("$event->received $event->paycurrency"),
                'txhash' => $event->txhash,
                'timecreated' => transform::datetime($event->timecreated),
            ], $updates)),
        ];
    }
}
