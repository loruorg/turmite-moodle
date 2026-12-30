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

namespace paygw_turmite\external;

use core_external\external_api;

/**
 * Tests of the function that the browser calls.
 *
 * @package    paygw_turmite
 * @copyright  2026 Turmite <contact@turmite.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_turmite\external\create_invoice
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\paygw_turmite\external\create_invoice::class)]
final class create_invoice_test extends \advanced_testcase {
    /** @var \stdClass Course with a price. */
    private \stdClass $paid;

    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->libdir . '/filelib.php');
        $this->resetAfterTest();
        $this->paid = $this->getDataGenerator()->get_plugin_generator('paygw_turmite')->create_paid_course();
    }

    /**
     * Calls the function.
     *
     * @param string $returnurl
     * @return array
     */
    private function call(string $returnurl): array {
        $result = create_invoice::execute('enrol_fee', 'fee', $this->paid->itemid, 'Sums <3 & "more"', $returnurl);
        return external_api::clean_returnvalue(create_invoice::execute_returns(), $result);
    }

    /**
     * A user gets the URL of the invoice. A return URL of another site is not used.
     */
    public function test_execute(): void {
        global $DB;

        foreach (['/course/view.php?id=1#top' => true, 'https://evil.example.com/' => false] as $url => $islocal) {
            $url = $islocal ? (new \moodle_url($url))->out(false) : $url;
            $this->setUser($this->getDataGenerator()->create_user());
            \curl::mock_response('{"id": "1", "invoice_url": "https://pay.example.com/i/abc"}');
            $this->assertSame(['invoiceurl' => 'https://pay.example.com/i/abc'], $this->call($url));
            $order = $DB->get_records('paygw_turmite_orders', [], 'id DESC', '*', 0, 1);
            $this->assertSame($islocal ? $url : null, reset($order)->returnurl);
        }
    }

    /**
     * The user sees no reason of a server error.
     */
    public function test_execute_error(): void {
        $this->setUser($this->getDataGenerator()->create_user());
        \curl::mock_response('{"message": "secret detail"}');
        try {
            $this->call('');
            $this->fail('No error.');
        } catch (\moodle_exception $e) {
            $this->assertSame('invoicefailed', $e->errorcode);
            $this->assertStringNotContainsString('secret detail', $e->getMessage());
        }
    }

    /**
     * A guest has no account that could get the item.
     */
    public function test_execute_guest(): void {
        $this->setGuestUser();
        $this->expectException(\moodle_exception::class);
        $this->call('');
    }
}
