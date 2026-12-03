<?php

$sLangName = 'Deutsch';

$aLang = array(
    'charset'                            => 'UTF-8',
    'SHOP_MODULE_GROUP_oemondu_banners'  => 'Moduleinstellungen',
    'SHOP_MODULE_oemonduApiKey'          => 'API Key',
    'SHOP_MODULE_oemonduSandboxMode'     => 'Sandbox Modus',
    'SHOP_MODULE_oemonduErrorLogging'    => 'Mondu Logging aktivieren',
    'SHOP_MODULE_GROUP_oemondu_net_terms' => 'Zahlungsziele',
    'SHOP_MODULE_oemonduNetTermsInvoice' => 'Zahlungsziele Rechnungskauf',
    'SHOP_MODULE_oemonduNetTermsDirectDebit' => 'Zahlungsziele SEPA-Lastschrift',
    'SHOP_MODULE_oemonduNetTermsPayNow'  => 'Zahlungsziele Echtzeitüberweisung',
    'HELP_SHOP_MODULE_oemonduNetTermsInvoice' => 'Zahlungsziele, die der Käufer im Checkout wählen kann (mehrere mit Strg bzw. Cmd). Die Liste enthält die Zahlungsziele Ihres Mondu-Kontos für diese Zahlungsart. Mehrere: der Käufer wählt, eines: jede Bestellung erhält es, keines: Mondu verwendet Ihr Standard-Zahlungsziel. Im Checkout werden nur Zahlungsziele angezeigt, die für das Land des Käufers verfügbar sind. Ohne gültigen API-Schlüssel: kommagetrennte Liste in Tagen, z. B. 30,60.',
    'HELP_SHOP_MODULE_oemonduNetTermsDirectDebit' => 'Zahlungsziele, die der Käufer im Checkout wählen kann (mehrere mit Strg bzw. Cmd). Die Liste enthält die Zahlungsziele Ihres Mondu-Kontos für diese Zahlungsart. Mehrere: der Käufer wählt, eines: jede Bestellung erhält es, keines: Mondu verwendet Ihr Standard-Zahlungsziel. Im Checkout werden nur Zahlungsziele angezeigt, die für das Land des Käufers verfügbar sind. Ohne gültigen API-Schlüssel: kommagetrennte Liste in Tagen, z. B. 30,60.',
    'HELP_SHOP_MODULE_oemonduNetTermsPayNow' => 'Zahlungsziele, die der Käufer im Checkout wählen kann (mehrere mit Strg bzw. Cmd). Die Liste enthält die Zahlungsziele Ihres Mondu-Kontos für diese Zahlungsart. Mehrere: der Käufer wählt, eines: jede Bestellung erhält es, keines: Mondu verwendet Ihr Standard-Zahlungsziel. Im Checkout werden nur Zahlungsziele angezeigt, die für das Land des Käufers verfügbar sind. Ohne gültigen API-Schlüssel: kommagetrennte Liste in Tagen, z. B. 30,60.',


    'INVALID_API_KEY'                    => 'Ungültiger Mondu API Key.',
    'MONDU_WILL_CREATE_INVOICE'          => 'Beim Versand dieser Bestellung wird eine Rechnung in Mondu erstellt. Möchten Sie fortfahren?',
    'MONDU_WILL_CANCEL_INVOICE'          => 'Durch die Stornierung des Versands wird eine Rechnung in Mondu storniert. Diese Aktion kann nicht rückgängig gemacht werden. Sind Sie sicher, dass Sie fortfahren möchten?',
    'MONDU_CREATE_INVOICE_ERROR'         => 'Diese Bestellung kann durch Mondu nicht in Rechnung gestellt werden.',
    'MONDU_CANCEL_INVOICE_ERROR'         => 'Die Rechnung dieser Bestellung kann durch Mondu nicht storniert werden.',
    'MONDU_CANCEL_ORDER_ERROR'           => 'Die Bestellung kann durch Mondu nicht storniert werden.',
    'MONDU_ADJUST_ORDER_ERROR'           => 'Die Bestellung kann durch Mondu nicht angepasst werden.',
    'MONDU_NET_TERMS_NONE_AVAILABLE'     => 'Ihr Mondu-Konto hat für diese Zahlungsart keine Zahlungsziele.',
    'MONDU_PAY_NOW_ADJUST_ERROR'         => 'Bestellungen mit Echtzeitüberweisung sind bereits bezahlt und können nicht geändert werden.',
    'MONDU_REGISTER_WEBHOOK_ERROR'       => 'Webhook kann nicht durch Mondu erstellt werden.',
    'MONDU_AMOUNT_MISMATCH'              => 'Der Betrag der Mondu-Bestellung (%s) weicht von dieser Bestellung (%s) ab. Mondu lehnt eine Rechnung mit einem höheren Betrag ab. Bitte kontaktieren Sie den Mondu Support.',
    'MONDU_WEBHOOKS_REGISTERED'          => 'Mondu-Webhooks wurden registriert.',
    'MONDU_WEBHOOKS_ALREADY_REGISTERED'  => 'Mondu-Webhooks sind für diesen Shop bereits registriert.',
    'MONDU_SENDING_PENDING_ORDER_ERROR'  => 'Bestellung kann nicht versendet werden: Der Status der Mondu-Bestellung muss bestätigt oder teilweise versandt sein.',

    'ORDER_OVERVIEW_AUTHORIZED_NET_TERM' => 'Zahlungsziel (Mondu)',
    'MONDU_NET_TERM_DAYS'                => '%s Tage'
);
