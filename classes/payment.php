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

/**
 * A payment of the Turmite server, from the body of a payment update (IPN).
 *
 * @package    paygw_turmite
 * @copyright  2026 Turmite <contact@turmite.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class payment {
    /** @var string ID of the payment. It can be larger than an integer. */
    public string $id;
    /** @var string Status, for example "finished". */
    public string $status;
    /** @var string ID of the order in this plugin. */
    public string $orderid;
    /** @var string ID of the invoice. */
    public string $invoiceid;
    /** @var string Price as a decimal string. */
    public string $priceamount;
    /** @var string Currency of the price, in lower case. */
    public string $pricecurrency;
    /** @var string Amount asked, in the coin. */
    public string $payamount;
    /** @var string Amount received, in the coin. */
    public string $received;
    /** @var string Ticker of the coin. */
    public string $paycurrency;
    /** @var string Network of the coin. */
    public string $network;
    /** @var string Hash of the latest deposit transaction. */
    public string $txhash;
    /** @var string Time of the last change on the Turmite server, ISO 8601 in UTC. */
    public string $updated;

    /**
     * Reads the body of a payment update.
     *
     * @param string $body JSON
     * @return self|null null when the body is not a JSON object with a payment
     */
    public static function from_json(string $body): ?self {
        // Numbers become strings, so an amount and an ID keep each digit.
        $body = (string) preg_replace_callback(
            '/"(?:[^"\\\\]++|\\\\.)*+"|-?\d[\d.eE+-]*/s',
            static fn(array $token): string => $token[0][0] === '"' ? $token[0] : '"' . $token[0] . '"',
            $body
        );
        $data = json_decode($body, true, 64);
        if (!is_array($data)) {
            return null;
        }
        $text = static fn(string $key): string => is_string($data[$key] ?? null) ? $data[$key] : '';

        $payment = new self();
        $payment->id = $text('payment_id');
        $payment->status = $text('payment_status');
        if (preg_match('/^\d{1,20}$/D', $payment->id) !== 1 || preg_match('/^[a-z_-]{1,32}$/D', $payment->status) !== 1) {
            return null;
        }
        $payment->orderid = $text('order_id');
        $payment->invoiceid = $text('invoice_id');
        $payment->priceamount = self::decimal($text('price_amount'));
        $payment->pricecurrency = strtolower($text('price_currency'));
        $payment->payamount = self::decimal($text('pay_amount'));
        $payment->received = self::decimal($text('actually_paid'));
        $payment->paycurrency = $text('pay_currency');
        $payment->network = $text('network');
        $payment->txhash = $text('payin_hash');
        $payment->updated = $text('updated_at');
        return $payment;
    }

    /**
     * A number without an exponent and without zeros at the end: 1.50e-7 is "0.00000015".
     *
     * @param string $value JSON number
     * @return string empty when the value is not a positive number or zero
     */
    public static function decimal(string $value): string {
        if (preg_match('/^(\d+)(?:\.(\d+))?(?:[eE]([+-]?\d{1,2}))?$/D', $value, $part) !== 1) {
            return '';
        }
        $digits = $part[1] . ($part[2] ?? '');
        $point = strlen($part[1]) + (int) ($part[3] ?? 0);
        if ($point < 1) {
            $digits = str_repeat('0', 1 - $point) . $digits;
            $point = 1;
        }
        $digits = str_pad($digits, $point, '0');
        $whole = ltrim(substr($digits, 0, $point), '0');
        $fraction = rtrim(substr($digits, $point), '0');
        return ($whole === '' ? '0' : $whole) . ($fraction === '' ? '' : '.' . $fraction);
    }
}
