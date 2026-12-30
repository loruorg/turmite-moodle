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
 * The Turmite gateway of the payment subsystem.
 *
 * @package    paygw_turmite
 * @copyright  2026 Turmite <contact@turmite.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class gateway extends \core_payment\gateway {
    /**
     * Currencies that have a Bitcoin price at the rate sources of the Turmite server.
     *
     * @return string[]
     */
    public static function get_supported_currencies(): array {
        return [
            'AED', 'AFN', 'ALL', 'AMD', 'ANG', 'AOA', 'ARS', 'AUD', 'AWG', 'AZN', 'BAM', 'BBD', 'BDT', 'BGN', 'BHD',
            'BIF', 'BMD', 'BND', 'BOB', 'BRL', 'BSD', 'BTN', 'BWP', 'BZD', 'CAD', 'CDF', 'CHF', 'CLP', 'CNY', 'COP',
            'CRC', 'CUP', 'CVE', 'CZK', 'DJF', 'DKK', 'DOP', 'DZD', 'EGP', 'ERN', 'ETB', 'EUR', 'FJD', 'FKP', 'GBP',
            'GEL', 'GHS', 'GIP', 'GMD', 'GNF', 'GTQ', 'GYD', 'HKD', 'HNL', 'HRK', 'HTG', 'HUF', 'IDR', 'ILS', 'INR',
            'IQD', 'IRR', 'ISK', 'JMD', 'JOD', 'JPY', 'KES', 'KGS', 'KHR', 'KMF', 'KRW', 'KWD', 'KYD', 'KZT', 'LAK',
            'LBP', 'LKR', 'LRD', 'LSL', 'LYD', 'MAD', 'MDL', 'MGA', 'MKD', 'MMK', 'MNT', 'MOP', 'MUR', 'MVR', 'MWK',
            'MXN', 'MYR', 'MZN', 'NAD', 'NGN', 'NIO', 'NOK', 'NPR', 'NZD', 'OMR', 'PAB', 'PEN', 'PGK', 'PHP', 'PKR',
            'PLN', 'PYG', 'QAR', 'RON', 'RSD', 'RUB', 'RWF', 'SAR', 'SBD', 'SCR', 'SDG', 'SEK', 'SGD', 'SHP', 'SOS',
            'SRD', 'SSP', 'SVC', 'SYP', 'SZL', 'THB', 'TJS', 'TMT', 'TND', 'TOP', 'TRY', 'TTD', 'TWD', 'TZS', 'UAH',
            'UGX', 'USD', 'UYU', 'UZS', 'VND', 'VUV', 'WST', 'XAF', 'XCD', 'XOF', 'XPF', 'YER', 'ZAR', 'ZMW',
        ];
    }

    /**
     * Adds the settings of the gateway to the form of a payment account.
     *
     * @param \core_payment\form\account_gateway $form
     */
    public static function add_configuration_to_gateway_form(\core_payment\form\account_gateway $form): void {
        $mform = $form->get_mform();

        $mform->addElement('text', 'url', get_string('url', 'paygw_turmite'), ['size' => 50]);
        $mform->setType('url', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('url', 'url', 'paygw_turmite');

        $mform->addElement('passwordunmask', 'apikey', get_string('apikey', 'paygw_turmite'), ['size' => 50]);
        $mform->setType('apikey', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('apikey', 'apikey', 'paygw_turmite');

        $mform->addElement('passwordunmask', 'ipnsecret', get_string('ipnsecret', 'paygw_turmite'), ['size' => 50]);
        $mform->setType('ipnsecret', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('ipnsecret', 'ipnsecret', 'paygw_turmite');

        $ipnurl = orders::get_ipn_url($form->get_gateway_persistent()->get('accountid'))->out();
        $mform->addElement('static', 'ipnurl', get_string('ipnurl', 'paygw_turmite'), \html_writer::tag('code', $ipnurl));
        $mform->addHelpButton('ipnurl', 'ipnurl', 'paygw_turmite');
    }

    /**
     * Checks the settings. The gateway cannot be enabled without the URL, the key and the secret.
     *
     * @param \core_payment\form\account_gateway $form
     * @param \stdClass $data
     * @param array $files
     * @param array $errors form errors (passed by reference)
     */
    public static function validate_gateway_form(
        \core_payment\form\account_gateway $form,
        \stdClass $data,
        array $files,
        array &$errors
    ): void {
        $url = $data->url ?? '';
        $parts = parse_url($url) ?: [];
        if (
            $url !== '' && (
                !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || empty($parts['host'])
                || isset($parts['user']) || isset($parts['query']) || isset($parts['fragment'])
            )
        ) {
            $errors['url'] = get_string('urlinvalid', 'paygw_turmite');
        }
        if ($data->enabled) {
            foreach (['url', 'apikey', 'ipnsecret'] as $name) {
                if (($data->$name ?? '') === '') {
                    $errors[$name] = get_string('required');
                }
            }
        }
    }
}
