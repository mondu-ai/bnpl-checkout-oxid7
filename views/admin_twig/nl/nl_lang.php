<?php

$sLangName = 'Dutch';

$aLang = array(
    'charset'                            => 'UTF-8',
    'SHOP_MODULE_GROUP_oemondu_banners'  => 'Module-instellingen',
    'SHOP_MODULE_oemonduApiKey'          => 'API Key',
    'SHOP_MODULE_oemonduSandboxMode'     => 'Sandbox mode',
    'SHOP_MODULE_oemonduErrorLogging'    => 'Activeer Mondu logging',
    'SHOP_MODULE_GROUP_oemondu_net_terms' => 'Betalingstermijnen',
    'SHOP_MODULE_oemonduNetTermsInvoice' => 'Betalingstermijnen Factuur (dagen)',
    'SHOP_MODULE_oemonduNetTermsDirectDebit' => 'Betalingstermijnen SEPA automatische incasso (dagen)',
    'SHOP_MODULE_oemonduNetTermsPayNow'  => 'Betalingstermijnen Instant Pay (dagen)',
    'HELP_SHOP_MODULE_oemonduNetTermsInvoice' => 'Door komma\'s gescheiden lijst van betalingstermijnen in dagen die de koper in de checkout kan kiezen, bijv. 30,60. Leeg: er wordt geen termijn meegestuurd en Mondu gebruikt uw standaardtermijn. Alleen termijnen die in uw Mondu-account voor het land van de koper beschikbaar zijn, worden getoond.',
    'HELP_SHOP_MODULE_oemonduNetTermsDirectDebit' => 'Door komma\'s gescheiden lijst van betalingstermijnen in dagen die de koper in de checkout kan kiezen, bijv. 30,60. Leeg: er wordt geen termijn meegestuurd en Mondu gebruikt uw standaardtermijn. Alleen termijnen die in uw Mondu-account voor het land van de koper beschikbaar zijn, worden getoond.',
    'HELP_SHOP_MODULE_oemonduNetTermsPayNow' => 'Door komma\'s gescheiden lijst van betalingstermijnen in dagen die de koper in de checkout kan kiezen, bijv. 30,60. Leeg: er wordt geen termijn meegestuurd en Mondu gebruikt uw standaardtermijn. Alleen termijnen die in uw Mondu-account voor het land van de koper beschikbaar zijn, worden getoond.',


    'INVALID_API_KEY'                    => 'Ongeldige Mondu API Key.',
    'MONDU_WILL_CREATE_INVOICE'          => 'Als deze bestelling wordt verzonden, zal er een factuur aangemaakt worden in het Mondu-portal. Wil je doorgaan?',
    'MONDU_WILL_CANCEL_INVOICE'          => 'Als je de verzending van de bestelling annuleert, zal tevens de factuur in het Mondu-portal geannuleerd worden. Deze actie kan je niet terugdraaien. Weet je zeker dat je verder wilt gaan?',
    'MONDU_CREATE_INVOICE_ERROR'         => 'Deze bestelling kan niet door Mondu worden gefactureerd.',
    'MONDU_CANCEL_INVOICE_ERROR'         => 'De factuur van deze bestelling kan niet door Mondu worden geannuleerd.',
    'MONDU_CANCEL_ORDER_ERROR'           => 'Deze bestelling kan niet door Mondu worden geannuleerd.',
    'MONDU_ADJUST_ORDER_ERROR'           => 'Deze bestelling kan niet worden aangepast door Mondu.',
    'MONDU_REGISTER_WEBHOOK_ERROR'       => 'Webhook kan niet door Mondu worden aangemaakt.',
    'MONDU_AMOUNT_MISMATCH'              => 'Het bedrag van de Mondu-bestelling (%s) wijkt af van deze bestelling (%s). Mondu weigert een factuur met een hoger bedrag. Neem contact op met de Mondu support.',
    'MONDU_WEBHOOKS_REGISTERED'          => 'Mondu-webhooks zijn geregistreerd.',
    'MONDU_WEBHOOKS_ALREADY_REGISTERED'  => 'Mondu-webhooks zijn al geregistreerd voor deze shop.',
    'MONDU_SENDING_PENDING_ORDER_ERROR'  => 'Kan bestelling niet verzenden: Mondu-bestellingsstatus moet worden bevestigd of gedeeltelijk worden verzonden.',

    'ORDER_OVERVIEW_AUTHORIZED_NET_TERM' => 'Betalingstermijn (Mondu)',
    'MONDU_NET_TERM_DAYS'                => '%s dagen'
);
