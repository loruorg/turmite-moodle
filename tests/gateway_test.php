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

#[\PHPUnit\Framework\Attributes\CoversClass(\paygw_turmite\gateway::class)]
/**
 * Tests of the gateway class.
 *
 * @package    paygw_turmite
 * @copyright  2026 Turmite <contact@turmite.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_turmite\gateway
 */
final class gateway_test extends \advanced_testcase {
    /**
     * Moodle has a name for each currency.
     */
    public function test_get_supported_currencies(): void {
        $currencies = gateway::get_supported_currencies();
        $this->assertSame(array_unique($currencies), $currencies);
        $this->assertContains('EUR', $currencies);
        foreach ($currencies as $currency) {
            $this->assertTrue(get_string_manager()->string_exists($currency, 'core_currencies'), $currency);
        }
    }

    /**
     * The gateway is on after the installation.
     */
    public function test_enabled_after_install(): void {
        $this->assertArrayHasKey('turmite', \core\plugininfo\paygw::get_enabled_plugins());
    }

    /**
     * Settings and the fields with an error.
     *
     * @return array[]
     */
    public static function form_provider(): array {
        $ready = ['enabled' => 1, 'url' => 'https://pay.example.com/crypto', 'apikey' => 'tm_x', 'ipnsecret' => 'x'];
        return [
            'ready' => [$ready, []],
            'http and a port' => [['url' => 'http://10.0.0.2:8080'] + $ready, []],
            'disabled and empty' => [['enabled' => 0, 'url' => '', 'apikey' => '', 'ipnsecret' => ''], []],
            'enabled and empty' => [['url' => '', 'apikey' => '', 'ipnsecret' => ''] + $ready, ['url', 'apikey', 'ipnsecret']],
            'no scheme' => [['url' => 'pay.example.com'] + $ready, ['url']],
            'other scheme' => [['url' => 'ftp://pay.example.com', 'enabled' => 0] + $ready, ['url']],
            'user name' => [['url' => 'https://a:b@pay.example.com'] + $ready, ['url']],
            'query' => [['url' => 'https://pay.example.com/?x=1'] + $ready, ['url']],
        ];
    }

    /**
     * The gateway cannot be enabled without all settings.
     *
     * @dataProvider form_provider
     * @param array $data
     * @param string[] $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('form_provider')]
    public function test_validate_gateway_form(array $data, array $expected): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $account = $this->getDataGenerator()->get_plugin_generator('core_payment')->create_payment_account();
        $persistent = new \core_payment\account_gateway(0, (object) ['accountid' => $account->get('id'), 'gateway' => 'turmite']);
        $form = new \core_payment\form\account_gateway('', ['persistent' => $persistent]);

        $this->assertStringContainsString('ipn.php?account=' . $account->get('id'), $form->render());
        $errors = [];
        gateway::validate_gateway_form($form, (object) $data, [], $errors);
        $this->assertSame($expected, array_keys($errors));
    }
}
