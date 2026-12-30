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
 * Lists the orders of the Turmite gateway, or the payment updates of one order.
 *
 * @package    paygw_turmite
 * @copyright  2026 Turmite <contact@turmite.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core_reportbuilder\system_report_factory;
use paygw_turmite\reportbuilder\local\entities\order;
use paygw_turmite\reportbuilder\local\systemreports\orders;

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$orderid = optional_param('order', 0, PARAM_INT);

admin_externalpage_setup('paygw_turmite_payments', '', $orderid ? ['order' => $orderid] : [], '', ['pagelayout' => 'report']);

if (!$orderid) {
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('report', 'paygw_turmite'));
    echo system_report_factory::create(orders::class, context_system::instance())->output();
    echo $OUTPUT->footer();
    die;
}

$order = $DB->get_record('paygw_turmite_orders', ['id' => $orderid]);
if (!$order) {
    throw new moodle_exception('ordernotfound', 'paygw_turmite', new moodle_url('/payment/gateway/turmite/report.php'));
}
$user = core_user::get_user($order->userid);

$details = new html_table();
$details->attributes['class'] = 'generaltable w-auto';
$rows = [
    get_string('user') => $user ? html_writer::link(new moodle_url('/user/profile.php', ['id' => $user->id]), fullname($user)) : '',
    get_string('item', 'paygw_turmite') => s(order::item_name($order->component, $order->itemid)),
    get_string('amount', 'paygw_turmite') => \core_payment\helper::get_cost_as_string((float) $order->amount, $order->currency),
    get_string('status') => get_string('status_' . $order->status, 'paygw_turmite'),
    get_string('invoiceid', 'paygw_turmite') => html_writer::link($order->invoiceurl ?? '', $order->invoiceid ?? ''),
    get_string('timecreated') => userdate($order->timecreated),
];
foreach ($rows as $label => $value) {
    $header = new html_table_cell($label);
    $header->header = true;
    $header->scope = 'row';
    $details->data[] = [$header, $value];
}

$updates = new html_table();
$updates->head = [
    get_string('time'),
    get_string('turmiteid', 'paygw_turmite'),
    get_string('status'),
    get_string('received', 'paygw_turmite'),
    get_string('transaction', 'paygw_turmite'),
    get_string('note', 'paygw_turmite'),
];
foreach ($DB->get_records('paygw_turmite_events', ['orderid' => $order->id], 'id DESC') as $event) {
    $note = $event->note ? get_string('note_' . $event->note, 'paygw_turmite') : '';
    $updates->data[] = [
        userdate($event->timecreated, get_string('strftimedatetimeshortaccurate', 'langconfig')),
        s($event->turmiteid),
        s($event->status),
        s(get_string('receivedof', 'paygw_turmite', [
            'received' => $event->received,
            'amount' => $event->payamount,
            'coin' => strtoupper($event->paycurrency),
        ])),
        html_writer::span(s($event->txhash), 'text-break'),
        $event->mismatch ? $note . ' ' . s("($event->mismatch)") : $note,
    ];
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('ordernumber', 'paygw_turmite', $order->id));
echo html_writer::table($details);
echo $OUTPUT->heading(get_string('paymentupdates', 'paygw_turmite'), 3, 'mt-4');
echo $updates->data
    ? html_writer::table($updates)
    : $OUTPUT->notification(get_string('noupdates', 'paygw_turmite'), \core\output\notification::NOTIFY_INFO, false);
$back = new moodle_url('/payment/gateway/turmite/report.php');
echo html_writer::link($back, get_string('back'), ['class' => 'btn btn-secondary mt-3']);
echo $OUTPUT->footer();
