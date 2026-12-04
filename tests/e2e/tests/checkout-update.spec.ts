import { test, expect, Page } from '@playwright/test';
import {
  adminLogin,
  blockReturnToShop,
  captureMonduOrder,
  confirmHostedCheckout,
  dbConfigured,
  getMonduOrder,
  goToOrderStep,
  makeShippingRulesUnambiguous,
  monduApiKey,
  openOrderOverview,
  placedOrder,
  quote,
  sendWebhook,
  shopExec,
  sql,
  submitOrder,
  waitForMonduState,
} from './helpers';

/**
 * PT-5934: payment method names and logos, net term selection, the net term in the admin order view, order
 * placement from the order/authorized webhook when the buyer does not come back, webhook topics without a
 * sub-topic, quantity changes of variant articles and deleting a canceled order.
 *
 * Needs the shop database (E2E_DB_NAME), the Mondu sandbox key (E2E_MONDU_API_KEY), the admin password
 * (E2E_ADMIN_PASSWORD) and, for the webhook tests, the module's webhook secret (E2E_WEBHOOK_SECRET or the shop
 * container E2E_SHOP_CONTAINER to read it from). The invoice method must have the net terms 30,60 enabled
 * (setting oemonduNetTermsInvoice).
 */

test.use({ video: 'on' });
test.skip(!dbConfigured || !monduApiKey, 'needs E2E_DB_NAME and E2E_MONDU_API_KEY');

// variant article ("Match", size M) of the OXID 7.2 demo data: its own title is empty
const VARIANT_ID = process.env.E2E_VARIANT_ID ?? '3dea47bf762cdb0480771590dbac1e61';

let restoreShippingRules = () => {};
test.beforeAll(() => {
  restoreShippingRules = makeShippingRulesUnambiguous();
});
test.afterAll(() => restoreShippingRules());

test('payment page shows the new names and logos, no data privacy text', async ({ page }) => {
  await goToOrderStep(page, 'oxmondu_invoice', {
    onPayment: async (p) => {
      const invoice = p.locator('label[for="payment_oxmondu_invoice"]');
      await expect(invoice).toContainText('Rechnungskauf');
      await expect(invoice.locator('img')).toHaveAttribute('src', /images\/de\/invoice_white_rectangle\.png/);

      await expect(p.locator('label[for="payment_oxmondu_direct_debit"]')).toContainText('SEPA-Lastschrift');
      await expect(p.locator('label[for="payment_oxmondu_direct_debit"] img')).toHaveAttribute('src', /sepa_white_rectangle/);
      await expect(p.locator('label[for="payment_oxmondu_pay_now"]')).toContainText('Echtzeitüberweisung');
      await expect(p.locator('label[for="payment_oxmondu_pay_now"] img')).toHaveAttribute('src', /instant_pay_white_rectangle/);
      await expect(p.locator('label[for="payment_oxmondu_installment_by_invoice"]')).toContainText('per Überweisung');

      // the old notice linked to mondu.ai/.../datenschutzgrundverordnung-kaeufer
      for (const block of await p.locator('input[id^="payment_oxmondu"]').all()) {
        const item = block.locator('xpath=ancestor::div[contains(@class,"well")][1]');
        await expect(item).not.toContainText(/personenbezogenen Daten|personal data/i);
        await expect(item.locator('a[href*="datenschutzgrundverordnung"]')).toHaveCount(0);
      }
      await p.screenshot({ path: 'test-results/pt5934-payment-page.png', fullPage: true });
    },
  });
});

test('buyer picks a net term, Mondu authorizes it and the admin order view shows it', async ({ page }) => {
  const order = await captureMonduOrder(page);

  await goToOrderStep(page, 'oxmondu_invoice', {
    onPayment: async (p) => {
      const select = p.locator('select[name="dynvalue[mondu_net_term_oxmondu_invoice]"]');
      await expect(select.locator('option')).toHaveText(['30 Tage', '60 Tage']);
      await select.selectOption('60');
      // a method with no terms enabled shows no field
      await expect(p.locator('[name="dynvalue[mondu_net_term_oxmondu_installment]"]')).toHaveCount(0);
    },
  });
  await submitOrder(page);
  await confirmHostedCheckout(page);

  expect(order.uuid).toBeTruthy();
  expect((await getMonduOrder(page.request, order.uuid)).authorized_net_term).toBe(60);

  const placed = placedOrder(order.uuid);
  expect(placed).toBeTruthy();
  expect(sql(`select authorized_net_term from oemondu_orders where order_uuid = ${quote(order.uuid)}`)).toBe('60');

  const admin = await adminLogin(page);
  await openOrderOverview(page, admin, placed!.id);
  await expect(page.locator('body')).toContainText('Zahlungsziel (Mondu)');
  await expect(page.locator('body')).toContainText('60 Tage');
});

