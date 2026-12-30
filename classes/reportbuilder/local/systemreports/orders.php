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

namespace paygw_turmite\reportbuilder\local\systemreports;

use core_reportbuilder\local\entities\user;
use core_reportbuilder\local\report\action;
use core_reportbuilder\system_report;
use lang_string;
use moodle_url;
use paygw_turmite\reportbuilder\local\entities\order;
use pix_icon;

/**
 * List of the orders for the merchant.
 *
 * @package    paygw_turmite
 * @copyright  2026 Turmite <contact@turmite.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class orders extends system_report {
    #[\Override]
    protected function initialise(): void {
        $order = new order();
        $orderalias = $order->get_table_alias('paygw_turmite_orders');
        $this->set_main_table('paygw_turmite_orders', $orderalias);
        $this->add_entity($order);

        $user = new user();
        $useralias = $user->get_table_alias('user');
        $this->add_entity($user->add_join("LEFT JOIN {user} $useralias ON $useralias.id = $orderalias.userid"));

        $this->add_base_fields("$orderalias.id");
        $this->add_columns_from_entities([
            'order:id',
            'order:timecreated',
            'user:fullnamewithlink',
            'order:item',
            'order:amount',
            'order:status',
            'order:note',
            'order:turmiteid',
        ]);
        $this->add_filters_from_entities([
            'user:fullname',
            'order:status',
            'order:timecreated',
            'order:invoiceid',
            'order:turmiteid',
        ]);
        $this->set_initial_sort_column('order:id', SORT_DESC);
        $this->add_action(new action(
            new moodle_url('/payment/gateway/turmite/report.php', ['order' => ':id']),
            new pix_icon('i/preview', ''),
            [],
            false,
            new lang_string('paymentupdates', 'paygw_turmite')
        ));
        $this->set_downloadable(true, get_string('report', 'paygw_turmite'));
    }

    #[\Override]
    protected function can_view(): bool {
        return has_capability('moodle/payment:viewpayments', \context_system::instance());
    }
}
