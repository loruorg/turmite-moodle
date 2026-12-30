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

namespace paygw_turmite\event;

use paygw_turmite\api_exception;

/**
 * The Turmite server made no invoice.
 *
 * @package    paygw_turmite
 * @copyright  2026 Turmite <contact@turmite.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class invoice_failed extends \core\event\base {
    /**
     * Makes the event from the error.
     *
     * @param \stdClass $order the order without an invoice
     * @param api_exception $e
     * @return self
     */
    public static function create_from_exception(\stdClass $order, api_exception $e): self {
        return self::create([
            'context' => \context_system::instance(),
            'userid' => $order->userid,
            'other' => [
                'accountid' => (int) $order->accountid,
                'component' => $order->component,
                'paymentarea' => $order->paymentarea,
                'itemid' => (int) $order->itemid,
                'httpstatus' => $e->status,
                'code' => \core_text::substr($e->errorcode, 0, 100),
                'message' => \core_text::substr($e->getMessage(), 0, 500),
            ],
        ]);
    }

    #[\Override]
    protected function init() {
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    #[\Override]
    public static function get_name() {
        return get_string('eventinvoicefailed', 'paygw_turmite');
    }

    #[\Override]
    public function get_description() {
        $code = $this->other['code'] === '' ? '' : ", code {$this->other['code']}";
        return "The user with id '$this->userid' could not start a payment for the item '{$this->other['itemid']}' of "
            . "'{$this->other['component']}'. Answer of the Turmite server: HTTP status {$this->other['httpstatus']}$code, "
            . s($this->other['message']);
    }

    #[\Override]
    public function get_url() {
        return new \moodle_url('/payment/manage_gateway.php', ['accountid' => $this->other['accountid'], 'gateway' => 'turmite']);
    }
}
