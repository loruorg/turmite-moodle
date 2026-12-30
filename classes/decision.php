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
 * Decides what a payment update changes. It has no side effects.
 *
 * @package    paygw_turmite
 * @copyright  2026 Turmite <contact@turmite.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class decision {
    /** @var string The user has not paid yet. */
    public const WAITING = 'waiting';
    /** @var string The merchant must look at the payment. */
    public const ONHOLD = 'onhold';
    /** @var string Paid, but Moodle could not deliver the item. */
    public const UNDELIVERED = 'undelivered';
    /** @var string Paid and delivered. */
    public const PAID = 'paid';
    /** @var string The payment window closed. */
    public const EXPIRED = 'expired';
    /** @var string The payment failed. */
    public const FAILED = 'failed';
    /** @var string The merchant sent the money back. */
    public const REFUNDED = 'refunded';

    /**
     * Constructor.
     *
     * @param bool $pay save the payment and deliver the item
     * @param string|null $status new status of the order, null for no change
     * @param string|null $note reason for the merchant: mismatch, partial, short, double, more, late or older
     * @param string[] $mismatch fields of the update that do not agree with the order
     */
    private function __construct(
        /** @var bool Save the payment and deliver the item. */
        public readonly bool $pay = false,
        /** @var string|null New status of the order. */
        public readonly ?string $status = null,
        /** @var string|null Reason for the merchant. */
        public readonly ?string $note = null,
        /** @var string[] Fields that do not agree with the order. */
        public readonly array $mismatch = [],
    ) {
    }

    /**
     * Compares a payment update with the order and with the earlier updates.
     *
     * @param payment $payment
     * @param \stdClass $order row of paygw_turmite_orders
     * @param array $seen latest update time of each payment of the order, by payment ID
     * @return self
     */
    public static function make(payment $payment, \stdClass $order, array $seen): self {
        $waspaid = !empty($order->paymentid);
        $paidbythis = $waspaid && $order->turmiteid === $payment->id;

        $mismatch = [];
        if ($payment->invoiceid === '' || $payment->invoiceid !== (string) $order->invoiceid) {
            $mismatch[] = 'invoice_id';
        }
        if ($payment->pricecurrency !== strtolower($order->currency)) {
            $mismatch[] = 'price_currency';
        }
        if ($payment->priceamount === '' || $payment->priceamount !== payment::decimal($order->amount)) {
            $mismatch[] = 'price_amount';
        }
        if ($mismatch) {
            return new self(false, $waspaid ? null : self::ONHOLD, 'mismatch', $mismatch);
        }

        if (in_array($payment->status, ['waiting', 'confirming', 'confirmed'], true)) {
            return new self();
        }

        // Turmite repeats a failed update for two days, so an old status can arrive after a newer one.
        if (isset($seen[$payment->id]) && strcmp($payment->updated, $seen[$payment->id]) < 0) {
            return new self(false, null, 'late');
        }

        if ($payment->status === 'finished') {
            if (!$waspaid) {
                return new self(true);
            }
            return new self(false, null, $paidbythis ? 'more' : 'double');
        }
        if ($payment->status === 'refunded' && $waspaid) {
            return new self(false, $paidbythis ? self::REFUNDED : null);
        }

        // The customer can change the coin, which makes a new payment. The old one then expires.
        foreach (array_keys($seen) as $id) {
            if (self::compare_ids((string) $id, $payment->id) > 0) {
                return new self(false, null, 'older');
            }
        }

        if ($waspaid) {
            return new self();
        }
        return match ($payment->status) {
            'partially_paid' => new self(false, self::ONHOLD, 'partial'),
            'refunded' => new self(false, self::REFUNDED),
            'expired' => $order->status === self::ONHOLD
                ? new self(false, null, $order->note === 'partial' ? 'short' : null)
                : new self(false, self::EXPIRED),
            'failed' => new self(false, self::FAILED),
            default => new self(),
        };
    }

    /**
     * Compares two decimal IDs that can be larger than an integer.
     *
     * @param string $a
     * @param string $b
     * @return int
     */
    private static function compare_ids(string $a, string $b): int {
        return strlen($a) <=> strlen($b) ?: strcmp($a, $b);
    }
}
