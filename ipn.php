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
 * Receives the payment updates (IPN) of the Turmite server.
 *
 * The server has no session here. The signature of the request protects this page.
 *
 * @package    paygw_turmite
 * @copyright  2026 Turmite <contact@turmite.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core_payment\account_gateway;
use paygw_turmite\orders;
use paygw_turmite\payment;
use paygw_turmite\signature;

define('NO_MOODLE_COOKIES', true);
define('NO_DEBUG_DISPLAY', true);

// phpcs:ignore moodle.Files.RequireLogin.Missing
require(__DIR__ . '/../../../config.php');

$PAGE->set_context(context_system::instance());

$reply = static function (int $status, string $error = ''): never {
    http_response_code($status);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode($error === '' ? ['ok' => true] : ['ok' => false, 'error' => $error]);
    die;
};

$accountid = optional_param('account', 0, PARAM_INT);
$gateway = account_gateway::get_record(['accountid' => $accountid, 'gateway' => 'turmite']);
$body = (string) file_get_contents('php://input');
$timestamp = (string) ($_SERVER['HTTP_X_TURMITE_TIMESTAMP'] ?? '');
$signature = (string) ($_SERVER['HTTP_X_TURMITE_SIGNATURE'] ?? '');
if (!$gateway || !signature::verify($body, $timestamp, $signature, $gateway->get_configuration()['ipnsecret'] ?? '')) {
    $reply(401, 'bad signature');
}
if (!is_array(json_decode($body, true))) {
    $reply(400, 'bad json');
}
$payment = payment::from_json($body);
if ($payment === null) {
    // A test event has no payment.
    $reply(200);
}

try {
    $found = orders::apply($accountid, $payment);
} catch (Throwable $e) {
    debugging("Turmite: the update for the payment {$payment->id} failed: " . $e->getMessage(), DEBUG_NORMAL);
    $reply(500, 'internal error');
}
$found ? $reply(200) : $reply(404, 'order not found');