test('order is placed from the order/authorized webhook when the buyer does not come back', async ({ page }) => {
  const order = await captureMonduOrder(page);
  const cut = await blockReturnToShop(page);

  await goToOrderStep(page, 'oxmondu_invoice');
  await submitOrder(page);
  await page.waitForURL('**mondu.ai/**', { timeout: 60_000 });

  const confirmButton = page.getByRole('button', { name: /zahlen mit|pay with|bestätigen|confirm|submit/i }).first();
  await confirmButton.waitFor({ state: 'visible', timeout: 30_000 });
  await confirmButton.click({ force: true });

  await waitForMonduState(page, order.uuid, ['authorized']);
  await expect.poll(() => cut.blocked, { timeout: 30_000 }).toBe(true);
  expect(placedOrder(order.uuid), 'no OXID order before the webhook').toBeNull();
  await cut.release();

  const response = await sendWebhook(page, {
    topic: 'order/authorized',
    order_uuid: order.uuid,
    order_state: 'authorized',
  });
  expect(response.status(), await response.text()).toBe(200);

  const placed = placedOrder(order.uuid);
  expect(placed, 'OXID order placed from the webhook').toBeTruthy();
  expect(sql(`select count(*) from oemondu_pending_checkouts where order_uuid = ${quote(order.uuid)}`)).toBe('0');

  const monduOrder = await getMonduOrder(page.request, order.uuid);
  expect(monduOrder.state).toBe('confirmed');
  expect(monduOrder.external_reference_id).toBe(placed!.number);

  // a second webhook does not place a second order
  expect((await sendWebhook(page, { topic: 'order/confirmed', order_uuid: order.uuid, order_state: 'confirmed' })).status()).toBe(200);
  expect(sql(`select count(*) from oemondu_orders where order_uuid = ${quote(order.uuid)}`)).toBe('1');

  // the buyer orders again in the same session: the new Mondu order gets a new OXID order id
  await page.unroute(/cl=oemonducheckout/);
  const second = await captureMonduOrder(page);
  await page.goto('/index.php?cl=order');
  await submitOrder(page);
  await page.waitForURL('**mondu.ai/**', { timeout: 60_000 });
  const secondSession = JSON.parse(
    sql(`select session_data from oemondu_pending_checkouts where order_uuid = ${quote(second.uuid)}`),
  );
  expect(secondSession.sess_challenge).toBeTruthy();
  expect(secondSession.sess_challenge, 'not the id of the placed order').not.toBe(placed!.id);

  // the buyer comes back after all (e.g. from the browser history): the thank-you page, no second order
  await page.goto(cut.returnUrl);
  await expect(page).toHaveURL(/cl=thankyou/);
  await expect(page.locator('body')).toContainText(placed!.number);
  expect(sql(`select count(*) from oemondu_orders where order_uuid = ${quote(order.uuid)}`)).toBe('1');
});

test('a webhook topic without a sub-topic is accepted', async ({ page }) => {
  const response = await sendWebhook(page, { topic: 'order', order_uuid: 'e2e-unknown' });
  expect(response.status()).toBe(200);
});

test('changing the quantity of a variant article in the admin adjusts the Mondu order', async ({ page }) => {
  const order = await captureMonduOrder(page);
  await goToOrderStep(page, 'oxmondu_invoice', { productId: VARIANT_ID });
  await submitOrder(page);
  await confirmHostedCheckout(page);

  const placed = placedOrder(order.uuid)!;
  const before = (await getMonduOrder(page.request, order.uuid)).real_price_cents;
  const orderArticleId = sql(`select oxid from oxorderarticles where oxorderid = ${quote(placed.id)} limit 1`);

  const admin = await adminLogin(page);
  await page.goto(
    `/admin/index.php?cl=order_article&oxid=${placed.id}&force_admin_sid=${admin.sid}&stoken=${admin.stoken}&shp=1`,
  );
  await page.fill(`input[name="aOrderArticles[${orderArticleId}][oxamount]"]`, '2');
  await Promise.all([
    page.waitForNavigation(),
    page.evaluate(() => {
      const form = document.getElementById('search') as HTMLFormElement;
      (form.querySelector('input[name="fnc"]') as HTMLInputElement).value = 'updateOrder';
      form.submit();
    }),
  ]);

  await expect(page.locator('body')).not.toContainText(/Must be filled|can not be adjusted/i);
  const after = (await getMonduOrder(page.request, order.uuid)).real_price_cents;
  expect(after).toBeGreaterThan(before);

  const line = (await getMonduOrder(page.request, order.uuid)).lines?.[0]?.line_items?.[0];
  if (line) expect(line.title).toContain('Match');
});

