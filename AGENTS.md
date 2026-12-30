# Turmite for Moodle

Payment gateway `paygw_turmite` for Moodle 4.5, 5.1, 5.2 and 5.3. The repo is the plugin folder. In Moodle it is `payment/gateway/turmite`.

- `amd/src/gateways_modal.js` calls `classes/external/create_invoice.php` and sends the browser to the invoice.
- `ipn.php` receives the payment updates. Each payment account has its own URL, because each has its own IPN secret.
- `classes/decision.php` decides what an update changes. It has no side effects, so unit tests cover it.
- `classes/orders.php` applies the decision under a lock. `save_payment()` and the event go into one transaction, `deliver_order()` and the status "paid" into a second one. When the delivery fails, the order is "undelivered", and the next update from Turmite tries it again.
- `return.php` shows the state of an order and never changes it. `report.php` is the list for the merchant.
- The currencies in `classes/gateway.php` are those of `core_currencies` for which the rate sources of Turmite have a Bitcoin price.
- After a change in `amd/src`, run `npx grunt amd` in the plugin folder of a Moodle 5.3 checkout and commit `amd/build`.

## Test

On a Linux host with Docker, git and Node:

```sh
cd tests/e2e
npm install && npx playwright install chromium
./turmite-testbed up
./site.sh up              # Moodle 4.5 and 5.2 on MariaDB, 5.1 and 5.3 on PostgreSQL
./site.sh phpunit         # or: ./site.sh phpunit 5.3
node run.mjs 5.3          # end to end, for each version
./site.sh down && ./turmite-testbed down
```

`moodle-plugin-ci` must be clean: phplint, phpcs and phpdoc with `--max-warnings 0`, validate, savepoints, mustache, grunt, phpunit and behat. CI runs all of them.

## Release

1. Set `version` and `release` in `version.php`. A change of the tables needs `db/upgrade.php`.
2. Push to `main` and wait for CI.
3. `git tag v1.2.3 && git push origin v1.2.3`. The release workflow attaches `turmite.zip` to the GitHub release.
4. Upload the zip as a new version in Moodle Marketplace.
