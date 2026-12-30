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

namespace paygw_turmite\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

#[\PHPUnit\Framework\Attributes\CoversClass(\paygw_turmite\privacy\provider::class)]
/**
 * Tests of the privacy provider.
 *
 * @package    paygw_turmite
 * @copyright  2026 Turmite <contact@turmite.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_turmite\privacy\provider
 */
final class provider_test extends \core_privacy\tests\provider_testcase {
    /** @var \stdClass[] Two users with one order each. */
    private array $users;

    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('paygw_turmite');
        foreach ([7, 8] as $paymentid) {
            $user = $this->getDataGenerator()->create_user();
            $order = $generator->create_order(['userid' => $user->id, 'paymentid' => $paymentid, 'status' => 'paid']);
            $DB->insert_record('paygw_turmite_events', (object) [
                'orderid' => $order->id, 'turmiteid' => '500', 'status' => 'finished',
                'received' => '0.001', 'payamount' => '0.001', 'paycurrency' => 'btc', 'network' => 'btc', 'txhash' => 'abc',
                'updated' => '', 'timecreated' => time(),
            ]);
            $this->users[] = $user;
        }
    }

    /**
     * Number of orders and updates.
     *
     * @return int[]
     */
    private function count_rows(): array {
        global $DB;
        return [$DB->count_records('paygw_turmite_orders'), $DB->count_records('paygw_turmite_events')];
    }

    /**
     * The plugin names its tables and the server that gets data.
     */
    public function test_get_metadata(): void {
        $items = provider::get_metadata(new collection('paygw_turmite'))->get_collection();
        $names = array_map(static fn($item): string => $item->get_name(), $items);
        $this->assertSame(['paygw_turmite_orders', 'paygw_turmite_events', 'turmite'], $names);
    }

    /**
     * The orders are in the context of the user.
     */
    public function test_contexts_and_users(): void {
        $context = \context_user::instance($this->users[0]->id);
        $this->assertEquals([$context->id], provider::get_contexts_for_userid($this->users[0]->id)->get_contextids());
        $this->assertCount(0, provider::get_contexts_for_userid(get_admin()->id));

        $userlist = new userlist($context, 'paygw_turmite');
        provider::get_users_in_context($userlist);
        $this->assertEquals([$this->users[0]->id], $userlist->get_userids());
    }

    /**
     * The export has the order and its updates.
     */
    public function test_export(): void {
        $context = \context_user::instance($this->users[0]->id);
        $this->export_context_data_for_user($this->users[0]->id, $context, 'paygw_turmite');
        $order = $this->get_order_id($this->users[0]->id);
        $data = writer::with_context($context)->get_data([get_string('pluginname', 'paygw_turmite'), "order-$order"]);
        $this->assertSame(['12.5 EUR', 'Paid'], [$data->amount, $data->status]);
        $this->assertSame('0.001 btc', $data->updates[0]['received']);

        $system = \context_system::instance();
        provider::export_payment_data($system, ['x'], (object) ['id' => 7]);
        $data = writer::with_context($system)->get_data(['x', get_string('gatewayname', 'paygw_turmite')]);
        $this->assertSame('12.5 EUR', $data->amount);
    }

    /**
     * Each way to delete data removes only the orders of one user.
     */
    public function test_delete(): void {
        $first = \context_user::instance($this->users[0]->id);
        $second = \context_user::instance($this->users[1]->id);

        provider::delete_data_for_user(new approved_contextlist($this->users[1], 'paygw_turmite', [$first->id]));
        provider::delete_data_for_users(new approved_userlist($first, 'paygw_turmite', [$this->users[1]->id]));
        provider::delete_data_for_all_users_in_context(\context_system::instance());
        $this->assertSame([2, 2], $this->count_rows());

        provider::delete_data_for_user(new approved_contextlist($this->users[0], 'paygw_turmite', [$first->id]));
        $this->assertSame([1, 1], $this->count_rows());
        $this->assertNotEmpty($this->get_order_id($this->users[1]->id));

        provider::delete_data_for_all_users_in_context($second);
        $this->assertSame([0, 0], $this->count_rows());
    }

    /**
     * The payment subsystem deletes the orders of its payments.
     */
    public function test_delete_data_for_payment_sql(): void {
        provider::delete_data_for_payment_sql('SELECT id FROM {payments} WHERE id = :id', ['id' => 7]);
        $this->assertSame([2, 2], $this->count_rows());

        provider::delete_data_for_payment_sql('7', []);
        $this->assertSame([1, 1], $this->count_rows());

        provider::delete_data_for_users(new approved_userlist(
            \context_user::instance($this->users[1]->id),
            'paygw_turmite',
            [$this->users[1]->id]
        ));
        $this->assertSame([0, 0], $this->count_rows());
    }

    /**
     * ID of the order of a user.
     *
     * @param int|string $userid
     * @return int
     */
    private function get_order_id(int|string $userid): int {
        global $DB;
        return (int) $DB->get_field('paygw_turmite_orders', 'id', ['userid' => $userid], MUST_EXIST);
    }
}
