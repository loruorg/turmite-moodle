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

namespace paygw_turmite\reportbuilder\local\entities;

use core_reportbuilder\local\entities\base;
use core_reportbuilder\local\filters\date;
use core_reportbuilder\local\filters\select;
use core_reportbuilder\local\filters\text;
use core_reportbuilder\local\helpers\format;
use core_reportbuilder\local\report\column;
use core_reportbuilder\local\report\filter;
use lang_string;
use paygw_turmite\decision;

/**
 * Columns and filters of the orders.
 *
 * @package    paygw_turmite
 * @copyright  2026 Turmite <contact@turmite.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class order extends base {
    #[\Override]
    protected function get_default_tables(): array {
        return ['paygw_turmite_orders'];
    }

    #[\Override]
    protected function get_default_entity_title(): lang_string {
        return new lang_string('order', 'paygw_turmite');
    }

    #[\Override]
    public function initialise(): base {
        foreach ($this->order_columns() as $column) {
            $this->add_column($column->add_joins($this->get_joins()));
        }
        foreach ($this->order_filters() as $filter) {
            $this->add_filter($filter->add_joins($this->get_joins()));
        }
        return $this;
    }

    /**
     * Columns of the report.
     *
     * @return column[]
     */
    private function order_columns(): array {
        $alias = $this->get_table_alias('paygw_turmite_orders');
        $name = $this->get_entity_name();

        return [
            (new column('id', new lang_string('order', 'paygw_turmite'), $name))
                ->set_type(column::TYPE_INTEGER)
                ->add_field("$alias.id")
                ->set_is_sortable(true),
            (new column('timecreated', new lang_string('timecreated'), $name))
                ->set_type(column::TYPE_TIMESTAMP)
                ->add_field("$alias.timecreated")
                ->set_is_sortable(true)
                ->add_callback([format::class, 'userdate']),
            (new column('item', new lang_string('item', 'paygw_turmite'), $name))
                ->set_type(column::TYPE_TEXT)
                ->add_fields("$alias.component, $alias.itemid")
                ->set_is_sortable(true)
                ->add_callback(static fn(?string $component, \stdClass $row): string => self::item_name($component, $row->itemid)),
            (new column('amount', new lang_string('amount', 'paygw_turmite'), $name))
                ->set_type(column::TYPE_TEXT)
                ->add_fields("$alias.amount, $alias.currency")
                ->add_callback(static fn(?string $amount, \stdClass $row): string => $amount === null
                    ? ''
                    : \core_payment\helper::get_cost_as_string((float) $amount, $row->currency)),
            (new column('status', new lang_string('status'), $name))
                ->set_type(column::TYPE_TEXT)
                ->add_field("$alias.status")
                ->set_is_sortable(true)
                ->add_callback(static fn(?string $status): string => $status === null
                    ? ''
                    : get_string('status_' . $status, 'paygw_turmite')),
            (new column('note', new lang_string('note', 'paygw_turmite'), $name))
                ->set_type(column::TYPE_TEXT)
                ->add_field("$alias.note")
                ->add_callback(static fn(?string $note): string => (string) $note === ''
                    ? ''
                    : get_string('note_' . $note, 'paygw_turmite')),
            (new column('invoiceid', new lang_string('invoiceid', 'paygw_turmite'), $name))
                ->set_type(column::TYPE_TEXT)
                ->add_field("$alias.invoiceid"),
            (new column('turmiteid', new lang_string('turmiteid', 'paygw_turmite'), $name))
                ->set_type(column::TYPE_TEXT)
                ->add_field("$alias.turmiteid"),
        ];
    }

    /**
     * Filters of the report.
     *
     * @return filter[]
     */
    private function order_filters(): array {
        $alias = $this->get_table_alias('paygw_turmite_orders');
        $name = $this->get_entity_name();

        $statuses = [];
        foreach (
            [
                decision::WAITING, decision::ONHOLD, decision::UNDELIVERED, decision::PAID, decision::EXPIRED, decision::FAILED,
                decision::REFUNDED,
            ] as $status
        ) {
            $statuses[$status] = new lang_string('status_' . $status, 'paygw_turmite');
        }
        return [
            (new filter(select::class, 'status', new lang_string('status'), $name, "$alias.status"))->set_options($statuses),
            new filter(date::class, 'timecreated', new lang_string('timecreated'), $name, "$alias.timecreated"),
            new filter(text::class, 'invoiceid', new lang_string('invoiceid', 'paygw_turmite'), $name, "$alias.invoiceid"),
            new filter(text::class, 'turmiteid', new lang_string('turmiteid', 'paygw_turmite'), $name, "$alias.turmiteid"),
        ];
    }

    /**
     * Name of the plugin that sells the item, and the ID of the item.
     *
     * @param string|null $component
     * @param int|string|null $itemid
     * @return string
     */
    public static function item_name(?string $component, int|string|null $itemid): string {
        if ($component === null) {
            return '';
        }
        $name = get_string_manager()->string_exists('pluginname', $component) ? get_string('pluginname', $component) : $component;
        return "$name, $itemid";
    }
}
