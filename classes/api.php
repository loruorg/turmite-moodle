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
 * Client for the merchant API of a Turmite server.
 *
 * @package    paygw_turmite
 * @copyright  2026 Turmite <contact@turmite.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class api {
    /** @var int Seconds to wait for an answer. */
    private const TIMEOUT = 20;

    /** @var string Site URL of the server. */
    private string $url;

    /** @var string Key of the Turmite project. */
    private string $apikey;

    /** @var \curl HTTP client of Moodle. It obeys the proxy and the HTTP security settings of the site. */
    private \curl $curl;

    /**
     * Constructor.
     *
     * @param array $config settings of the gateway in a payment account
     * @param \curl|null $curl HTTP client, for tests
     */
    public function __construct(array $config, ?\curl $curl = null) {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        $this->url = rtrim($config['url'] ?? '', '/');
        $this->apikey = $config['apikey'] ?? '';
        $this->curl = $curl ?? new \curl();
    }

    /**
     * POST /v1/invoice.
     *
     * @param string[] $fields
     * @return \stdClass id, url and expires (Unix time)
     * @throws api_exception when the request fails or the answer is not an invoice
     */
    public function create_invoice(array $fields): \stdClass {
        $invoice = $this->post('/v1/invoice', $fields);
        $id = $invoice['id'] ?? null;
        $url = $invoice['invoice_url'] ?? null;
        if (
            !(is_string($id) || is_int($id)) || preg_match('/^\d{1,20}$/D', (string) $id) !== 1
            || !is_string($url) || strlen($url) > 1333 || preg_match('~^https?://~i', $url) !== 1
        ) {
            throw new api_exception('The answer has no invoice ID or invoice URL.');
        }
        $end = $invoice['expiration_estimate_date'] ?? null;
        $expires = is_string($end) ? strtotime($end) : false;
        return (object) ['id' => (string) $id, 'url' => $url, 'expires' => $expires ?: time() + HOURSECS];
    }

    /**
     * Sends a request.
     *
     * @param string $path
     * @param string[] $fields
     * @return array
     */
    private function post(string $path, array $fields): array {
        if ($this->url === '' || $this->apikey === '') {
            throw new api_exception('The Turmite URL or the API key is not set in the payment account.');
        }
        $this->curl->setHeader([
            'x-api-key: ' . $this->apikey,
            'Content-Type: application/json',
            'Accept: application/json',
        ]);
        $body = $this->curl->post(
            $this->url . $path,
            json_encode($fields, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ['CURLOPT_TIMEOUT' => self::TIMEOUT, 'CURLOPT_CONNECTTIMEOUT' => self::TIMEOUT, 'CURLOPT_FOLLOWLOCATION' => false]
        );
        $status = (int) ($this->curl->get_info()['http_code'] ?? 0);
        if ($status === 0) {
            // Without an answer, the client returns the reason: a network error, or a URL that the site blocks.
            throw new api_exception(is_string($body) && $body !== '' ? $body : 'The server did not answer.');
        }
        $data = json_decode((string) $body, true);
        if ($status < 200 || $status >= 300) {
            $text = static fn(string $key): string => is_string($data[$key] ?? null) ? $data[$key] : '';
            throw new api_exception($text('message') ?: 'The server answered with an error.', $status, $text('code'));
        }
        if (!is_array($data)) {
            throw new api_exception('The answer is not JSON.', $status);
        }
        return $data;
    }
}