test('a canceled order can be deleted', async ({ page }) => {
  const order = await captureMonduOrder(page);
  await goToOrderStep(page, 'oxmondu_invoice');
  await submitOrder(page);
  await confirmHostedCheckout(page);
  const placed = placedOrder(order.uuid)!;

  const admin = await adminLogin(page);
  const listUrl = (fnc: string) =>
    `/admin/index.php?cl=order_list&fnc=${fnc}&oxid=${placed.id}&force_admin_sid=${admin.sid}&stoken=${admin.stoken}&shp=1`;

  await page.goto(listUrl('cancelOrder'));
  await waitForMonduState(page, order.uuid, ['canceled']);
  expect(sql(`select oxstorno from oxorder where oxid = ${quote(placed.id)}`)).toBe('1');

  await page.goto(listUrl('deleteEntry'));
  await expect(page.locator('body')).not.toContainText('can not be canceled by Mondu');
  expect(sql(`select count(*) from oxorder where oxid = ${quote(placed.id)}`)).toBe('0');
});

for (const [paymentId, monduMethod] of [
  ['oxmondu_pay_now', 'pay_now'],
  ['oxmondu_installment_by_invoice', 'installment_by_invoice'],
] as const) {
  test(`${paymentId} creates a ${monduMethod} order on the hosted checkout`, async ({ page }) => {
    const order = await captureMonduOrder(page);
    await goToOrderStep(page, paymentId);
    await submitOrder(page);
    await page.waitForURL('**mondu.ai/**', { timeout: 60_000 });

    expect(order.uuid).toBeTruthy();
    const monduOrder = await getMonduOrder(page.request, order.uuid);
    // the API reports an installment_by_invoice order as "invoice" until the buyer has chosen the plan,
    // also for an order created directly through the API
    expect(monduOrder.payment_method).toBe(monduMethod === 'installment_by_invoice' ? 'invoice' : monduMethod);
  });
}

test('the webhook places the order with the amount the buyer confirmed, also when shipping is calculated differently now', async ({
  page,
}) => {
  // OXID can calculate the shipping of the same basket differently in the webhook request, e.g. when two shipping
  // rules have the same priority. Here the shipping costs change after the buyer has paid.
  const order = await captureMonduOrder(page);
  const cut = await blockReturnToShop(page);
  await goToOrderStep(page, 'oxmondu_invoice');
  await submitOrder(page);
  await page.waitForURL('**mondu.ai/**', { timeout: 60_000 });
  await page.getByRole('button', { name: /zahlen mit|pay with|bestätigen|confirm|submit/i }).first().click({ force: true });
  await waitForMonduState(page, order.uuid, ['authorized']);
  await cut.release();

  const standard = sql(`select oxid, oxaddsum from oxdelivery where oxtitle = 'Standard'`).split('\t');
  sql(`update oxdelivery set oxaddsum = oxaddsum + 10 where oxid = ${quote(standard[0])}`);
  try {
    const response = await sendWebhook(page, { topic: 'order/authorized', order_uuid: order.uuid, order_state: 'authorized' });
    expect(response.status(), await response.text()).toBe(200);
  } finally {
    sql(`update oxdelivery set oxaddsum = ${Number(standard[1])} where oxid = ${quote(standard[0])}`);
  }

  const placed = placedOrder(order.uuid);
  expect(placed, 'OXID order placed from the webhook').toBeTruthy();
  const monduOrder = await getMonduOrder(page.request, order.uuid);
  expect(monduOrder.state).toBe('confirmed');
  const oxidCents = Math.round(Number(sql(`select oxtotalordersum from oxorder where oxid = ${quote(placed!.id)}`)) * 100);
  expect(oxidCents).toBe(monduOrder.real_price_cents);
});

// --- net term settings ---

type Admin = { sid: string; stoken: string };

