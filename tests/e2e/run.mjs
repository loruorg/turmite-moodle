// End-to-end tests against a real Moodle site and a real Turmite server in demo mode.
//
//   node run.mjs 4.5|5.1|5.2|5.3 [name filter]
//
// Start both first: turmite-testbed up, site.sh up. Use the same TESTBED_NAME, TESTBED_PORT, SITE_NAME and SITE_PORT for each
// command. Screenshots go to SCREENSHOTS (default: no screenshots). The tests run four at a time, those that start with
// "setting:" run alone at the end.
import { execFileSync } from 'node:child_process';
import { createHmac } from 'node:crypto';
import { mkdirSync, readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright';

const [version = '5.3', filter = ''] = process.argv.slice(2);
const here = dirname(fileURLToPath(import.meta.url));
const container = `${process.env.SITE_NAME ?? 'tm-moodle'}-${version}`;
const site = `http://localhost:${Number(process.env.SITE_PORT ?? 18602) + { 4.5: 9, 5.1: 10, 5.2: 11, 5.3: 12 }[version]}`;
const shots = process.env.SCREENSHOTS;
if (shots) mkdirSync(shots, { recursive: true });

const run = (file, args, input) => execFileSync(file, args, { encoding: 'utf8', input, stdio: ['pipe', 'pipe', 'inherit'] }).trim();
const testbed = (...args) => run(join(here, 'turmite-testbed'), args);
const sql = (query) => run(join(here, 'site.sh'), ['sql', version, query]).replaceAll('|', '\t');
const php = (...args) => JSON.parse(run('docker', ['exec', '-i', '-u', 'www-data', container, 'php', '--', ...args.map(String)], readFileSync(join(here, 'data.php'))));
const env = Object.fromEntries(testbed('env').split('\n').map((line) => line.split(/=(.*)/s).slice(0, 2)));

const sleep = (ms) => new Promise((done) => setTimeout(done, ms));
const assert = (ok, message) => {
  if (!ok) throw new Error(message);
};
const equal = (got, want, what) => assert(String(got) === String(want), `${what}: want ${want}, got ${got}`);
async function until(read, want, what) {
  let got;
  for (let i = 0; i < 120; i++) {
    got = read();
    if (String(got) === String(want)) return;
    await sleep(500);
  }
  equal(got, want, what);
}

const { account, gateways } = php('setup');
const browser = await chromium.launch();
const text = (page) => page.locator('body').innerText();
const shot = (page, file) => shots && page.screenshot({ path: join(shots, `moodle${version}-${file}.png`), fullPage: true });

async function open(username, password, width = 1280, height = 900) {
  const context = await browser.newContext({ viewport: { width, height }, locale: 'en-US' });
  await context.route((url) => url.hostname !== 'localhost', (route) => route.abort());
  const page = await context.newPage();
  page.setDefaultTimeout(60000);
  // A request of the login page that ends after the login can bring back the old session cookie. Then log in again.
  for (let i = 0; i < 3; i++) {
    await page.goto(`${site}/login/index.php`, { waitUntil: 'networkidle' });
    if (!(await page.locator('#username').count())) break;
    await page.fill('#username', username);
    await page.fill('#password', password);
    await page.click('#loginbtn');
    await page.waitForLoadState('load');
  }
  return page;
}
const admin = () => open('admin', 'turmite-testbed-only', 1440);

/** Creates a user and a course, and opens the page that asks for the payment. */
async function visit(o, { cost = 49.9, currency = 'EUR', width } = {}) {
  Object.assign(o, { cost, currency }, php('course', account, cost, currency));
  o.page = await open(o.username, 'Turmite-testbed-1', width);
  await o.page.goto(`${site}/course/view.php?id=${o.course}`);
}
async function pay(o) {
  // The button works when the scripts of the page are ready.
  await o.page.waitForFunction(() => document.readyState === 'complete' && window.M?.util?.pending_js?.length === 0);
  await o.page.getByRole('button', { name: 'Select payment type' }).click();
  const dialog = o.page.getByRole('dialog');
  await dialog.locator('input[name=payby][value=turmite]').check({ force: true });
  await dialog.getByText('Cost: ').waitFor();
  return dialog.getByRole('button', { name: 'Proceed' });
}
const reload = (o) =>
  ([o.id, o.invoice, o.invoiceUrl, o.status, o.note, o.turmiteid] = sql(
    `select id, invoiceid, invoiceurl, status, coalesce(note, ''), coalesce(turmiteid, '') from mdl_paygw_turmite_orders where userid=${o.user} order by id desc limit 1`,
  ).split('\t'));
/** Starts a payment with the page of the course, and reads the order from the database. */
async function order(o, options) {
  await visit(o, options);
  await (await pay(o)).click();
  await o.page.waitForURL(`${env.TURMITE_URL}/i/**`);
  reload(o);
  equal(o.page.url(), o.invoiceUrl, 'invoice URL');
  equal(o.status, 'waiting', 'status of the new order');
}
const status = (o) => reload(o) && o.status;
const enrolled = (o) => sql(`select count(*) from mdl_user_enrolments where userid=${o.user} and enrolid=${o.enrol}`);
const payments = (o) => sql(`select count(*) from mdl_payments where userid=${o.user}`);
const access = (o, want, what) => equal([status(o), enrolled(o), payments(o)], want, what);
const returnUrl = (o) => `${site}/payment/gateway/turmite/return.php?id=${o.id}`;

const ipnUrl = `${site}/payment/gateway/turmite/ipn.php?account=${account}`;
function ipn(body, { secret = env.TURMITE_IPN_SECRET, time = Math.floor(Date.now() / 1000), headers, url = ipnUrl, method = 'POST' } = {}) {
  const raw = typeof body === 'string' ? body : JSON.stringify(body);
  return fetch(url, {
    method,
    redirect: 'manual',
    body: method === 'GET' ? undefined : raw,
    headers: headers ?? {
      'content-type': 'application/json',
      'x-turmite-timestamp': String(time),
      'x-turmite-signature': `v1=${createHmac('sha256', secret).update(`${time}.${raw}`).digest('hex')}`,
    },
  }).then(async (r) => {
    // A PHP notice in the answer is an error too.
    equal(JSON.parse(await r.text()).ok, r.status === 200, 'answer body');
    assert(!r.headers.get('set-cookie'), 'the endpoint sets no cookie');
    return r.status;
  });
}
let nextPayment = Date.now() * 1000;
const payment = (o, name, change = {}) => ({
  payment_id: nextPayment++, payment_status: name, order_id: o.id, invoice_id: Number(o.invoice), price_amount: o.cost,
  price_currency: o.currency.toLowerCase(), pay_amount: 0.001, actually_paid: 0.001, pay_currency: 'btc', network: 'btc', payin_hash: null,
  updated_at: new Date().toISOString(), ...change,
});

async function settings(o) {
  const page = (o.page = await admin());
  equal(gateways.split(',').includes('turmite'), true, 'the gateway is on after the installation');
  await page.goto(`${site}/payment/accounts.php`);
  await page.locator('tr', { hasText: 'School account' }).last().getByRole('link', { name: 'Turmite crypto payments' }).click();
  await page.locator('#id_enabled').check();
  await page.fill('#id_url', 'ftp://nope');
  await page.click('#id_submitbutton');
  await page.getByText('The URL must look like').waitFor();
  await page.locator('#id_error_apikey', { hasText: 'Required' }).waitFor();
  await page.locator('#id_error_ipnsecret', { hasText: 'Required' }).waitFor();
  await page.fill('#id_url', env.TURMITE_URL);
  for (const [name, value] of [['apikey', env.TURMITE_API_KEY], ['ipnsecret', env.TURMITE_IPN_SECRET]]) {
    await page.locator(`#id_${name}`).evaluate((input, v) => { input.value = v; input.dispatchEvent(new Event('change', { bubbles: true })); }, value);
  }
  await page.click('#id_submitbutton');
  await page.waitForURL(`${site}/payment/accounts.php*`);
  await page.locator('tr', { hasText: 'School account' }).last().getByRole('link', { name: 'Turmite crypto payments' }).click();
  await page.locator('#id_url').waitFor();
  equal(await page.inputValue('#id_url'), env.TURMITE_URL, 'saved URL');
  assert(!(await text(page)).includes(env.TURMITE_API_KEY) && !(await text(page)).includes(env.TURMITE_IPN_SECRET), 'the page masks the secrets');
  assert((await text(page)).includes(`ipn.php?account=${account}`), 'IPN URL');
  await shot(page, 'settings');
}

const tests = {
  async 'paid, and the same IPN again'(o) {
    await order(o);
    const paid = JSON.parse(testbed('pay', o.id));
    await until(() => status(o), 'paid', 'status');
    access(o, 'paid,1,1', 'after the payment');
    equal(o.turmiteid, paid.payment_id, 'Turmite payment ID');
    equal(Number(sql(`select amount from mdl_payments where userid=${o.user}`)), o.cost, 'amount in Moodle');
    await o.page.goto(returnUrl(o));
    equal(o.page.url(), `${site}/course/view.php?id=${o.course}`, 'the return page opens the course');
    assert((await text(o.page)).includes('We received your crypto payment.'), 'the course says paid');
    await shot(o.page, 'paid');
    const again = payment(o, 'finished', { payment_id: Number(paid.payment_id), actually_paid: paid.actually_paid, updated_at: paid.updated_at });
    const events = () => sql(`select count(*) from mdl_paygw_turmite_events where orderid=${o.id}`);
    const before = events();
    sql(`delete from mdl_user_enrolments where userid=${o.user}`);
    equal(await ipn(again), 200, 'repeat');
    equal(events(), before, 'events after the repeat');
    access(o, 'paid,0,1', 'the repeat does not deliver again');
  },

  async 'four IPNs at the same moment'(o) {
    await order(o, { currency: 'USD', cost: 120 });
    const body = payment(o, 'finished');
    equal(await Promise.all([1, 2, 3, 4].map(() => ipn(body))), '200,200,200,200', 'answers');
    access(o, 'paid,1,1', 'after the payment');
    equal(sql(`select count(*) from mdl_logstore_standard_log where relateduserid=${o.user} and eventname like '%user_enrolment_created'`), 1, 'enrolments');
    equal(await ipn(payment(o, 'finished')), 200, 'a second payment');
    access(o, 'paid,1,1', 'after the second payment');
    equal(o.note, 'double', 'note');
  },

  async 'return page before the payment, half paid, then the rest'(o) {
    await order(o);
    await o.page.goto(returnUrl(o));
    assert((await text(o.page)).includes('The payment is not confirmed yet.'), 'the page says not confirmed');
    equal(await o.page.getByRole('link', { name: 'Open the payment page' }).getAttribute('href'), o.invoiceUrl, 'payment link');
    await shot(o.page, 'return');
    access(o, 'waiting,0,0', 'after the return page');
    testbed('pay', o.id, 'btc', '0.5');
    await until(() => status(o), 'onhold', 'status after half');
    access(o, 'onhold,0,0', 'after half');
    await o.page.goto(returnUrl(o));
    assert((await text(o.page)).includes('We received only a part of the amount.'), 'the page says partial');
    testbed('pay', o.id, 'btc', '0.5');
    await until(() => status(o), 'paid', 'status after the rest');
    // The page checks the order by itself.
    await o.page.waitForURL(`${site}/course/view.php?id=${o.course}`, { timeout: 60000 });
    access(o, 'paid,1,1', 'after the rest');
  },

  async 'refunded'(o) {
    await order(o);
    testbed('pay', o.id);
    await until(() => status(o), 'paid', 'status');
    testbed('action', o.id, 'refunded');
    await until(() => status(o), 'refunded', 'status after the refund');
    await o.page.goto(returnUrl(o));
    assert((await text(o.page)).includes('This payment was refunded.'), 'the page says refunded');
  },

  async 'expired, then a late payment'(o) {
    await order(o);
    const old = payment(o, 'waiting');
    const current = payment(o, 'waiting');
    equal([await ipn(old), await ipn(current)], '200,200', 'two coins');
    equal(await ipn({ ...old, payment_status: 'expired' }), 200, 'the first coin expires');
    equal(status(o), 'waiting', 'status after the older payment expired');
    equal(await ipn({ ...current, payment_status: 'expired', updated_at: new Date().toISOString() }), 200, 'the second coin expires');
    equal(status(o), 'expired', 'status');
    equal(await ipn({ ...current, payment_status: 'finished', updated_at: new Date().toISOString() }), 200, 'late payment');
    access(o, 'paid,1,1', 'after the late payment');
    equal(await ipn({ ...current, payment_status: 'partially_paid', updated_at: '2020-01-01T00:00:00.000Z' }), 200, 'an old update');
    access(o, 'paid,1,1', 'after an old update');
  },

  async 'back to the course without a payment'(o) {
    await order(o);
    const first = o.id;
    await o.page.getByRole('link', { name: /return to/i }).click();
    await o.page.waitForURL(`${site}/enrol/index.php?id=${o.course}`);
    assert((await text(o.page)).includes('The payment was not completed.'), 'message');
    equal(status(o), 'waiting', 'status');
    await (await pay(o)).click();
    await o.page.waitForURL(o.invoiceUrl);
    reload(o);
    equal(o.id, first, 'the open invoice is used again');
  },

  async 'double click'(o) {
    await visit(o);
    const answers = await o.page.evaluate(async ({ enrol }) => {
      const call = () =>
        fetch(`${M.cfg.wwwroot}/lib/ajax/service.php?sesskey=${M.cfg.sesskey}`, {
          method: 'POST',
          body: JSON.stringify([{ index: 0, methodname: 'paygw_turmite_create_invoice', args: { component: 'enrol_fee', paymentarea: 'fee', itemid: enrol, description: 'Course', returnurl: location.href } }]),
        }).then((r) => r.json());
      return (await Promise.all([call(), call(), call()])).map((r) => r[0].data?.invoiceurl ?? JSON.stringify(r));
    }, { enrol: Number(o.enrol) });
    reload(o);
    equal(answers, [o.invoiceUrl, o.invoiceUrl, o.invoiceUrl], 'answers');
    equal(sql(`select count(*) from mdl_paygw_turmite_orders where userid=${o.user}`), 1, 'orders');
  },

  async 'refused IPNs'(o) {
    await order(o);
    const body = payment(o, 'finished');
    const now = Math.floor(Date.now() / 1000);
    equal(await ipn(body, { secret: 'wrong' }), 401, 'wrong signature');
    equal(await ipn(body, { headers: {} }), 401, 'no signature');
    equal(await ipn(body, { time: now - 400 }), 401, 'old');
    equal(await ipn(body, { time: now + 400 }), 401, 'future');
    equal(await ipn(body, { method: 'GET' }), 401, 'GET');
    equal(await ipn(body, { url: `${ipnUrl}9` }), 401, 'another payment account');
    equal(await ipn(body, { url: ipnUrl.split('?')[0] }), 401, 'no payment account');
    equal(await ipn('not json'), 400, 'not JSON');
    equal(await ipn({ event: 'test', data: { message: 'Test event from Turmite.' } }), 200, 'test event');
    equal(await ipn({ ...body, order_id: '99999999' }), 404, 'unknown order');
    equal(await ipn({ ...body, order_id: "1' or '1'='1" }), 404, 'order that is no number');
    access(o, 'waiting,0,0', 'after refused IPNs');
  },

  async 'wrong amount, currency or invoice'(o) {
    await order(o);
    for (const change of [{ price_amount: 0.01 }, { price_currency: 'usd' }, { invoice_id: 1 }, { invoice_id: null }]) {
      sql(`update mdl_paygw_turmite_orders set status='waiting', note=null where id=${o.id}`);
      equal(await ipn(payment(o, 'finished', change)), 200, JSON.stringify(change));
      access(o, 'onhold,0,0', JSON.stringify(change));
      equal(o.note, 'mismatch', 'note');
    }
    await o.page.goto(returnUrl(o));
    assert((await text(o.page)).includes('needs a check'), 'the page says on hold');
  },

  async 'the return page belongs to one user'(o) {
    await order(o);
    const other = {};
    await visit(other);
    await other.page.goto(returnUrl(o));
    assert((await text(other.page)).includes('This order does not exist.'), 'another user');
    await other.page.context().close();
  },

  async 'delivery fails, then works'(o) {
    await order(o);
    sql(`update mdl_enrol set enrol='gone' where id=${o.enrol}`);
    const body = payment(o, 'finished');
    equal(await ipn(body), 500, 'answer');
    access(o, 'undelivered,0,1', 'the payment is saved');
    await o.page.goto(returnUrl(o));
    assert((await text(o.page)).includes('we could not give you access yet'), 'the page says so');
    sql(`update mdl_enrol set enrol='fee' where id=${o.enrol}`);
    equal(await ipn(body), 200, 'the server tries again');
    access(o, 'paid,1,1', 'after the second attempt');
  },

  async 'report'(o) {
    await order(o);
    equal(await ipn(payment(o, 'partially_paid', { actually_paid: 0.0004, updated_at: '2026-01-01T00:00:01.000Z' })), 200, 'part');
    equal(await ipn(payment(o, 'finished', { payin_hash: '4a5e1e4baab89f3a32518a88c31bc87f618f76673e2cc77ab2127b7afdeda33b' })), 200, 'rest');
    equal(await ipn(payment(o, 'finished', { price_amount: 1 })), 200, 'wrong amount after the payment');
    access(o, 'paid,1,1', 'after the payment');
    const page = await admin();
    await page.goto(`${site}/admin/search.php#linkreports`);
    await page.goto(`${site}/payment/gateway/turmite/report.php`);
    const row = page.locator('tr', { hasText: o.turmiteid });
    const line = await row.innerText();
    for (const want of [o.id, 'Ada Miller', 'Enrolment on payment', '49.90', 'Paid']) assert(line.includes(want), `the report has "${want}": ${line}`);
    await shot(page, 'report');
    await page.goto(`${site}/payment/gateway/turmite/report.php?order=${o.id}`);
    const details = await text(page);
    for (const want of [o.invoice, '0.0004 of 0.001 BTC', '4a5e1e4b', 'The payment does not agree with the order. Check it in Turmite. (price_amount)']) {
      assert(details.includes(want), `the order page has "${want}"`);
    }
    await shot(page, 'order');
    await page.context().close();
    await o.page.goto(`${site}/payment/gateway/turmite/report.php?order=${o.id}`);
    assert(!(await text(o.page)).includes('4a5e1e4b'), 'a student does not see the report');
  },

  async 'narrow window'(o) {
    await visit(o, { width: 390 });
    await pay(o);
    await sleep(500);
    await shot(o.page, 'checkout-390');
  },

  async 'checkout'(o) {
    await visit(o);
    await pay(o);
    await sleep(500);
    await shot(o.page, 'checkout');
    assert((await o.page.getByRole('dialog').innerText()).includes('Crypto'), 'the dialog has the gateway');
  },

  async 'setting: the server does not answer'(o) {
    await visit(o);
    sql(`update mdl_payment_gateways set config=replace(config, 'tm_', 'xx_') where accountid=${account}`);
    try {
      await (await pay(o)).click();
      await o.page.getByText('The crypto payment could not start.').waitFor();
      await shot(o.page, 'error');
      equal(sql(`select count(*) from mdl_paygw_turmite_orders where userid=${o.user}`), 0, 'orders');
      const log = sql(`select other from mdl_logstore_standard_log where userid=${o.user} and eventname like '%invoice_failed'`);
      assert(log.includes('401'), `the log has the status: ${log}`);
    } finally {
      sql(`update mdl_payment_gateways set config=replace(config, 'xx_', 'tm_') where accountid=${account}`);
    }
  },

  async 'setting: maintenance mode'(o) {
    await order(o);
    sql("update mdl_config set value='1' where name='maintenance_enabled'");
    run('docker', ['exec', '-u', 'www-data', container, 'php', '/var/www/html/admin/cli/purge_caches.php', '--muc']);
    try {
      equal(await ipn(payment(o, 'finished')), 200, 'answer');
      access(o, 'paid,1,1', 'after the payment');
    } finally {
      sql("update mdl_config set value='0' where name='maintenance_enabled'");
      run('docker', ['exec', '-u', 'www-data', container, 'php', '/var/www/html/admin/cli/purge_caches.php', '--muc']);
    }
  },
};

let failed = 0;
async function test(title, work) {
  const start = Date.now();
  const o = {};
  try {
    await work(o);
    console.log(`ok    ${title} (${((Date.now() - start) / 1000).toFixed(1)} s)`);
  } catch (e) {
    failed++;
    console.log(`FAIL  ${title}: ${e.message}\n      at ${o.page?.url()}`);
    if (o.page) await Promise.resolve(shot(o.page, `failed-${title.replace(/\W+/g, '-')}`)).catch(() => {});
  }
  await o.page?.context().close();
}
await test('settings page', settings);
// The other tests need the settings.
if (failed) process.exit(1);
const chosen = Object.entries(tests).filter(([title]) => title.includes(filter));
const alone = chosen.filter(([title]) => title.startsWith('setting:'));
const queue = chosen.filter((entry) => !alone.includes(entry));
await Promise.all([1, 2, 3, 4].map(async () => {
  for (let next; (next = queue.shift()); ) await test(...next);
}));
for (const next of alone) await test(...next);
await browser.close();
process.exit(failed ? 1 : 0);
