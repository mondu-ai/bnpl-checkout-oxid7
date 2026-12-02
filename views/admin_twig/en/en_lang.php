<?php

$sLangName = 'English';

$aLang = array(
    'charset'                            => 'UTF-8',
    'SHOP_MODULE_GROUP_oemondu_banners'  => 'Module settings',
    'SHOP_MODULE_oemonduApiKey'          => 'API Key',
    'SHOP_MODULE_oemonduSandboxMode'     => 'Sandbox mode',
    'SHOP_MODULE_oemonduErrorLogging'    => 'Activate Mondu logging',
    'SHOP_MODULE_GROUP_oemondu_net_terms' => 'Payment terms',
    'SHOP_MODULE_oemonduNetTermsInvoice' => 'Payment terms Invoice (days)',
    'SHOP_MODULE_oemonduNetTermsDirectDebit' => 'Payment terms SEPA direct debit (days)',
    'SHOP_MODULE_oemonduNetTermsPayNow'  => 'Payment terms Instant Pay (days)',
    'HELP_SHOP_MODULE_oemonduNetTermsInvoice' => 'Comma separated list of payment terms in days the buyer can choose in the checkout, e.g. 30,60. Empty: no payment term is sent and Mondu uses your default term. Only terms available in your Mondu account for the buyer\'s country are shown.',
    'HELP_SHOP_MODULE_oemonduNetTermsDirectDebit' => 'Comma separated list of payment terms in days the buyer can choose in the checkout, e.g. 30,60. Empty: no payment term is sent and Mondu uses your default term. Only terms available in your Mondu account for the buyer\'s country are shown.',
    'HELP_SHOP_MODULE_oemonduNetTermsPayNow' => 'Comma separated list of payment terms in days the buyer can choose in the checkout, e.g. 30,60. Empty: no payment term is sent and Mondu uses your default term. Only terms available in your Mondu account for the buyer\'s country are shown.',


    'INVALID_API_KEY'                    => 'Invalid Mondu API Key..',
    'MONDU_WILL_CREATE_INVOICE'          => 'Shipping this order will create an invoice in the Mondu portal. Do you want to proceed?',
    'MONDU_WILL_CANCEL_INVOICE'          => 'If you cancel shipping, the corresponding invoice will also be cancelled in the Mondu portal. This action can not be reverted. Are you sure you want to proceed?',
    'MONDU_CREATE_INVOICE_ERROR'         => 'This order can not be invoiced by Mondu.',
    'MONDU_CANCEL_INVOICE_ERROR'         => 'The invoice of this order can not be canceled by Mondu.',
    'MONDU_CANCEL_ORDER_ERROR'           => 'This order can not be canceled by Mondu.',
    'MONDU_ADJUST_ORDER_ERROR'           => 'This order can not be adjusted by Mondu.',
    'MONDU_REGISTER_WEBHOOK_ERROR'       => 'Webhook can not be created by Mondu.',
    'MONDU_AMOUNT_MISMATCH'              => 'The Mondu order amount (%s) differs from this order (%s). Mondu will reject an invoice with a higher amount. Please contact Mondu support.',
    'MONDU_WEBHOOKS_REGISTERED'          => 'Mondu webhooks have been registered.',
    'MONDU_WEBHOOKS_ALREADY_REGISTERED'  => 'Mondu webhooks are already registered for this shop.',
    'MONDU_SENDING_PENDING_ORDER_ERROR'  => 'Can\'t ship order: Mondu order state must be confirmed or partially_shipped.',

    'ORDER_OVERVIEW_AUTHORIZED_NET_TERM' => 'Payment term (Mondu)',
    'MONDU_NET_TERM_DAYS'                => '%s days'
);