async function openModuleSettings(page: Page, admin: Admin) {
  await page.goto(`/admin/index.php?cl=module_config&oxid=oemondu&force_admin_sid=${admin.sid}&stoken=${admin.stoken}&shp=1`);
  // the setting groups are collapsed
  for (const group of await page.locator('div.groupExp > div > a.rc').all()) await group.click();
}

/** Selects the terms in the net term setting of the module settings and saves. */
async function saveNetTerms(page: Page, admin: Admin, setting: string, terms: string[]) {
  await openModuleSettings(page, admin);
  await page.locator(`select[data-mondu-net-terms-for="${setting}"]`).selectOption(terms);
  await Promise.all([page.waitForNavigation(), page.locator('input.confinput[name="save"]').click()]);
}

function savedNetTerms(setting: string): string {
  const yaml = shopExec('cat /var/www/html/var/configuration/shops/1/modules/oemondu.yaml');
  const match = yaml.match(new RegExp(`${setting}:[\\s\\S]*?value:\\s*'?([^'\\n]*)'?`));
  return match ? match[1].trim() : '';
}

test.describe('net term settings', () => {
  test.describe.configure({ mode: 'serial' });
  let original = '';
  test.beforeAll(() => {
    original = savedNetTerms('oemonduNetTermsInvoice');
  });
  test.afterAll(async ({ browser }) => {
    const page = await browser.newPage();
    await saveNetTerms(page, await adminLogin(page), 'oemonduNetTermsInvoice', original.split(',').filter(Boolean));
    await page.close();
  });

  test('the settings offer the net terms of the Mondu account per payment method', async ({ page, request }) => {
    const admin = await adminLogin(page);
    await openModuleSettings(page, admin);

    for (const [setting, method] of [
      ['oemonduNetTermsInvoice', 'invoice'],
      ['oemonduNetTermsDirectDebit', 'direct_debit'],
      ['oemonduNetTermsPayNow', 'pay_now'],
    ]) {
      const res = await request.get(
        `${process.env.E2E_MONDU_API_URL ?? 'https://api.demo.mondu.ai/api/v1'}/payment_terms?source=widget&payment_method=${method}`,
        { headers: { 'Api-Token': monduApiKey } },
      );
      const apiTerms = [...new Set(((await res.json()).payment_terms as { net_term: number }[]).map((t) => String(t.net_term)))];
      const options = await page.locator(`select[data-mondu-net-terms-for="${setting}"] option`).evaluateAll((o) =>
        o.map((x) => (x as HTMLOptionElement).value),
      );
      for (const term of apiTerms) expect(options, `${setting} offers ${term}`).toContain(term);
    }
    await expect(page.locator('select[data-mondu-net-terms-for="oemonduNetTermsInvoice"] option:checked')).toHaveText(['30 Tage', '60 Tage']);
    await page.screenshot({ path: 'test-results/pt5934-net-term-settings.png', fullPage: true });

    await saveNetTerms(page, admin, 'oemonduNetTermsInvoice', ['14', '60']);
    expect(savedNetTerms('oemonduNetTermsInvoice')).toBe('14,60');
  });

  test('a single net term is shown as text and sent with the order', async ({ page }) => {
    await saveNetTerms(page, await adminLogin(page), 'oemonduNetTermsInvoice', ['60']);
    await page.context().clearCookies();

    const order = await captureMonduOrder(page);
    await goToOrderStep(page, 'oxmondu_invoice', {
      onPayment: async (p) => {
        const item = p.locator('#payment_oxmondu_invoice').locator('xpath=ancestor::div[contains(@class,"well")][1]');
        await expect(item.locator('select')).toHaveCount(0);
        await expect(item).toContainText('60 Tage');
        await expect(p.locator('input[type="hidden"][name="dynvalue[mondu_net_term_oxmondu_invoice]"]')).toHaveValue('60');
      },
    });
    await submitOrder(page);
    await confirmHostedCheckout(page);
    expect((await getMonduOrder(page.request, order.uuid)).authorized_net_term).toBe(60);
  });

  test('the checkout only offers the net terms of the buyer\'s country', async ({ page }) => {
    // the sandbox account has 30 and 60 days in Germany, only 30 days in Austria
    await saveNetTerms(page, await adminLogin(page), 'oemonduNetTermsInvoice', ['30', '60']);
    await page.context().clearCookies();

    const austria = sql(`select oxid from oxcountry where oxisoalpha2 = 'AT'`);
    const assigned = sql(
      `select count(*) from oxobject2payment where oxpaymentid = 'oxmondu_invoice' and oxobjectid = ${quote(austria)} and oxtype = 'oxcountry'`,
    );
    if (assigned === '0') {
      sql(`insert into oxobject2payment (oxid, oxpaymentid, oxobjectid, oxtype) values ('e2e-mondu-invoice-at', 'oxmondu_invoice', ${quote(austria)}, 'oxcountry')`);
    }
    try {
      await goToOrderStep(page, 'oxmondu_invoice', {
        country: 'Österreich',
        extra: { oxzip: '1010', oxcity: 'Wien', oxstreet: 'Stephansplatz', oxstreetnr: '1' },
        onPayment: async (p) => {
          const item = p.locator('#payment_oxmondu_invoice').locator('xpath=ancestor::div[contains(@class,"well")][1]');
          await expect(item.locator('select')).toHaveCount(0);
          await expect(item).toContainText('30 Tage');
          await expect(item).not.toContainText('60 Tage');
        },
      });
    } finally {
      sql(`delete from oxobject2payment where oxid = 'e2e-mondu-invoice-at'`);
    }
  });

  test('no net term is offered in a country the Mondu account has no terms for', async ({ page }) => {
    // the sandbox account has no invoice terms for Switzerland
    await page.context().clearCookies();
    const switzerland = sql(`select oxid from oxcountry where oxisoalpha2 = 'CH'`);
    sql(`insert ignore into oxobject2payment (oxid, oxpaymentid, oxobjectid, oxtype) values ('e2e-mondu-invoice-ch', 'oxmondu_invoice', ${quote(switzerland)}, 'oxcountry')`);
    try {
      await goToOrderStep(page, 'oxmondu_invoice', {
        country: 'Schweiz',
        extra: { oxzip: '8001', oxcity: 'Zürich', oxstreet: 'Bahnhofstrasse', oxstreetnr: '1' },
        onPayment: async (p) => {
          const item = p.locator('#payment_oxmondu_invoice').locator('xpath=ancestor::div[contains(@class,"well")][1]');
          await expect(item.locator('select')).toHaveCount(0);
          await expect(item).not.toContainText(/\d+ Tage/);
          await expect(p.locator('[name="dynvalue[mondu_net_term_oxmondu_invoice]"]')).toHaveCount(0);
        },
      });
    } finally {
      sql(`delete from oxobject2payment where oxid = 'e2e-mondu-invoice-ch'`);
    }
  });
});

