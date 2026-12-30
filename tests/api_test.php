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
 * Tests of the client for the merchant API.
 *
 * @package    paygw_turmite
 * @copyright  2026 Turmite <contact@turmite.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_turmite\api
 * @covers     \paygw_turmite\api_exception
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\paygw_turmite\api::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\paygw_turmite\api_exception::class)]
final class api_test extends \advanced_testcase {
    /** @var string[] Settings of the gateway. */
    private const CONFIG = ['url' => 'https://pay.example.com/crypto/', 'apikey' => 'tm_test'];

    /**
     * A client with a fixed answer of the server.
     *
     * @param int $status
     * @param string $body
     * @return api
     */
    private function get_api(int $status, string $body): api {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        $curl = $this->createMock(\curl::class);
        $curl->expects($this->once())->method('setHeader')->with($this->containsIdentical('x-api-key: tm_test'));
        $curl->expects($this->once())->method('post')
            ->with(
                'https://pay.example.com/crypto/v1/invoice',
                '{"price_amount":"12.5"}',
                $this->callback(static fn(array $options): bool => $options['CURLOPT_FOLLOWLOCATION'] === false
                    && $options['CURLOPT_TIMEOUT'] === 20)
            )
            ->willReturn($body);
        $curl->method('get_info')->willReturn($status ? ['http_code' => $status] : []);
        return new api(self::CONFIG, $curl);
    }

    /**
     * The answer gives the ID, the URL and the end of the invoice.
     */
    public function test_create_invoice(): void {
        $api = $this->get_api(201, '{"id": "4522625843", "invoice_url": "https://pay.example.com/crypto/i/abc",
            "expiration_estimate_date": "2027-01-02T00:00:00.000Z"}');

        $invoice = $api->create_invoice(['price_amount' => '12.5']);

        $this->assertSame('4522625843', $invoice->id);
        $this->assertSame('https://pay.example.com/crypto/i/abc', $invoice->url);
        $this->assertSame(gmmktime(0, 0, 0, 1, 2, 2027), $invoice->expires);
    }

    /**
     * Answers that are not an invoice.
     *
     * @return array[]
     */
    public static function error_provider(): array {
        return [
            'error of the API' => [401, '{"code": "INVALID_API_KEY", "message": "Wrong key"}', 'INVALID_API_KEY', 'Wrong key'],
            'error of a proxy' => [502, '<html>', '', 'The server answered with an error.'],
            'redirect' => [302, '', '', 'The server answered with an error.'],
            'no JSON' => [200, '<html>', '', 'The answer is not JSON.'],
            'no invoice' => [200, '{"id": "1"}', '', 'The answer has no invoice ID or invoice URL.'],
            'script URL' => [201, '{"id": 1, "invoice_url": "javascript:x"}', '', 'The answer has no invoice ID or invoice URL.'],
            'blocked URL' => [0, 'The URL is blocked.', '', 'The URL is blocked.'],
            'no answer' => [0, '', '', 'The server did not answer.'],
        ];
    }

    /**
     * Each other answer gives an error with the reason for the merchant.
     *
     * @dataProvider error_provider
     * @param int $status
     * @param string $body
     * @param string $code
     * @param string $message
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('error_provider')]
    public function test_create_invoice_error(int $status, string $body, string $code, string $message): void {
        try {
            $this->get_api($status, $body)->create_invoice(['price_amount' => '12.5']);
            $this->fail('No error.');
        } catch (api_exception $e) {
            $this->assertSame([$code, $message], [$e->errorcode, $e->getMessage()]);
        }
    }

    /**
     * Without settings there is no request.
     */
    public function test_create_invoice_without_settings(): void {
        $this->expectException(api_exception::class);
        (new api([]))->create_invoice([]);
    }
}
