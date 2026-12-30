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

/**
 * An order is paid, but its component could not deliver the item.
 *
 * @package    paygw_turmite
 * @copyright  2026 Turmite <contact@turmite.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class delivery_failed extends \core\event\base {
    /**
     * Makes the event from the error.
     *
     * @param \stdClass $order row of paygw_turmite_orders
     * @param \Throwable $e
     * @return self
     */
    public static function create_from_exception(\stdClass $order, \Throwable $e): self {
        return self::create([
            'context' => \context_system::instance(),
            'objectid' => $order->id,
            'relateduserid' => $order->userid,
            'other' => [
                'component' => $order->component,
                'paymentarea' => $order->paymentarea,
                'itemid' => (int) $order->itemid,
                'message' => \core_text::substr($e->getMessage(), 0, 500),
            ],
        ]);
    }

    #[\Override]
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = 'paygw_turmite_orders';
    }

    #[\Override]
    public static function get_name() {
        return get_string('eventdeliveryfailed', 'paygw_turmite');
    }

    #[\Override]
    public function get_description() {
        return "The user with id '$this->relateduserid' paid the Turmite order with id '$this->objectid', but "
            . "'{$this->other['component']}' could not deliver the item '{$this->other['itemid']}': " . s($this->other['message']);
    }

    #[\Override]
    public function get_url() {
        return new \moodle_url('/payment/gateway/turmite/report.php', ['order' => $this->objectid]);
    }

    /**
     * Orders are not in course backups.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'paygw_turmite_orders', 'restore' => self::NOT_MAPPED];
    }
}