// --- admin ---

test('the admin asks before shipping and resetting the shipping of a Mondu order', async ({ page }) => {
  const order = await captureMonduOrder(page);
  await goToOrderStep(page, 'oxmondu_invoice');
  await submitOrder(page);
  await confirmHostedCheckout(page);
  const placed = placedOrder(order.uuid)!;
  const admin = await adminLogin(page);

  const dialogs: string[] = [];
  page.on('dialog', (dialog) => {
    dialogs.push(dialog.message());
    void dialog.dismiss();
  });

  // order overview: "Jetzt versenden"
  await openOrderOverview(page, admin, placed.id);
  // the form sits in a table, the parser moves the button out of it
  await page.locator('input[type="submit"][value*="versenden"]').first().click();
  await page.waitForTimeout(1_000);
  expect(dialogs.pop()).toContain('Rechnung in Mondu erstellt');

  // order main: "Jetzt versenden" and the payment method is locked
  await page.goto(`/admin/index.php?cl=order_main&oxid=${placed.id}&force_admin_sid=${admin.sid}&stoken=${admin.stoken}&shp=1`);
  await expect(page.locator('select[name="setPayment"]')).toBeDisabled();
  await page.locator('#shippNowButton').click();
  await page.waitForTimeout(1_000);
  expect(dialogs.pop()).toContain('Rechnung in Mondu erstellt');

  // dismissed: not shipped, no invoice
  expect(sql(`select oxsenddate from oxorder where oxid = ${quote(placed.id)}`)).toMatch(/^0000-00-00/);
  expect(sql(`select count(*) from oemondu_invoices i join oemondu_orders m on m.oxid = i.mondu_order_id where m.order_uuid = ${quote(order.uuid)}`)).toBe('0');

  // shipped: resetting the shipping date asks as well
  sql(`update oxorder set oxsenddate = now() where oxid = ${quote(placed.id)}`);
  await page.goto(`/admin/index.php?cl=order_main&oxid=${placed.id}&force_admin_sid=${admin.sid}&stoken=${admin.stoken}&shp=1`);
  await page.locator('#resetShippingDateButton').click();
  await page.waitForTimeout(1_000);
  expect(dialogs.pop()).toContain('storniert');
  expect(sql(`select oxsenddate from oxorder where oxid = ${quote(placed.id)}`)).not.toMatch(/^0000-00-00/);
});

