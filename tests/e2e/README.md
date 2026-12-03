# Mondu OXID — E2E

Playwright end-to-end check of the Mondu checkout in the OXID storefront.

## What it asserts

`tests/checkout.spec.ts`:

1. The order confirm step of a Mondu payment loads no widget SDK and renders no widget container.
2. Submitting a Mondu invoice order redirects to the Mondu hosted checkout, and confirming there
   returns the buyer to the OXID thank-you page.
3. A non-Mondu payment (prepayment) places the order without any call to the Mondu checkout controller.
4. A Mondu order with a VAT ID from the checkout goes through.

`tests/amounts.spec.ts` (the Mondu order amount matches the OXID order, the invoice is accepted):

1. Order with shipping costs: Mondu gets the full total, the invoice sent from the OXID admin is accepted.
2. Order with payment fee, voucher and discount: same.
3. Shipping gets cheaper while the buyer is on the hosted checkout: the Mondu order is adjusted.
4. Shipping gets more expensive while the buyer is on the hosted checkout: the Mondu order is adjusted, or
   the OXID order is moved to the problems folder with a warning in the admin.
5. The admin order overview warns when the Mondu order and the OXID order differ.
6. OXID does not place the order after the hosted checkout (the payment method was switched off meanwhile):
   the Mondu order is canceled.

`tests/checkout-update.spec.ts` (1.0.7):

1. The payment page shows the new method names and logos and no data privacy notice.
2. The buyer picks a net term, Mondu authorizes it, the admin order overview shows it.
3. The buyer does not come back from the hosted checkout: the signed `order/authorized` webhook places the order
   and confirms it in Mondu; a second webhook does not place a second order.
4. A webhook topic without a sub-topic is answered with 200.
5. A quantity change of a variant article in the admin adjusts the Mondu order.
6. A canceled order can be deleted.
7. Instant Pay and Installments via bank transfer create a Mondu order.
8. The buyer comes back after the webhook placed the order: the thank-you page, no second order.
9. The webhook places the order with the amounts the buyer confirmed, also when OXID would calculate the
   shipping differently now.
10. The net term settings list the terms of the Mondu account per payment method (`GET /payment_terms`), the
    selection is saved; a single term is shown as text in the checkout; a buyer from Austria only gets the
    terms the account has there (the test assigns Austria to the invoice method for the run).
11. The admin asks before shipping and before resetting the shipping date; the payment method can't be changed.
12. Updating from 1.0.6: deactivating and activating in the admin replaces the old names and the data privacy
    notice, keeps names the merchant changed and adds Instant Pay with the assignments of the invoice method.

`tests/pay-now.spec.ts` (Instant Pay paid with the "Mock Redirect Bank" of the sandbox):

1. The order is placed in the new orders as `PENDING` (Mondu state pending), a late `order/authorized` does not
   change that, `order/confirmed` sets it to `OK`; the articles can not be changed in the admin.
2. The buyer pays in another browser (as from a banking app) and comes back without the shop session: the order
   is neither placed nor canceled by that return, the `order/authorized` webhook places it.

They need the invoice net terms `30,60` in the module settings, `E2E_ADMIN_PASSWORD` and the webhook secret
(`E2E_WEBHOOK_SECRET`, or read from the module configuration in the container `E2E_SHOP_CONTAINER`, default
`shop-oxid7`).

## Preconditions on the target shop

- OXID 7 (Apex theme) with demo data and the Mondu module active, sandbox mode on, a valid sandbox API key.
- The Mondu payment methods and prepayment are assigned to the standard shipping set and to Germany.
- `E2E_PRODUCT_ID` is an active, in-stock article (defaults to a demo-data article of OXID 7.2;
  on OXID 7.6 demo data use `7c82af3a29fb1d0f644316e2da9c68c0`).

`tests/amounts.spec.ts` sets up shipping costs, a payment fee, a discount and a voucher series in the shop
database and restores them afterwards, so it needs:

| Variable | Meaning |
|---|---|
| `E2E_DB_NAME` | shop database |
| `E2E_DB_CONTAINER` | MariaDB docker container (default `db`) |
| `E2E_DB_PASSWORD_FILE` | root password file inside that container (default `/run/secrets/db_root_password`) |
| `E2E_MONDU_API_KEY` | the sandbox API key configured in the shop |
| `E2E_ADMIN_USER` / `E2E_ADMIN_PASSWORD` | OXID admin login (user default `admin@example.com`) |

Without them the amounts tests are skipped. They continue the OXID order numbers from the current time,
because the invoice number must be unique per Mondu merchant and a sandbox merchant is often shared.

## Run

```bash
npm install
npx playwright install chromium
E2E_BASE_URL=http://localhost:18007 npx playwright test
```
