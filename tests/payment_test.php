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
 * Tests of the parser for payment updates.
 *
 * @package    paygw_turmite
 * @copyright  2026 Turmite <contact@turmite.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_turmite\payment
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\paygw_turmite\payment::class)]
final class payment_test extends \basic_testcase {
    /**
     * An ID that is larger than an integer and small amounts keep each digit.
     */
    public function test_from_json(): void {
        $payment = payment::from_json('{"payment_id": 18446744073709551615, "payment_status": "finished", "order_id": "12",
            "invoice_id": 4522625843, "price_amount": 100.0, "price_currency": "USD", "pay_amount": 1.5e-7, "actually_paid": 0,
            "pay_currency": "btc", "network": "btc", "payin_hash": null, "updated_at": "2027-01-01T00:00:00.000Z",
            "order_description": "Course \"1.50\" 2.0"}');

        $this->assertSame('18446744073709551615', $payment->id);
        $this->assertSame('finished', $payment->status);
        $this->assertSame('12', $payment->orderid);
        $this->assertSame('4522625843', $payment->invoiceid);
        $this->assertSame('100', $payment->priceamount);
        $this->assertSame('usd', $payment->pricecurrency);
        $this->assertSame('0.00000015', $payment->payamount);
        $this->assertSame('0', $payment->received);
        $this->assertSame('', $payment->txhash);
    }

    /**
     * A body without a payment gives null.
     */
    public function test_from_json_without_payment(): void {
        $this->assertNull(payment::from_json('{"event": "test", "data": {"message": "Test event from Turmite."}}'));
        $this->assertNull(payment::from_json('{"payment_id": "12x", "payment_status": "finished"}'));
        $this->assertNull(payment::from_json('{"payment_id": 12}'));
        $this->assertNull(payment::from_json('[]'));
        $this->assertNull(payment::from_json('nope'));
    }

    /**
     * Numbers and their text.
     *
     * @return array[]
     */
    public static function decimal_provider(): array {
        return [
            ['100.0', '100'], ['25.50', '25.5'], ['0.00001', '0.00001'], ['1e-7', '0.0000001'], ['1.234e-6', '0.000001234'],
            ['1e+21', '1000000000000000000000'], ['1.5E2', '150'], ['007', '7'],
            ['0', '0'], ['0.0', '0'], ['-1', ''], ['', ''], ['x', ''],
        ];
    }

    /**
     * An amount has one text only.
     *
     * @dataProvider decimal_provider
     * @param string $value
     * @param string $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('decimal_provider')]
    public function test_decimal(string $value, string $expected): void {
        $this->assertSame($expected, payment::decimal($value));
    }
}
