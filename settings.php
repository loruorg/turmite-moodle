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
 * Site settings of the Turmite payment gateway.
 *
 * @package    paygw_turmite
 * @copyright  2026 Turmite <contact@turmite.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$ADMIN->add('reports', new admin_externalpage(
    'paygw_turmite_payments',
    new lang_string('report', 'paygw_turmite'),
    new moodle_url('/payment/gateway/turmite/report.php'),
    'moodle/payment:viewpayments'
));

if ($ADMIN->fulltree) {
    $settings->add(new admin_setting_heading(
        'paygw_turmite_settings',
        '',
        new lang_string('pluginname_desc', 'paygw_turmite', (new moodle_url('/payment/accounts.php'))->out())
    ));

    \core_payment\helper::add_common_gateway_settings($settings, 'paygw_turmite');
}
