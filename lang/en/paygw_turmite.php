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
 * Texts of the Turmite payment gateway.
 *
 * @package    paygw_turmite
 * @copyright  2026 Turmite <contact@turmite.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['amount'] = 'Amount';
$string['apikey'] = 'API key';
$string['apikey_help'] = 'An API key of your Turmite project. It starts with tm_. You make it in the Turmite dashboard, on the API keys page of the project.';
$string['deliveryfailed'] = 'The plugin that sells the item did not deliver it.';
$string['eventdeliveryfailed'] = 'Turmite order paid, but not delivered';
$string['eventinvoicefailed'] = 'Turmite invoice not created';
$string['gatewaydescription'] = 'Pay with cryptocurrency. The next page shows the amount and the address.';
$string['gatewayname'] = 'Crypto';
$string['invoicefailed'] = 'The crypto payment could not start. Try again later, or select another payment type.';
$string['invoiceid'] = 'Turmite invoice';
$string['ipnsecret'] = 'IPN secret';
$string['ipnsecret_help'] = 'The IPN secret of the same Turmite project. Moodle uses it to check that a payment update comes from your server.';
$string['ipnurl'] = 'IPN URL';
$string['ipnurl_help'] = 'Your Turmite server sends the payment updates to this URL, so it must be able to reach it. Moodle gives the URL to Turmite with each invoice. You do not have to copy it.';
$string['item'] = 'Item';
$string['note'] = 'Note';
$string['note_double'] = 'A second payment for this order finished. Check if you must send money back.';
$string['note_late'] = 'An older update arrived late. It changed nothing.';
$string['note_mismatch'] = 'The payment does not agree with the order. Check it in Turmite.';
$string['note_more'] = 'More money arrived after the order was paid.';
$string['note_older'] = 'An update of an older payment. It changed nothing.';
$string['note_partial'] = 'The user sent a part of the amount and can still send the rest.';
$string['note_short'] = 'The payment expired, and the user sent only a part of the amount.';
$string['noupdates'] = 'Turmite sent no payment updates for this order.';
$string['openingpaymentpage'] = 'Opening the payment page...';
$string['openpaymentpage'] = 'Open the payment page';
$string['order'] = 'Order';
$string['ordernotfound'] = 'This order does not exist.';
$string['ordernumber'] = 'Order {$a}';
$string['paymentnotcompleted'] = 'The payment was not completed. You can start it again.';
$string['paymentreceived'] = 'We received your crypto payment.';
$string['paymentstatus'] = 'Payment status';
$string['paymentupdates'] = 'Payment updates';
$string['pluginname'] = 'Turmite crypto payments';
$string['pluginname_desc'] = 'Users pay with Bitcoin, Monero, USDT, USDC and other coins on your own Turmite server. Enter the URL, the API key and the IPN secret of the server in a <a href="{$a}">payment account</a>.';
$string['privacy:metadata:events'] = 'The payment updates that the Turmite server sent for an order.';
$string['privacy:metadata:events:received'] = 'The amount and the coin that arrived.';
$string['privacy:metadata:events:status'] = 'The status of the payment.';
$string['privacy:metadata:events:timecreated'] = 'The time when the update arrived.';
$string['privacy:metadata:events:turmiteid'] = 'The ID of the payment on the Turmite server.';
$string['privacy:metadata:events:txhash'] = 'The hash of the transaction on the blockchain.';
$string['privacy:metadata:orders'] = 'The orders that a user started to pay for with cryptocurrency.';
$string['privacy:metadata:orders:amount'] = 'The price and its currency.';
$string['privacy:metadata:orders:invoice'] = 'The ID and the URL of the invoice on the Turmite server.';
$string['privacy:metadata:orders:item'] = 'The item that the user pays for.';
$string['privacy:metadata:orders:returnurl'] = 'The page where the user started the payment.';
$string['privacy:metadata:orders:status'] = 'The status of the order.';
$string['privacy:metadata:orders:timecreated'] = 'The time when the user started the payment.';
$string['privacy:metadata:orders:timemodified'] = 'The time of the last change of the order.';
$string['privacy:metadata:orders:userid'] = 'The ID of the user who pays.';
$string['privacy:metadata:turmite'] = 'To make an invoice, the plugin sends data of the order to the Turmite server that the site administrator runs. It sends no name and no email address.';
$string['privacy:metadata:turmite:description'] = 'The description of the item, for example the name of the course.';
$string['privacy:metadata:turmite:orderid'] = 'The ID of the order.';
$string['received'] = 'Received';
$string['receivedof'] = '{$a->received} of {$a->amount} {$a->coin}';
$string['report'] = 'Turmite payments';
$string['returnonhold'] = 'We received a payment update that needs a check. Contact the site support.';
$string['returnpartial'] = 'We received only a part of the amount. Open the payment page to send the rest.';
$string['returnrefunded'] = 'This payment was refunded.';
$string['returnundelivered'] = 'We received your payment, but we could not give you access yet. Contact the site support if this page shows the same message in one hour.';
$string['returnwaiting'] = 'The payment is not confirmed yet. This page checks it every 10 seconds. You can also leave the page: you get access when the payment is confirmed.';
$string['status_expired'] = 'Expired';
$string['status_failed'] = 'Failed';
$string['status_onhold'] = 'On hold';
$string['status_paid'] = 'Paid';
$string['status_refunded'] = 'Refunded';
$string['status_undelivered'] = 'Paid, not delivered';
$string['status_waiting'] = 'Waiting for payment';
$string['transaction'] = 'Transaction';
$string['turmiteid'] = 'Turmite payment';
$string['url'] = 'Turmite URL';
$string['url_help'] = 'The site URL of your Turmite server, for example https://pay.example.com. It can have a path. If the server has a private address or a port other than 80 and 443, allow it in Site administration > General > Security > HTTP security.';
$string['urlinvalid'] = 'The URL must look like https://pay.example.com.';
