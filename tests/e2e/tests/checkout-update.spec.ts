import { createHmac } from 'node:crypto';
import { execFileSync } from 'node:child_process';
import { test, expect, Page, Route } from '@playwright/test';
import {
  adminLogin,
  captureMonduOrder,
  confirmHostedCheckout,
  dbConfigured,
  getMonduOrder,
  goToOrderStep,
  makeShippingRulesUnambiguous,
  monduApiKey,
  openOrderOverview,
  quote,
  sql,
  submitOrder,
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

function webhookSecret(): string {
  if (process.env.E2E_WEBHOOK_SECRET) return process.env.E2E_WEBHOOK_SECRET;
  const container = process.env.E2E_SHOP_CONTAINER ?? 'shop-oxid7';
  const yaml = execFileSync('docker', [
    'exec', container, 'sh', '-c', 'cat /var/www/html/var/configuration/shops/1/modules/oemondu.yaml',
  ]).toString();
  const match = yaml.match(/oemonduWebhookSecret:[\s\S]*?value:\s*'?([^'\n]+)'?/);
  return match ? match[1].trim() : '';
}

async function sendWebhook(page: Page, payload: Record<string, unknown>) {
  const body = JSON.stringify(payload);
  const signature = createHmac('sha256', webhookSecret()).update(body).digest('hex');
  return page.request.post('/index.php?cl=oemonduwebhooks', {
    data: body,
    headers: { 'Content-Type': 'application/json', 'X-Mondu-Signature': signature },
  });
}

function placedOrder(uuid: string): { id: string; number: string } | null {
  const row = sql(
    `select o.oxid, o.oxordernr from oemondu_orders m join oxorder o on o.oxid = m.oxid_order_id where m.order_uuid = ${quote(uuid)}`,
  );
  if (!row) return null;
  const [id, number] = row.split('\t');
  return { id, number };
}

async function waitForMonduState(page: Page, uuid: string, states: string[]) {
  await expect
    .poll(async () => (await getMonduOrder(page.request, uuid)).state, { timeout: 60_000, intervals: [2_000] })
    .toMatch(new RegExp(`^(${states.join('|')})$`));
}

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
  const shopHost = new URL(process.env.E2E_BASE_URL ?? 'http://localhost:18007').host;

  // the buyer "closes the tab": the way back to the shop after the hosted checkout is cut
  let returnBlocked = false;
  const blockReturn = async (route: Route) => {
    const request = route.request();
    if (request.url().includes('fnc=execute') && request.url().includes(shopHost)) {
      returnBlocked = true;
      return route.fulfill({ status: 200, contentType: 'text/html', body: '<html><body>tab closed</body></html>' });
    }
    if (request.isNavigationRequest() && request.url().includes('mondu.ai')) {
      // Mondu sends the buyer back with a redirect, which page.route() does not see on its own
      const response = await route.fetch({ maxRedirects: 0 });
      const location = response.headers()['location'] ?? '';
      if (response.status() >= 300 && response.status() < 400 && location.includes(shopHost)) {
        returnBlocked = true;
        return route.fulfill({ status: 200, contentType: 'text/html', body: '<html><body>tab closed</body></html>' });
      }
      return route.fulfill({ response });
    }
    return route.fallback();
  };
  await page.route('**/*', blockReturn);

  await goToOrderStep(page, 'oxmondu_invoice');
  await submitOrder(page);
  await page.waitForURL('**mondu.ai/**', { timeout: 60_000 });

  const confirmButton = page.getByRole('button', { name: /zahlen mit|pay with|bestätigen|confirm|submit/i }).first();
  await confirmButton.waitFor({ state: 'visible', timeout: 30_000 });
  await confirmButton.click({ force: true });

  await waitForMonduState(page, order.uuid, ['authorized']);
  await expect.poll(() => returnBlocked, { timeout: 30_000 }).toBe(true);
  expect(placedOrder(order.uuid), 'no OXID order before the webhook').toBeNull();
  await page.unroute('**/*', blockReturn);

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
