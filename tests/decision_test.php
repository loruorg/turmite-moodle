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

#[\PHPUnit\Framework\Attributes\CoversClass(\paygw_turmite\decision::class)]
/**
 * Tests of the decision about a payment update.
 *
 * @package    paygw_turmite
 * @copyright  2026 Turmite <contact@turmite.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_turmite\decision
 */
final class decision_test extends \basic_testcase {
    /**
     * Each case: change of the update, change of the order, seen payments, then the expected pay, status and note.
     *
     * @return array[]
     */
    public static function decision_provider(): array {
        $paid = ['status' => 'paid', 'paymentid' => '7', 'turmiteid' => '50'];
        $hold = ['status' => 'onhold', 'note' => 'partial'];
        $newer = ['60' => '2027-01-01T00:00:00.000Z'];
        return [
            'paid' => [[], [], [], true, null, null],
            'paid after a part' => [[], $hold, [], true, null, null],
            'paid late' => [[], ['status' => 'expired'], [], true, null, null],
            'paid with an older payment' => [[], [], $newer, true, null, null],
            'more money for the same payment' => [[], $paid, [], false, null, 'more'],
            'a second payment' => [['id' => '51'], $paid, [], false, null, 'double'],
            'no money yet' => [['status' => 'waiting'], [], [], false, null, null],
            'confirming' => [['status' => 'confirming'], $hold, [], false, null, null],
            'a part' => [['status' => 'partially_paid'], [], [], false, 'onhold', 'partial'],
            'a part of an older payment' => [['status' => 'partially_paid'], [], $newer, false, null, 'older'],
            'a part after the payment' => [['status' => 'partially_paid'], $paid, [], false, null, null],
            'expired' => [['status' => 'expired'], [], [], false, 'expired', null],
            'expired after a part' => [['status' => 'expired'], $hold, [], false, null, 'short'],
            'the user changed the coin' => [['status' => 'expired'], [], $newer, false, null, 'older'],
            'expired after the payment' => [['status' => 'expired'], $paid, [], false, null, null],
            'failed' => [['status' => 'failed'], [], [], false, 'failed', null],
            'refunded' => [['status' => 'refunded'], $paid, [], false, 'refunded', null],
            'another payment refunded' => [['status' => 'refunded', 'id' => '51'], $paid, [], false, null, null],
            'a part refunded' => [['status' => 'refunded'], $hold, [], false, 'refunded', null],
            'paid, but the refund came first' => [
                [], ['status' => 'refunded'], ['50' => '2027-01-02T00:00:00.000Z'], false, null, 'late',
            ],
            'unknown status' => [['status' => 'sending'], [], [], false, null, null],
            'wrong amount' => [['priceamount' => '9.99'], [], [], false, 'onhold', 'mismatch'],
            'wrong currency' => [['pricecurrency' => 'usd'], [], [], false, 'onhold', 'mismatch'],
            'wrong invoice' => [['invoiceid' => '1'], [], [], false, 'onhold', 'mismatch'],
            'no invoice' => [['invoiceid' => ''], ['invoiceid' => null], [], false, 'onhold', 'mismatch'],
            'wrong amount after the payment' => [['priceamount' => '1'], $paid, [], false, null, 'mismatch'],
        ];
    }

    /**
     * Checks one decision.
     *
     * @dataProvider decision_provider
     * @param array $payment
     * @param array $order
     * @param array $seen
     * @param bool $pay
     * @param string|null $status
     * @param string|null $note
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('decision_provider')]
    public function test_make(array $payment, array $order, array $seen, bool $pay, ?string $status, ?string $note): void {
        $update = payment::from_json('{"payment_id": 50, "payment_status": "finished", "invoice_id": 9, "price_amount": 12.50,
            "price_currency": "eur", "updated_at": "2027-01-01T00:00:00.000Z"}');
        foreach ($payment as $field => $value) {
            $update->$field = $value;
        }
        $order = (object) ($order + [
            'invoiceid' => '9', 'amount' => '12.5', 'currency' => 'EUR', 'status' => 'waiting', 'note' => null, 'paymentid' => null,
            'turmiteid' => null,
        ]);

        $decision = decision::make($update, $order, $seen);

        $this->assertSame([$pay, $status, $note], [$decision->pay, $decision->status, $decision->note]);
        $this->assertSame($note === 'mismatch', $decision->mismatch !== []);
    }
}
