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
 * The Turmite server refused a request, or did not answer it.
 *
 * @package    paygw_turmite
 * @copyright  2026 Turmite <contact@turmite.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class api_exception extends \Exception {
    /**
     * Constructor.
     *
     * @param string $message reason, for the merchant
     * @param int $status HTTP status, 0 without an answer
     * @param string $errorcode the "code" field of the answer
     */
    public function __construct(
        string $message,
        /** @var int HTTP status. */
        public readonly int $status = 0,
        /** @var string The "code" field of the answer. */
        public readonly string $errorcode = '',
    ) {
        parent::__construct($message);
    }
}
