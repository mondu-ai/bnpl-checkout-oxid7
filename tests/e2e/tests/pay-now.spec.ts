import { test, expect } from '@playwright/test';
import {
  adminLogin,
  captureMonduOrder,
  dbConfigured,
  getMonduOrder,
  goToOrderStep,
  makeShippingRulesUnambiguous,
  monduApiKey,
  payWithMockBank,
  placedOrder,
  quote,
  sendWebhook,
  sql,
  submitOrder,
} from './helpers';

/**
 * Pay Now (Echtzeitüberweisung) paid through open banking with the mock bank of the Mondu sandbox.
 *
 * After the payment Mondu confirms the order as "pending" (the transfer is on its way) and sends order/authorized,
 * often before the buyer is back in the shop. Needs E2E_DB_NAME, E2E_MONDU_API_KEY and E2E_ADMIN_PASSWORD; the
 * webhook test reads the module's webhook secret (E2E_WEBHOOK_SECRET or the shop container).
 */

test.use({ video: 'on' });
test.skip(!dbConfigured || !monduApiKey, 'needs E2E_DB_NAME and E2E_MONDU_API_KEY');

let restoreShippingRules = () => {};
test.beforeAll(() => {
  restoreShippingRules = makeShippingRulesUnambiguous();
});
test.afterAll(() => restoreShippingRules());

test('Pay Now order: the buyer pays with the bank, the order is in the new orders and can not be changed', async ({ page }) => {
  const order = await captureMonduOrder(page);
  await goToOrderStep(page, 'oxmondu_pay_now');
  await submitOrder(page);
  await payWithMockBank(page);
  await page.waitForURL(/cl=thankyou/, { timeout: 90_000 });

  const placed = placedOrder(order.uuid);
  expect(placed, 'OXID order').toBeTruthy();
  // the transfer is on its way: the order is pending, but not a problem order the merchant would not see
  expect(placed!.folder).toBe('ORDERFOLDER_NEW');
  expect(placed!.transStatus).toBe('PENDING');
  expect(sql(`select order_state from oemondu_orders where order_uuid = ${quote(order.uuid)}`)).toBe('pending');

  const monduOrder = await getMonduOrder(page.request, order.uuid);
  expect(monduOrder.payment_method).toBe('pay_now');
  expect(monduOrder.state).toBe('pending');
  expect(monduOrder.external_reference_id).toBe(placed!.number);

  // order/authorized arriving late does not mark the pending order as paid
  expect((await sendWebhook(page, { topic: 'order/authorized', order_uuid: order.uuid, order_state: 'authorized' })).status()).toBe(200);
  expect(placedOrder(order.uuid)!.transStatus).toBe('PENDING');
  expect(sql(`select order_state from oemondu_orders where order_uuid = ${quote(order.uuid)}`)).toBe('pending');

  // the money arrived
  expect((await sendWebhook(page, { topic: 'order/confirmed', order_uuid: order.uuid, order_state: 'confirmed' })).status()).toBe(200);
  expect(placedOrder(order.uuid)!.transStatus).toBe('OK');

  // the buyer has paid: the articles can not be changed in the admin
  const before = (await getMonduOrder(page.request, order.uuid)).real_price_cents;
  const orderArticleId = sql(`select oxid from oxorderarticles where oxorderid = ${quote(placed!.id)} limit 1`);
  const amountBefore = sql(`select oxamount from oxorderarticles where oxid = ${quote(orderArticleId)}`);
  const totalBefore = sql(`select oxtotalordersum from oxorder where oxid = ${quote(placed!.id)}`);

  const admin = await adminLogin(page);
  await page.goto(`/admin/index.php?cl=order_article&oxid=${placed!.id}&force_admin_sid=${admin.sid}&stoken=${admin.stoken}&shp=1`);
  await page.fill(`input[name="aOrderArticles[${orderArticleId}][oxamount]"]`, '3');
  await Promise.all([
    page.waitForNavigation(),
    page.evaluate(() => {
      const form = document.getElementById('search') as HTMLFormElement;
      (form.querySelector('input[name="fnc"]') as HTMLInputElement).value = 'updateOrder';
      form.submit();
    }),
  ]);

  await expect(page.locator('body')).toContainText('Echtzeitüberweisung sind bereits bezahlt');
  expect(sql(`select oxamount from oxorderarticles where oxid = ${quote(orderArticleId)}`)).toBe(amountBefore);
  expect(sql(`select oxtotalordersum from oxorder where oxid = ${quote(placed!.id)}`)).toBe(totalBefore);
  expect((await getMonduOrder(page.request, order.uuid)).real_price_cents).toBe(before);
});

test('Pay Now order: the buyer pays in the banking app and comes back in another browser, the webhook places the order', async ({
  page,
  browser,
}) => {
  const order = await captureMonduOrder(page);
  await goToOrderStep(page, 'oxmondu_pay_now');
  await submitOrder(page);
  await page.waitForURL('**mondu.ai/**', { timeout: 60_000 });
  const hostedCheckoutUrl = page.url();
  await page.goto('about:blank');

  // the payment is made in another browser without the shop session (e.g. the banking app opens the default
  // browser), so the return to the shop does not place the order
  const other = await browser.newContext();
  const otherPage = await other.newPage();
  let returnUrl = '';
  otherPage.on('request', (request) => {
    if (request.url().includes('fnc=execute')) returnUrl ||= request.url();
  });
  await otherPage.goto(hostedCheckoutUrl);
  await payWithMockBank(otherPage);
  await expect.poll(() => returnUrl, { timeout: 60_000 }).not.toBe('');
  await otherPage.waitForLoadState('networkidle');
  await other.close();

  // the return without the shop session neither places nor cancels the order
  expect(placedOrder(order.uuid)).toBeNull();
  expect((await getMonduOrder(page.request, order.uuid)).state).toBe('authorized');

  const response = await sendWebhook(page, { topic: 'order/authorized', order_uuid: order.uuid, order_state: 'authorized' });
  expect(response.status(), await response.text()).toBe(200);

  const placed = placedOrder(order.uuid);
  expect(placed, 'OXID order placed from the webhook').toBeTruthy();
  expect(placed!.folder).toBe('ORDERFOLDER_NEW');
  expect(placed!.transStatus).toBe('PENDING');
  const monduOrder = await getMonduOrder(page.request, order.uuid);
  expect(monduOrder.state).toBe('pending');
  expect(monduOrder.external_reference_id).toBe(placed!.number);

  // the buyer comes back in the shop session after all: thank-you page, no second order
  await page.goto(returnUrl);
  await expect(page).toHaveURL(/cl=thankyou/);
  await expect(page.locator('body')).toContainText(placed!.number);
  expect(sql(`select count(*) from oemondu_orders where order_uuid = ${quote(order.uuid)}`)).toBe('1');
});
