<?php

namespace OxidEsales\MonduPayment\Model;

class MonduPayment extends MonduPayment_parent
{
    const MONDU_INVOICE = 'oxmondu_invoice';
    const MONDU_DIRECT_DEBIT = 'oxmondu_direct_debit';
    const MONDU_INSTALLMENT = 'oxmondu_installment';
    const MONDU_INSTALLMENT_BY_INVOICE = 'oxmondu_installment_by_invoice';
    const MONDU_PAY_NOW = 'oxmondu_pay_now';

    /**
     * Mondu payment methods with the names and logos used by all Mondu plugins.
     */
    public const MONDU_PAYMENT_METHODS = [
        self::MONDU_INVOICE => [
            'payment_id' => self::MONDU_INVOICE,
            'mondu_payment_method' => 'invoice',
            'logo' => 'invoice_white_rectangle.png',
            'translations' => [
                'de' => ['name' => 'Rechnungskauf', 'description' => ''],
                'en' => ['name' => 'Invoice', 'description' => ''],
                'nl' => ['name' => 'Factuur', 'description' => ''],
            ],
        ],
        self::MONDU_DIRECT_DEBIT => [
            'payment_id' => self::MONDU_DIRECT_DEBIT,
            'mondu_payment_method' => 'direct_debit',
            'logo' => 'sepa_white_rectangle.png',
            'translations' => [
                'de' => ['name' => 'SEPA-Lastschrift', 'description' => ''],
                'en' => ['name' => 'SEPA direct debit', 'description' => ''],
                'nl' => ['name' => 'SEPA automatische incasso', 'description' => ''],
            ],
        ],
        self::MONDU_INSTALLMENT => [
            'payment_id' => self::MONDU_INSTALLMENT,
            'mondu_payment_method' => 'installment',
            'logo' => 'installments_white_rectangle.png',
            'translations' => [
                'de' => ['name' => 'Ratenkauf (3, 6, 12 Monaten)', 'description' => ''],
                'en' => ['name' => 'Installments (3, 6, 12 months)', 'description' => ''],
                'nl' => ['name' => 'Betaling in termijnen (3, 6, 12 maanden)', 'description' => ''],
            ],
        ],
        self::MONDU_INSTALLMENT_BY_INVOICE => [
            'payment_id' => self::MONDU_INSTALLMENT_BY_INVOICE,
            'mondu_payment_method' => 'installment_by_invoice',
            'logo' => 'installments_white_rectangle.png',
            'translations' => [
                'de' => ['name' => 'Ratenkauf (3, 6, 12 Monaten) per Überweisung', 'description' => ''],
                'en' => ['name' => 'Installments (3, 6, 12 months) via Bank Transfer', 'description' => ''],
                'nl' => ['name' => 'Betaling in termijnen (3, 6, 12 maanden) per overschrijving', 'description' => ''],
            ],
        ],
        self::MONDU_PAY_NOW => [
            'payment_id' => self::MONDU_PAY_NOW,
            'mondu_payment_method' => 'pay_now',
            'logo' => 'instant_pay_white_rectangle.png',
            'translations' => [
                'de' => ['name' => 'Echtzeitüberweisung', 'description' => ''],
                'en' => ['name' => 'Instant Pay', 'description' => ''],
                'nl' => ['name' => 'Instant Pay', 'description' => ''],
            ],
        ],
    ];

    /**
     * Names and the data privacy notice that earlier versions of the module created. On activation the names are
     * replaced by the current ones (a name the merchant changed is kept) and the notice is removed from the
     * description (the merchant's own text in it is kept).
     */
    public const PREVIOUS_DEFAULTS = [
        'names' => [
            'Mondu | Rechnungskauf - Später per Banküberweisung bezahlen',
            'Mondu | Invoice - Pay later by bank transfer',
            'Mondu | Factuur - Aankoop op rekening - nu kopen, later betalen',
            'Mondu | SEPA - Später zahlen per Bankeinzug',
            'Mondu | SEPA - Pay later by direct debit',
            'Mondu | SEPA automatische incasso - nu kopen, later betalen',
            'Mondu | Ratenkauf - Bequem in Raten per Bankeinzug zahlen',
            'Mondu | Split payments - Pay conveniently in instalments by direct debit',
            'Mondu | Gespreid betalen - Betaal gemakkelijk in termijnen via automatische incasso',
        ],
        // the old data privacy notice, recognised by its link
        'description_markers' => [
            'mondu.ai/de/datenschutzgrundverordnung-kaeufer',
            'mondu.ai/nl/information-nach-art-13-datenschutzgrundverordnung-fur-kaufer',
        ],
    ];

    /**
     * Removes the sentence with the old data privacy notice (the text before its link, the link and the full stop)
     * from a payment description.
     */
    public static function removePreviousNotice(string $description): string
    {
        $withoutNotice = $description;
        foreach (self::PREVIOUS_DEFAULTS['description_markers'] as $marker) {
            $withoutNotice = preg_replace(
                '~[^.<>]*<a\\b[^>]*' . preg_quote($marker, '~') . '[^>]*>.*?</a>\\.?~is',
                '',
                $withoutNotice
            );
        }

        if ($withoutNotice === $description) {
            // no notice, the description stays as it is
            return $description;
        }

        // the paragraph the notice was in, when the editor wrapped it
        return trim(preg_replace('~<p>\\s*</p>~i', '', $withoutNotice));
    }

    public static function getMonduPaymentMethodFromPaymentId($paymentId)
    {
        return self::MONDU_PAYMENT_METHODS[$paymentId] ?? null;
    }
}
