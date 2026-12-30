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
 * Tests of the signature check. The signatures in the fixture come from the signing code of the Turmite server.
 *
 * @package    paygw_turmite
 * @copyright  2026 Turmite <contact@turmite.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_turmite\signature
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\paygw_turmite\signature::class)]
final class signature_test extends \basic_testcase {
    /**
     * Signatures of the server.
     *
     * @return array[]
     */
    public static function signature_provider(): array {
        $cases = json_decode(file_get_contents(__DIR__ . '/fixtures/signatures.json'), true, 512, JSON_THROW_ON_ERROR);
        return array_map(static fn(array $case): array => [$case], array_column($cases, null, 'name'));
    }

    /**
     * Checks a signature of the server with correct and with wrong input.
     *
     * @dataProvider signature_provider
     * @param array $case
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('signature_provider')]
    public function test_verify(array $case): void {
        ['body' => $body, 'secret' => $secret, 'signature_v1' => $signature, 'timestamp' => $time] = $case;
        $zero = 'v1=' . str_repeat('0', 64);

        $this->assertTrue(signature::verify($body, (string) $time, $signature, $secret, $time));
        $this->assertTrue(signature::verify($body, (string) $time, $signature, $secret, $time + 300));
        $this->assertTrue(signature::verify($body, (string) $time, "$zero, $signature", $secret, $time));

        $this->assertFalse(signature::verify($body, (string) $time, $signature, $secret, $time + 301));
        $this->assertFalse(signature::verify($body, (string) $time, $signature, $secret, $time - 301));
        $this->assertFalse(signature::verify($body, (string) $time, $zero, $secret, $time));
        $this->assertFalse(signature::verify($body, (string) $time, '', $secret, $time));
        $this->assertFalse(signature::verify("$body ", (string) $time, $signature, $secret, $time));
        $this->assertFalse(signature::verify($body, (string) ($time + 1), $signature, $secret, $time));
        $this->assertFalse(signature::verify($body, $time . "\n", $signature, $secret, $time));
        $this->assertFalse(signature::verify($body, '', $signature, $secret, $time));
        $this->assertFalse(signature::verify($body, (string) $time, $signature, 'wrong', $time));
        $this->assertFalse(signature::verify($body, (string) $time, $signature, '', $time));
    }
}
