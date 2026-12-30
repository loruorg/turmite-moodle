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
 * Tests of the orders, from the invoice to the delivery.
 *
 * @package    paygw_turmite
 * @copyright  2026 Turmite <contact@turmite.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_turmite\orders
 * @covers     \paygw_turmite\event\invoice_failed
 * @covers     \paygw_turmite\event\delivery_failed
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\paygw_turmite\orders::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\paygw_turmite\event\invoice_failed::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\paygw_turmite\event\delivery_failed::class)]
final class orders_test extends \advanced_testcase {
    /** @var \stdClass Course with a price. */
    private \stdClass $paid;

    /** @var \stdClass User who pays. */
    private \stdClass $user;

    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->libdir . '/filelib.php');
        $this->resetAfterTest();
        $this->paid = $this->get_generator()->create_paid_course();
        $this->user = $this->getDataGenerator()->create_user();
    }

    /**
     * Generator of this plugin.
     *
     * @return \paygw_turmite_generator
     */
    private function get_generator(): \paygw_turmite_generator {
        return $this->getDataGenerator()->get_plugin_generator('paygw_turmite');
    }

    /**
     * Starts a payment for the course. The server answers with a new invoice each time.
     *
     * @param string|null $answer other answer of the server
     * @return string
     */
    private function start(?string $answer = null): string {
        static $invoice = 1000;
        $invoice++;
        \curl::mock_response($answer ?? json_encode([
            'id' => (string) $invoice,
            'invoice_url' => "https://pay.example.com/i/$invoice",
            'expiration_estimate_date' => gmdate('Y-m-d\TH:i:s.000\Z', time() + DAYSECS),
        ]));
        $returnurl = 'https://www.example.com/x';
        return orders::start_payment('enrol_fee', 'fee', $this->paid->itemid, $this->user->id, 'Course 1', $returnurl);
    }

    /**
     * Creates an order for the course.
     *
     * @param array $data
     * @return \stdClass
     */
    private function create_order(array $data = []): \stdClass {
        return $this->get_generator()->create_order($data + [
            'accountid' => $this->paid->accountid, 'itemid' => $this->paid->itemid, 'userid' => $this->user->id,
        ]);
    }

    /**
     * Sends a payment update for an order.
     *
     * @param \stdClass $order
     * @param string $status
     * @param array $change
     * @return \stdClass the order after the update
     */
    private function update(\stdClass $order, string $status, array $change = []): \stdClass {
        global $DB;
        static $second = 0;
        $second++;
        $found = orders::apply((int) $order->accountid, payment::from_json(json_encode($change + [
            'payment_id' => 500, 'payment_status' => $status, 'order_id' => (string) $order->id,
            'invoice_id' => (int) $order->invoiceid, 'price_amount' => (float) $order->amount,
            'price_currency' => strtolower($order->currency), 'pay_amount' => 0.001, 'actually_paid' => 0.001,
            'pay_currency' => 'btc', 'network' => 'btc', 'payin_hash' => 'abc',
            'updated_at' => gmdate('Y-m-d\TH:i:s.000\Z', 1800000000 + $second),
        ])));
        $this->assertTrue($found);
        return $DB->get_record('paygw_turmite_orders', ['id' => $order->id], '*', MUST_EXIST);
    }

    /**
     * Whether the user is in the course.
     *
     * @return bool
     */
    private function is_enrolled(): bool {
        return is_enrolled(\context_course::instance($this->paid->course->id), $this->user);
    }

    /**
     * A second click gives the same invoice. A new price, a paid order and an old invoice give a new one.
     */
    public function test_start_payment(): void {
        global $DB;

        $url = $this->start();
        $order = $DB->get_record('paygw_turmite_orders', ['userid' => $this->user->id], '*', MUST_EXIST);
        $this->assertSame($url, $order->invoiceurl);
        $this->assertSame(['12.5', 'EUR', 'waiting'], [$order->amount, $order->currency, $order->status]);
        $this->assertSame('https://www.example.com/x', $order->returnurl);
        $this->assertSame($url, $this->start());

        $this->update($order, 'partially_paid', ['actually_paid' => 0.0004]);
        $DB->set_field('paygw_turmite_orders', 'timeexpires', time() - 1, ['id' => $order->id]);
        $this->assertSame($url, $this->start(), 'The user can still send the rest.');

        $DB->set_field('paygw_turmite_orders', 'status', 'waiting', ['id' => $order->id]);
        $second = $this->start();
        $this->assertNotSame($url, $second, 'The first invoice is over.');

        $DB->set_field('enrol', 'cost', '20', ['id' => $this->paid->itemid]);
        $this->assertNotSame($second, $this->start());
        $this->assertSame(3, $DB->count_records('paygw_turmite_orders'));
    }

    /**
     * The price has the surcharge and the decimals of the currency.
     */
    public function test_start_payment_with_surcharge(): void {
        global $DB;

        set_config('surcharge', 3, 'paygw_turmite');
        $this->start();
        $this->assertSame('12.88', $DB->get_field('paygw_turmite_orders', 'amount', []));

        $DB->set_field('enrol', 'currency', 'JPY', ['id' => $this->paid->itemid]);
        $DB->set_field('enrol', 'cost', '1000', ['id' => $this->paid->itemid]);
        $this->start();
        $this->assertTrue($DB->record_exists('paygw_turmite_orders', ['amount' => '1030', 'currency' => 'JPY']));
    }

    /**
     * An error of the server leaves no order. The reason goes to the logs.
     */
    public function test_start_payment_error(): void {
        global $DB;

        $sink = $this->redirectEvents();
        try {
            $this->start('{"message": "no"}');
            $this->fail('No error.');
        } catch (api_exception $e) {
            $this->assertSame(0, $DB->count_records('paygw_turmite_orders'));
        }
        $events = array_filter($sink->get_events(), static fn($event): bool => $event instanceof event\invoice_failed);
        $this->assertCount(1, $events);
        $event = reset($events);
        $this->assertStringContainsString('The answer has no invoice ID or invoice URL.', $event->get_description());
        $this->assertStringNotContainsString('tm_test', $event->get_description());
        $this->assertStringContainsString('manage_gateway.php', $event->get_url()->out());
        $this->assertEventContextNotUsed($event);
    }

    /**
     * A disabled gateway makes no invoice.
     */
    public function test_start_payment_disabled(): void {
        global $DB;

        $DB->set_field('payment_gateways', 'enabled', 0, ['accountid' => $this->paid->accountid]);
        $this->expectException(\moodle_exception::class);
        $this->start();
    }

    /**
     * A finished payment gives access one time only.
     */
    public function test_paid(): void {
        global $DB;

        $order = $this->create_order();
        $this->update($order, 'waiting', ['actually_paid' => 0]);
        $this->assertFalse($this->is_enrolled());

        $order = $this->update($order, 'finished');
        $this->assertSame(['paid', '500', null], [$order->status, $order->turmiteid, $order->note]);
        $this->assertTrue($this->is_enrolled());
        $payment = $DB->get_record('payments', [], '*', MUST_EXIST);
        $this->assertSame($payment->id, $order->paymentid);
        $this->assertSame(['enrol_fee', 'fee', 'turmite', 'EUR'], [
            $payment->component, $payment->paymentarea, $payment->gateway, $payment->currency,
        ]);
        $this->assertEquals([12.5, $this->user->id, $this->paid->itemid], [$payment->amount, $payment->userid, $payment->itemid]);

        // The user leaves the course. The same update, more money and a second payment do not bring the user back.
        $instance = $DB->get_record('enrol', ['id' => $this->paid->itemid]);
        enrol_get_plugin('fee')->unenrol_user($instance, $this->user->id);
        $this->assertSame('paid', $this->update($order, 'finished')->status);
        $this->assertSame('more', $this->update($order, 'finished', ['actually_paid' => 0.002])->note);
        $this->assertSame('double', $this->update($order, 'finished', ['payment_id' => 501])->note);
        $this->assertSame('double', $this->update($order, 'expired', ['payment_id' => 501])->note);
        $this->assertFalse($this->is_enrolled());
        $this->assertSame(1, $DB->count_records('payments'));

        $this->assertSame('refunded', $this->update($order, 'refunded')->status);
    }

    /**
     * A part of the amount gives no access. The rest does.
     */
    public function test_partially_paid(): void {
        $order = $this->update($this->create_order(), 'partially_paid', ['actually_paid' => 0.0005]);
        $this->assertSame(['onhold', 'partial'], [$order->status, $order->note]);
        $this->assertFalse($this->is_enrolled());

        $order = $this->update($order, 'finished');
        $this->assertSame(['paid', null], [$order->status, $order->note]);
        $this->assertTrue($this->is_enrolled());
    }

    /**
     * A payment can arrive after the end of its window.
     */
    public function test_expired_then_paid(): void {
        $order = $this->update($this->create_order(), 'expired');
        $this->assertSame('expired', $order->status);
        $this->assertSame('paid', $this->update($order, 'finished')->status);
        $this->assertTrue($this->is_enrolled());
    }

    /**
     * A payment that does not agree with the order gives no access.
     */
    public function test_mismatch(): void {
        global $DB;

        $order = $this->update($this->create_order(), 'finished', ['price_amount' => 0.01]);
        $this->assertSame(['onhold', 'mismatch'], [$order->status, $order->note]);
        $this->assertFalse($this->is_enrolled());
        $this->assertSame('price_amount', $DB->get_field('paygw_turmite_events', 'mismatch', ['orderid' => $order->id]));
    }

    /**
     * An order is only visible to the payment account that it belongs to.
     */
    public function test_unknown_order(): void {
        $order = $this->create_order();
        foreach (['999999', '', 'abc', '99999999999999999999'] as $id) {
            $payment = payment::from_json(json_encode(['payment_id' => 1, 'payment_status' => 'finished', 'order_id' => $id]));
            $this->assertFalse(orders::apply($this->paid->accountid, $payment));
        }
        $payment = payment::from_json(json_encode(['payment_id' => 1, 'payment_status' => 'finished', 'order_id' => $order->id]));
        $this->assertFalse(orders::apply($this->paid->accountid + 1, $payment));
    }

    /**
     * When the component cannot deliver, the payment stays in Moodle and the next update tries the delivery again.
     */
    public function test_delivery_fails(): void {
        global $DB;
        $this->preventResetByRollback();

        $order = $this->create_order();
        $instance = $DB->get_record('enrol', ['id' => $this->paid->itemid], '*', MUST_EXIST);
        $DB->delete_records('enrol', ['id' => $instance->id]);
        $sink = $this->redirectEvents();
        try {
            $this->update($order, 'finished');
            $this->fail('No error.');
        } catch (\dml_missing_record_exception $e) {
            $order = $DB->get_record('paygw_turmite_orders', ['id' => $order->id]);
        }
        $this->assertSame('undelivered', $order->status);
        $this->assertSame(1, $DB->count_records('payments'));
        $events = array_filter($sink->get_events(), static fn($event): bool => $event instanceof event\delivery_failed);
        $this->assertCount(1, $events);
        $event = reset($events);
        $this->assertStringContainsString("order with id '$order->id'", $event->get_description());
        $this->assertStringContainsString('report.php?order=' . $order->id, $event->get_url()->out(false));
        $sink->close();

        $DB->insert_record_raw('enrol', $instance, true, false, true);
        $this->assertSame('paid', $this->update($order, 'finished')->status);
        $this->assertTrue($this->is_enrolled());
        $this->assertSame(1, $DB->count_records('payments'));
    }
}
