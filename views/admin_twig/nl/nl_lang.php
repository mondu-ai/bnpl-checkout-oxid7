<?php

$sLangName = 'Dutch';

$aLang = array(
    'charset'                            => 'UTF-8',
    'SHOP_MODULE_GROUP_oemondu_banners'  => 'Module-instellingen',
    'SHOP_MODULE_oemonduApiKey'          => 'API Key',
    'SHOP_MODULE_oemonduSandboxMode'     => 'Sandbox mode',
    'SHOP_MODULE_oemonduErrorLogging'    => 'Activeer Mondu logging',
    'SHOP_MODULE_GROUP_oemondu_net_terms' => 'Betalingstermijnen',
    'SHOP_MODULE_oemonduNetTermsInvoice' => 'Betalingstermijnen Factuur',
    'SHOP_MODULE_oemonduNetTermsDirectDebit' => 'Betalingstermijnen SEPA automatische incasso',
    'SHOP_MODULE_oemonduNetTermsPayNow'  => 'Betalingstermijnen Instant Pay',
    'HELP_SHOP_MODULE_oemonduNetTermsInvoice' => 'Betalingstermijnen die de koper in de checkout kan kiezen (meerdere met Ctrl of Cmd). De lijst bevat de termijnen van uw Mondu-account voor deze betaalmethode. Meerdere: de koper kiest, één: elke bestelling krijgt deze, geen: Mondu gebruikt uw standaardtermijn. In de checkout worden alleen termijnen getoond die voor het land van de koper beschikbaar zijn. Zonder geldige API-sleutel: door komma\'s gescheiden lijst in dagen, bijv. 30,60.',
    'HELP_SHOP_MODULE_oemonduNetTermsDirectDebit' => 'Betalingstermijnen die de koper in de checkout kan kiezen (meerdere met Ctrl of Cmd). De lijst bevat de termijnen van uw Mondu-account voor deze betaalmethode. Meerdere: de koper kiest, één: elke bestelling krijgt deze, geen: Mondu gebruikt uw standaardtermijn. In de checkout worden alleen termijnen getoond die voor het land van de koper beschikbaar zijn. Zonder geldige API-sleutel: door komma\'s gescheiden lijst in dagen, bijv. 30,60.',
    'HELP_SHOP_MODULE_oemonduNetTermsPayNow' => 'Betalingstermijnen die de koper in de checkout kan kiezen (meerdere met Ctrl of Cmd). De lijst bevat de termijnen van uw Mondu-account voor deze betaalmethode. Meerdere: de koper kiest, één: elke bestelling krijgt deze, geen: Mondu gebruikt uw standaardtermijn. In de checkout worden alleen termijnen getoond die voor het land van de koper beschikbaar zijn. Zonder geldige API-sleutel: door komma\'s gescheiden lijst in dagen, bijv. 30,60.',


    'INVALID_API_KEY'                    => 'Ongeldige Mondu API Key.',
    'MONDU_WILL_CREATE_INVOICE'          => 'Als deze bestelling wordt verzonden, zal er een factuur aangemaakt worden in het Mondu-portal. Wil je doorgaan?',
    'MONDU_WILL_CANCEL_INVOICE'          => 'Als je de verzending van de bestelling annuleert, zal tevens de factuur in het Mondu-portal geannuleerd worden. Deze actie kan je niet terugdraaien. Weet je zeker dat je verder wilt gaan?',
    'MONDU_CREATE_INVOICE_ERROR'         => 'Deze bestelling kan niet door Mondu worden gefactureerd.',
    'MONDU_CANCEL_INVOICE_ERROR'         => 'De factuur van deze bestelling kan niet door Mondu worden geannuleerd.',
    'MONDU_CANCEL_ORDER_ERROR'           => 'Deze bestelling kan niet door Mondu worden geannuleerd.',
    'MONDU_ADJUST_ORDER_ERROR'           => 'Deze bestelling kan niet worden aangepast door Mondu.',
    'MONDU_NET_TERMS_NONE_AVAILABLE'     => 'Uw Mondu-account heeft geen betalingstermijnen voor deze betaalmethode.',
    'MONDU_PAY_NOW_ADJUST_ERROR'         => 'Instant Pay-bestellingen zijn al betaald en kunnen niet worden gewijzigd.',
    'MONDU_REGISTER_WEBHOOK_ERROR'       => 'Webhook kan niet door Mondu worden aangemaakt.',
    'MONDU_AMOUNT_MISMATCH'              => 'Het bedrag van de Mondu-bestelling (%s) wijkt af van deze bestelling (%s). Mondu weigert een factuur met een hoger bedrag. Neem contact op met de Mondu support.',
    'MONDU_WEBHOOKS_REGISTERED'          => 'Mondu-webhooks zijn geregistreerd.',
    'MONDU_WEBHOOKS_ALREADY_REGISTERED'  => 'Mondu-webhooks zijn al geregistreerd voor deze shop.',
    'MONDU_SENDING_PENDING_ORDER_ERROR'  => 'Kan bestelling niet verzenden: Mondu-bestellingsstatus moet worden bevestigd of gedeeltelijk worden verzonden.',

    'ORDER_OVERVIEW_AUTHORIZED_NET_TERM' => 'Betalingstermijn (Mondu)',
    'MONDU_NET_TERM_DAYS'                => '%s dagen'
);