test('updating from the previous version: names and texts are replaced, missing methods are added, deactivating works', async ({
  page,
}) => {
  const backup = sql(`select oxid, oxdesc, oxdesc_1, oxlongdesc, oxlongdesc_1 from oxpayments where oxid like 'oxmondu%'`);
  const assignments = sql(
    `select oxobjectid, oxtype from oxobject2payment where oxpaymentid = 'oxmondu_invoice' and oxtype <> 'rdfapayment' order by 1, 2`,
  );
  const groups = sql(`select oxgroupsid from oxobject2group where oxobjectid = 'oxmondu_invoice' order by 1`);

  // state of 1.0.6: old names, the data privacy notice, no Pay Now
  const notice = '<p>Hinweise zur Verarbeitung Ihrer personenbezogenen Daten durch die Mondu GmbH finden Sie <a href="https://www.mondu.ai/de/datenschutzgrundverordnung-kaeufer/">hier</a>.</p>';
  sql(`update oxpayments set oxdesc = 'Mondu | Rechnungskauf - Später per Banküberweisung bezahlen', oxdesc_1 = 'Mondu | Invoice - Pay later by bank transfer', oxlongdesc = ${quote(notice)} where oxid = 'oxmondu_invoice'`);
  sql(`update oxpayments set oxdesc = 'Meine SEPA-Lastschrift', oxlongdesc = ${quote('<p>Zahlbar per Lastschrift.</p>' + notice)} where oxid = 'oxmondu_direct_debit'`);
  sql(`delete from oxobject2payment where oxpaymentid = 'oxmondu_pay_now'`);
  sql(`delete from oxobject2group where oxobjectid = 'oxmondu_pay_now'`);
  sql(`delete from oxpayments where oxid = 'oxmondu_pay_now'`);

  try {
    // deactivate and activate in the admin, as the merchant does after the update
    const admin = await adminLogin(page);
    const moduleMain = `/admin/index.php?cl=module_main&oxid=oemondu&force_admin_sid=${admin.sid}&stoken=${admin.stoken}&shp=1`;
    await page.goto(moduleMain);
    await Promise.all([page.waitForNavigation(), page.locator('#module_deactivate').click()]);
    await expect(page.locator('body')).not.toContainText(/exception|error|fehler/i);
    await expect(page.locator('#module_activate')).toBeVisible();
    await Promise.all([page.waitForNavigation(), page.locator('#module_activate').click()]);
    await expect(page.locator('body')).not.toContainText(/exception|error|fehler/i);
    await expect(page.locator('#module_deactivate')).toBeVisible();

    const invoice = sql(`select oxdesc, oxdesc_1, oxlongdesc from oxpayments where oxid = 'oxmondu_invoice'`).split('\t');
    expect(invoice[0]).toBe('Rechnungskauf');
    expect(invoice[1]).toBe('Invoice');
    expect(invoice[2] ?? '').not.toContain('datenschutzgrundverordnung');
    // a name the merchant chose stays
    expect(sql(`select oxdesc from oxpayments where oxid = 'oxmondu_direct_debit'`)).toBe('Meine SEPA-Lastschrift');
    // the merchant's own description text stays, only the old notice goes
    expect(sql(`select oxlongdesc from oxpayments where oxid = 'oxmondu_direct_debit'`)).toBe('<p>Zahlbar per Lastschrift.</p>');

    expect(sql(`select oxdesc from oxpayments where oxid = 'oxmondu_pay_now'`)).toBe('Echtzeitüberweisung');
    expect(
      sql(`select oxobjectid, oxtype from oxobject2payment where oxpaymentid = 'oxmondu_pay_now' and oxtype <> 'rdfapayment' order by 1, 2`),
    ).toBe(assignments);
    expect(sql(`select oxgroupsid from oxobject2group where oxobjectid = 'oxmondu_pay_now' order by 1`)).toBe(groups);
  } finally {
    for (const line of backup.split('\n')) {
      const [id, desc, desc1, long, long1] = line.split('\t');
      sql(
        `update oxpayments set oxdesc = ${quote(desc)}, oxdesc_1 = ${quote(desc1)}, oxlongdesc = ${quote(long ?? '')}, oxlongdesc_1 = ${quote(long1 ?? '')} where oxid = ${quote(id)}`,
      );
    }
  }
});
