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

/**
 * Installation of the Turmite payment gateway.
 *
 * @package    paygw_turmite
 * @copyright  2026 Turmite <contact@turmite.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Turns the gateway on for the site. It still needs settings in a payment account before anybody can pay with it.
 */
function xmldb_paygw_turmite_install(): void {
    // The method paygw::enable_plugin() ignores a plugin whose installation has not ended.
    $enabled = array_filter(explode(',', (string) get_config('core', 'paygw_plugins_sortorder')));
    set_config('paygw_plugins_sortorder', implode(',', array_unique([...$enabled, 'turmite'])));
}
