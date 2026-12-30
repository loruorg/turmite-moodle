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
 * The user comes back from the payment page of the Turmite server.
 *
 * This page shows the state of the order. Only a payment update (IPN) changes it.
 *
 * @package    paygw_turmite
 * @copyright  2026 Turmite <contact@turmite.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use core_payment\helper;
use paygw_turmite\decision;

require(__DIR__ . '/../../../config.php');

$id = required_param('id', PARAM_INT);
$cancel = optional_param('cancel', 0, PARAM_BOOL);

require_login(null, false);

$url = new moodle_url('/payment/gateway/turmite/return.php', ['id' => $id]);
$PAGE->set_url($url);
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('paymentstatus', 'paygw_turmite'));
$PAGE->set_heading($SITE->fullname);

$order = $DB->get_record('paygw_turmite_orders', ['id' => $id, 'userid' => $USER->id]);
if (!$order) {
    throw new moodle_exception('ordernotfound', 'paygw_turmite', new moodle_url('/'));
}
$returnurl = new moodle_url($order->returnurl ?? '/');

if ($order->status === decision::PAID) {
    try {
        $successurl = helper::get_success_url($order->component, $order->paymentarea, $order->itemid);
    } catch (Throwable $e) {
        // The item can be deleted after the payment.
        $successurl = $returnurl;
    }
    redirect($successurl, get_string('paymentreceived', 'paygw_turmite'), null, notification::NOTIFY_SUCCESS);
}
if ($cancel && in_array($order->status, [decision::WAITING, decision::EXPIRED, decision::FAILED], true)) {
    redirect($returnurl, get_string('paymentnotcompleted', 'paygw_turmite'), null, notification::NOTIFY_INFO);
}

$canpay = ($order->status === decision::WAITING && $order->timeexpires > time())
    || ($order->status === decision::ONHOLD && $order->note === 'partial');
[$message, $type] = match (true) {
    $order->status === decision::UNDELIVERED => ['returnundelivered', notification::NOTIFY_WARNING],
    $order->status === decision::REFUNDED => ['returnrefunded', notification::NOTIFY_INFO],
    $order->status === decision::ONHOLD => [$canpay ? 'returnpartial' : 'returnonhold', notification::NOTIFY_WARNING],
    $canpay => ['returnwaiting', notification::NOTIFY_INFO],
    default => ['paymentnotcompleted', notification::NOTIFY_INFO],
};
if ($canpay) {
    $PAGE->set_periodic_refresh_delay(10);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('paymentstatus', 'paygw_turmite'));
echo $OUTPUT->notification(get_string($message, 'paygw_turmite'), $type, false);
if ($canpay) {
    $label = get_string('openpaymentpage', 'paygw_turmite');
    echo html_writer::link($order->invoiceurl, $label, ['class' => 'btn btn-primary me-2 mr-2']);
}
echo html_writer::link($returnurl, get_string('back'), ['class' => 'btn btn-secondary']);
echo $OUTPUT->footer();
