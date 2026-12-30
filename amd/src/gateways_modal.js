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
 * Sends the user from the gateway selector of Moodle to the payment page of the Turmite server.
 *
 * @module     paygw_turmite/gateways_modal
 * @copyright  2026 Turmite <contact@turmite.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Modal from 'core/modal';
import {getString} from 'core/str';

/**
 * Creates the invoice and opens its page.
 *
 * @param {string} component Component that sells the item
 * @param {string} paymentArea Payment area of the component
 * @param {number} itemId ID of the item in the payment area
 * @param {string} description Text that the user sees on the payment page
 * @returns {Promise<string>} Rejects with a text for the user. It never resolves, because the browser leaves the page.
 */
export const process = async(component, paymentArea, itemId, description) => {
    const modal = await Modal.create({
        body: getString('openingpaymentpage', 'paygw_turmite'),
        show: true,
        removeOnClose: true,
    });
    try {
        const {invoiceurl} = await Ajax.call([{
            methodname: 'paygw_turmite_create_invoice',
            args: {
                component,
                paymentarea: paymentArea,
                itemid: itemId,
                description,
                returnurl: window.location.href,
            },
        }])[0];
        window.location.assign(invoiceurl);
    } catch (error) {
        modal.hide();
        return Promise.reject(error.message);
    }
    return new Promise(() => {
        // Moodle would show "payment successful" for a result.
    });
};
