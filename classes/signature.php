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
 * Checks the signature of a payment update (IPN).
 *
 * @package    paygw_turmite
 * @copyright  2026 Turmite <contact@turmite.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class signature {
    /** @var int Largest difference between the clocks of the two servers, in seconds. */
    private const TOLERANCE = 300;

    /**
     * Whether one value of the signature header is correct for the body.
     *
     * The header holds "v1=" and the hex HMAC-SHA256 of "<timestamp>.<raw body>". It can hold more than one value, separated by
     * commas. One match is sufficient.
     *
     * @param string $body raw bytes of the request body
     * @param string $timestamp header x-turmite-timestamp
     * @param string $header header x-turmite-signature
     * @param string $secret IPN secret
     * @param int|null $now Unix time, for tests
     * @return bool
     */
    public static function verify(string $body, string $timestamp, string $header, string $secret, ?int $now = null): bool {
        if ($secret === '' || preg_match('/^\d{1,12}$/D', $timestamp) !== 1) {
            return false;
        }
        if (abs(($now ?? time()) - (int) $timestamp) > self::TOLERANCE) {
            return false;
        }
        $expected = 'v1=' . hash_hmac('sha256', $timestamp . '.' . $body, $secret);
        $match = false;
        foreach (explode(',', $header) as $value) {
            $match = hash_equals($expected, trim($value)) || $match;
        }
        return $match;
    }
}
