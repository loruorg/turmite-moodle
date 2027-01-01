# Turmite for Moodle

Take Bitcoin, Monero, USDT, USDC and other coins in Moodle through your own [Turmite](https://turmite.com) server. Turmite is a free, open source crypto payment gateway that you host yourself.

`paygw_turmite` is a payment gateway for the payment subsystem of Moodle. It works with "Enrolment on payment" and with each other plugin that sells through a payment account. The user selects "Crypto" and pays on the invoice page of your server. Turmite sends signed payment updates (IPN) to Moodle, and the user gets access when the payment is finished.

The plugin holds no keys and no funds. It sends requests only to your Turmite server, and it has no tracking.

## Requirements

- Moodle 4.5, 5.1, 5.2 or 5.3, on MySQL, MariaDB or PostgreSQL
- A Turmite server, an API key and the IPN secret of a Turmite project

## Install

1. Download `turmite.zip` from the [latest release](https://github.com/turmitehq/turmite-moodle/releases).
2. In Moodle, open Site administration > Plugins > Install plugins and select the zip. Or extract it to `payment/gateway/` in the Moodle folder (`public/payment/gateway/` from Moodle 5.1).
3. Open Site administration > Payments > Payment accounts. Create an account, or use one that you have.
4. Click "Turmite crypto payments" next to the account and fill in the settings.
5. Select the payment account in the plugin that sells, for example in the "Enrolment on payment" method of a course.

## Settings

| Setting | Value |
|---|---|
| Turmite URL | The site URL of your Turmite server, for example `https://pay.example.com`. It can have a path |
| API key | An API key of your project. It starts with `tm_` |
| IPN secret | The IPN secret of the same project |

The gateway can be enabled when all three are set. Each payment account has its own settings.

Moodle blocks requests to private addresses and to ports other than 80 and 443. If your Turmite server has such an address, allow it in Site administration > General > Security > HTTP security.

You can add a surcharge in percent in Site administration > Plugins > Payment gateways > Turmite crypto payments.

## Status

Site administration > Reports > Turmite payments lists all orders with their payment updates.

| Turmite status | Order in Moodle |
|---|---|
| No payment yet, `waiting`, `confirming`, `confirmed` | Waiting for payment |
| `partially_paid` | On hold. The user can send the rest |
| `finished` | Paid. Moodle saves the payment and gives access, one time only |
| `expired` | Expired. A late payment still gives access |
| `refunded` | Refunded. Access does not change: Moodle has no function to take it back |

A payment that does not agree with the order (amount, currency or invoice) puts the order on hold and gives no access.

The [documentation](https://turmite.com/docs/moodle/) has the details and help for problems.

## Privacy

The plugin saves who pays, for which item, and the payment updates. It sends the order number, the price and the description of the item (for example the course name) to your Turmite server. It sends no name and no email address. The data is part of the privacy exports and deletions of Moodle.

## Test

Connect Moodle to a Turmite server with `TURMITE_MODE=testnet` and pay with testnet coins. To run the tests of the plugin, see [AGENTS.md](https://github.com/turmitehq/turmite-moodle/blob/main/AGENTS.md).

## License

[GNU GPL v3 or later](LICENSE). The source of the server is in [turmitehq/turmite](https://github.com/turmitehq/turmite).
