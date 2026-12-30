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

namespace paygw_turmite;

use core_payment\helper;

/**
 * Creates the orders of this gateway and applies the payment updates to them.
 *
 * @package    paygw_turmite
 * @copyright  2026 Turmite <contact@turmite.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class orders {
    /** @var int Seconds to wait for another request that works on the same order. */
    private const LOCK_TIMEOUT = 25;

    /** @var int An open invoice must have this many seconds left to be used again. */
    private const TIME_TO_PAY = 10 * MINSECS;

    /**
     * Gives the URL of the page where the user pays for an item. An open invoice of the same user, item and price is used again.
     *
     * @param string $component component that sells the item
     * @param string $paymentarea payment area of the component
     * @param int $itemid ID of the item in the payment area
     * @param int $userid user who pays
     * @param string $description text that the user sees on the payment page
     * @param string $returnurl page of this site where the user started the payment
     * @param api|null $api client, for tests
     * @return string
     * @throws api_exception when the Turmite server makes no invoice
     */
    public static function start_payment(
        string $component,
        string $paymentarea,
        int $itemid,
        int $userid,
        string $description,
        string $returnurl,
        ?api $api = null
    ): string {
        if (!in_array('turmite', helper::get_available_gateways($component, $paymentarea, $itemid))) {
            throw new \moodle_exception('gatewaynotfound', 'payment');
        }
        $payable = helper::get_payable($component, $paymentarea, $itemid);
        $config = helper::get_gateway_configuration($component, $paymentarea, $itemid, 'turmite');
        $surcharge = helper::get_gateway_surcharge('turmite');
        $cost = helper::get_rounded_cost($payable->get_amount(), $payable->get_currency(), $surcharge);

        $key = implode(':', ['user', $userid, $component, $paymentarea, $itemid]);
        return self::locked($key, static function () use (
            $component,
            $paymentarea,
            $itemid,
            $userid,
            $description,
            $returnurl,
            $payable,
            $config,
            $cost,
            $api
        ): string {
            global $DB;

            $order = (object) [
                'accountid' => $payable->get_account_id(),
                'component' => $component,
                'paymentarea' => $paymentarea,
                'itemid' => $itemid,
                'userid' => $userid,
                'amount' => payment::decimal(number_format($cost, 4, '.', '')),
                'currency' => $payable->get_currency(),
            ];
            foreach ($DB->get_records('paygw_turmite_orders', (array) $order, 'id DESC') as $open) {
                $canpay = $open->status === decision::WAITING && $open->timeexpires > time() + self::TIME_TO_PAY;
                if ($open->invoiceurl && ($canpay || ($open->status === decision::ONHOLD && $open->note === 'partial'))) {
                    return $open->invoiceurl;
                }
            }

            $order->status = decision::WAITING;
            $order->returnurl = $returnurl === '' ? null : $returnurl;
            $order->timecreated = $order->timemodified = time();
            $order->id = $DB->insert_record('paygw_turmite_orders', $order);

            $return = new \moodle_url('/payment/gateway/turmite/return.php', ['id' => $order->id]);
            try {
                $invoice = ($api ?? new api($config))->create_invoice([
                    'price_amount' => $order->amount,
                    'price_currency' => strtolower($order->currency),
                    'order_id' => (string) $order->id,
                    'order_description' => \core_text::substr($description, 0, 255),
                    'ipn_callback_url' => self::get_ipn_url($order->accountid)->out(false),
                    'success_url' => $return->out(false),
                    'cancel_url' => (new \moodle_url($return, ['cancel' => 1]))->out(false),
                ]);
            } catch (api_exception $e) {
                $DB->delete_records('paygw_turmite_orders', ['id' => $order->id]);
                event\invoice_failed::create_from_exception($order, $e)->trigger();
                throw $e;
            }
            $order->invoiceid = $invoice->id;
            $order->invoiceurl = $invoice->url;
            $order->timeexpires = $invoice->expires;
            $DB->update_record('paygw_turmite_orders', $order);
            return $order->invoiceurl;
        });
    }

    /**
     * URL that gets the payment updates of a payment account.
     *
     * @param int $accountid
     * @return \moodle_url
     */
    public static function get_ipn_url(int $accountid): \moodle_url {
        return new \moodle_url('/payment/gateway/turmite/ipn.php', ['account' => $accountid]);
    }

    /**
     * Applies a payment update to its order.
     *
     * @param int $accountid payment account that got the update
     * @param payment $payment
     * @return bool false when the account has no such order
     */
    public static function apply(int $accountid, payment $payment): bool {
        global $DB;

        $conditions = ['id' => $payment->orderid, 'accountid' => $accountid];
        if (preg_match('/^\d{1,10}$/D', $payment->orderid) !== 1 || !$DB->record_exists('paygw_turmite_orders', $conditions)) {
            return false;
        }
        self::locked('order:' . (int) $payment->orderid, static function () use ($conditions, $payment): void {
            global $DB;

            $order = $DB->get_record('paygw_turmite_orders', $conditions, '*', MUST_EXIST);
            self::save_update($order, $payment);
            if ($order->status === decision::UNDELIVERED && $payment->status === 'finished') {
                self::deliver($order);
            }
        });
        return true;
    }

    /**
     * Saves a payment update with its change of the order. A repeated update changes nothing.
     *
     * @param \stdClass $order row of paygw_turmite_orders
     * @param payment $payment
     */
    private static function save_update(\stdClass $order, payment $payment): void {
        global $DB;

        $seen = [];
        foreach ($DB->get_records('paygw_turmite_events', ['orderid' => $order->id], 'id') as $event) {
            if (
                $event->turmiteid === $payment->id && $event->status === $payment->status && $event->received === $payment->received
            ) {
                return;
            }
            $seen[$event->turmiteid] = max($seen[$event->turmiteid] ?? '', $event->updated);
        }
        $decision = decision::make($payment, $order, $seen);

        $transaction = $DB->start_delegated_transaction();
        $DB->insert_record('paygw_turmite_events', (object) [
            'orderid' => $order->id,
            'turmiteid' => $payment->id,
            'status' => $payment->status,
            'received' => \core_text::substr($payment->received, 0, 80),
            'payamount' => \core_text::substr($payment->payamount, 0, 80),
            'paycurrency' => \core_text::substr($payment->paycurrency, 0, 32),
            'network' => \core_text::substr($payment->network, 0, 32),
            'txhash' => \core_text::substr($payment->txhash, 0, 128),
            'updated' => \core_text::substr($payment->updated, 0, 32),
            'note' => $decision->note,
            'mismatch' => $decision->mismatch ? implode(', ', $decision->mismatch) : null,
            'timecreated' => time(),
        ]);
        if ($decision->pay) {
            $order->turmiteid = $payment->id;
            $order->paymentid = helper::save_payment(
                (int) $order->accountid,
                $order->component,
                $order->paymentarea,
                (int) $order->itemid,
                (int) $order->userid,
                (float) $order->amount,
                $order->currency,
                'turmite'
            );
            $order->status = decision::UNDELIVERED;
            $order->note = null;
        } else if ($decision->status !== null) {
            $order->status = $decision->status;
            $order->note = $decision->note;
        } else if (in_array($decision->note, ['mismatch', 'short', 'double', 'more'], true)) {
            $order->note = $decision->note;
        }
        $order->timemodified = time();
        $DB->update_record('paygw_turmite_orders', $order);
        $transaction->allow_commit();
    }

    /**
     * Delivers a paid order. The delivery and the new status go into the database together, so it happens one time only.
     *
     * @param \stdClass $order row of paygw_turmite_orders
     * @throws \Throwable when the component cannot deliver the item
     */
    private static function deliver(\stdClass $order): void {
        global $DB;

        $transaction = $DB->start_delegated_transaction();
        try {
            $delivered = helper::deliver_order(
                $order->component,
                $order->paymentarea,
                (int) $order->itemid,
                (int) $order->paymentid,
                (int) $order->userid
            );
            if (!$delivered) {
                throw new \moodle_exception('deliveryfailed', 'paygw_turmite');
            }
            $DB->update_record('paygw_turmite_orders', (object) [
                'id' => $order->id,
                'status' => decision::PAID,
                'timemodified' => time(),
            ]);
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            try {
                $transaction->rollback($e);
            } finally {
                event\delivery_failed::create_from_exception($order, $e)->trigger();
            }
        }
    }

    /**
     * Runs the task while no other request works on the same thing.
     *
     * @param string $key
     * @param callable $task
     * @return mixed result of the task
     */
    private static function locked(string $key, callable $task): mixed {
        $lock = \core\lock\lock_config::get_lock_factory('paygw_turmite')->get_lock($key, self::LOCK_TIMEOUT);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }
        try {
            return $task();
        } finally {
            $lock->release();
        }
    }
}
