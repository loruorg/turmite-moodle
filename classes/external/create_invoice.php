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
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use paygw_turmite\api_exception;
use paygw_turmite\orders;

/**
 * Creates an invoice on the Turmite server for an item that the current user wants to pay for.
 *
 * @package    paygw_turmite
 * @copyright  2026 Turmite <contact@turmite.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class create_invoice extends external_api {
    /**
     * Describes the parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'component' => new external_value(PARAM_COMPONENT, 'Component that sells the item'),
            'paymentarea' => new external_value(PARAM_AREA, 'Payment area in the component'),
            'itemid' => new external_value(PARAM_INT, 'ID of the item in the payment area'),
            // A strict type would refuse a course name with a "<", so these two are cleaned in place of refused.
            'description' => new external_value(PARAM_RAW, 'Text that the user sees on the payment page'),
            'returnurl' => new external_value(PARAM_RAW, 'Page of this site where the user starts the payment'),
        ]);
    }

    /**
     * Creates the invoice. The price comes from the component, never from the request.
     *
     * @param string $component
     * @param string $paymentarea
     * @param int $itemid
     * @param string $description
     * @param string $returnurl
     * @return string[]
     */
    public static function execute(
        string $component,
        string $paymentarea,
        int $itemid,
        string $description,
        string $returnurl
    ): array {
        global $USER;

        $params = self::validate_parameters(self::execute_parameters(), [
            'component' => $component,
            'paymentarea' => $paymentarea,
            'itemid' => $itemid,
            'description' => $description,
            'returnurl' => $returnurl,
        ]);
        self::validate_context(\context_system::instance());
        if (!isloggedin() || isguestuser()) {
            throw new \moodle_exception('noguest');
        }

        $returnurl = clean_param($params['returnurl'], PARAM_LOCALURL);
        try {
            $url = orders::start_payment(
                $params['component'],
                $params['paymentarea'],
                $params['itemid'],
                (int) $USER->id,
                trim(clean_param($params['description'], PARAM_TEXT)),
                strlen($returnurl) > 1333 ? '' : $returnurl
            );
        } catch (api_exception $e) {
            // The reason is for the merchant. It is in the site logs.
            throw new \moodle_exception('invoicefailed', 'paygw_turmite');
        }
        return ['invoiceurl' => $url];
    }

    /**
     * Describes the result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'invoiceurl' => new external_value(PARAM_URL, 'Payment page on the Turmite server'),
        ]);
    }
}
