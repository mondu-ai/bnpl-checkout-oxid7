# OXID eShop module for Mondu Payment

### Installation

Run in the root directory of the shop:

```
composer require mondu/bnpl-checkout-oxid7
```

Composer installs the module and its configuration, no separate install command is needed.

### Update

Run in the root directory of the shop:

```
composer update mondu/bnpl-checkout-oxid7
```

Then deactivate and activate the Mondu module once (_Admin Dashboard -> Extensions -> Modules -> Mondu_). Activation adds new payment methods and database tables and updates the payment names of earlier versions, the module settings stay.

### Module configuration

1. After successful installation, Mondu BNPL module should be visible in admin dashboard (_Admin Dashboard -> Extensions -> Modules_)
2. Navigate to Mondu module
3. In module overview tab, activate Mondu module.

    > NOTE: Page in shop `page/checkout/order.tpl` should have smarty block `checkout_order_btn_confirm_bottom` that wraps up submission form with id `orderConfirmAgbBottom`. Module uses this block to hook into the `orderConfirmAgbBottom` form submit event: it creates the order on Mondu side and redirects the buyer to the Mondu hosted checkout.

    > NOTE: On module activation, the Mondu payment methods are added and activated: Invoice, SEPA direct debit, Installments, Installments via bank transfer and Instant Pay. A method added by a module update gets the countries, shipping methods and user groups of the Invoice method. Payment method names from earlier module versions are updated to the current names and their data privacy notice is removed from the description, names and texts you changed stay as they are.

4. Navigate to Mondu module settings page (_Extensions -> Modules -> Mondu -> Settings tab_)

```
    1. Enter API key provided by Mondu
    2. Check 'Sandbox mode' checkbox for testing in sandbox environment
    3. Activate Mondu logging (if you want to allow logging of all errors to oemondu.log file, located inside your log directory)
```

    In the _Payment terms_ group you select, per payment method, the payment terms the buyer can choose in the checkout. The lists show the terms your Mondu account has for the method (they appear once a valid API key is saved; without one the setting is a comma separated list in days, e.g. `30,60`). With several terms the buyer picks one, a single term is shown as text. The checkout only offers the terms your Mondu account has for the buyer's country. None selected, or none of them available for the country: no term is sent and Mondu uses your default term.

5. Save settings

    > NOTE: In case any issues happen during module configuration, a proper error message will be shown.

    > NOTE: When a new API key is saved, the module registers the Mondu webhooks for the shop address the admin is opened on (`<shop address>?cl=oemonduwebhooks`). Open the admin on the shop's public domain when you save the key. Webhooks that already exist for exactly this address are not registered again. A webhook on another variant of the address (http instead of https, with or without `www.`) does not count, the module registers the exact address.

6. Assign desired countries to Mondu Payment methods (_Admin Dashboard -> Shop Settings -> Payment Methods -> `<desired Mondu payment method>` -> Country -> Assign Countries_)

> NOTE: In case no country is assigned to payment method, it will not be visible in checkout flow

7. Assign desired payment methods to Shop shipping methods (_Admin Dashboard -> Shop Settings -> Shipping Methods -> `<desired shipping method>` -> Payment -> Assign Payment Methods_)

> NOTE: In case payment method is not assigned to any shipping method, it will not be visible in checkout flow

### Orders the buyer did not come back for

The OXID order is placed when the buyer comes back from the Mondu hosted checkout. If the buyer closes the tab after authorizing the payment, or comes back in another browser (e.g. from a banking app), the `order/authorized` webhook places the order from the stored basket, with the amounts the buyer confirmed, and confirms it in Mondu. The webhooks must be registered (see step 5).

### Instant Pay orders

After an Instant Pay payment Mondu confirms the order as pending until the transfer has arrived: the OXID order is in the new orders with the status `PENDING` and can be shipped once the `order/confirmed` webhook has set it to `OK`. Instant Pay orders are paid already, their articles and amounts can not be changed in the admin.
