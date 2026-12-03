<?php

namespace OxidEsales\MonduPayment\Core;

use OxidEsales\Eshop\Core\Registry;
use OxidEsales\EshopCommunity\Core\Di\ContainerFacade;
use OxidEsales\MonduPayment\Core\Http\MonduClient;
use OxidEsales\MonduPayment\Settings\Service\ModuleSettingsServiceInterface;

/**
 * Net terms (days until the invoice is due) the buyer can choose in the checkout.
 *
 * The merchant enables terms per payment method in the module settings, chosen from the terms of the Mondu account
 * for the method (GET /payment_terms). The list is narrowed to the terms Mondu has for the method and the buyer's
 * country. With several terms the buyer picks one; a single term is shown as text.
 */
class NetTerms
{
    /** Module setting with the enabled terms, per Mondu payment method that accepts a net term. */
    public const SETTINGS = [
        'invoice' => 'oemonduNetTermsInvoice',
        'direct_debit' => 'oemonduNetTermsDirectDebit',
        'pay_now' => 'oemonduNetTermsPayNow',
    ];

    /** Field of the payment form and key in the session dynvalues, followed by the payment id. */
    public const FORM_FIELD_PREFIX = 'mondu_net_term_';

    /** Longest term accepted from the setting, in days. */
    protected const MAX_TERM = 365;

    protected const SESSION_ACCOUNT_TERMS = 'mondu_account_net_terms';
    protected const ACCOUNT_TERMS_MAX_AGE = 300;

    /**
     * Terms the buyer can choose for the payment method, ascending. Empty: no term is sent, Mondu uses the
     * default term of the merchant.
     *
     * @return int[]
     */
    public function getAvailableTerms(string $monduMethod, ?string $countryCode): array
    {
        $configured = $this->getConfiguredTerms($monduMethod);
        if (!$configured || !$countryCode) {
            return $configured;
        }

        $accountTerms = $this->getAccountTerms($monduMethod);
        if ($accountTerms === null) {
            // Mondu did not answer: the merchant setting decides
            return $configured;
        }

        // no terms for the country: no term is sent, Mondu would refuse any other
        return array_values(array_intersect($configured, $accountTerms[$countryCode] ?? []));
    }

    /**
     * Term for the order: the buyer's choice when it is available, otherwise the first available one.
     */
    public function pickTerm(string $monduMethod, ?string $countryCode, $requested): ?int
    {
        $terms = $this->getAvailableTerms($monduMethod, $countryCode);
        if (!$terms) {
            return null;
        }

        $requested = is_numeric($requested) ? (int) $requested : null;

        return in_array($requested, $terms, true) ? $requested : $terms[0];
    }

    /**
     * Term the buyer chose for the payment method on the payment page, from the session.
     */
    public function getRequestedTerm(string $paymentId)
    {
        $dynValues = Registry::getSession()->getVariable('dynvalue');

        return is_array($dynValues) ? ($dynValues[self::FORM_FIELD_PREFIX . $paymentId] ?? null) : null;
    }

    /**
     * @return int[]
     */
    public function getConfiguredTerms(string $monduMethod): array
    {
        $setting = self::SETTINGS[$monduMethod] ?? null;
        if (!$setting) {
            return [];
        }

        $raw = ContainerFacade::get(ModuleSettingsServiceInterface::class)->getNetTerms($setting);

        $terms = array_map('intval', preg_split('/[^0-9]+/', $raw, -1, PREG_SPLIT_NO_EMPTY));
        $terms = array_values(array_unique(array_filter($terms, fn (int $term) => $term > 0 && $term <= self::MAX_TERM)));
        sort($terms);

        return $terms;
    }

    /**
     * Terms the merchant account has for the payment method in any country, ascending, for the module settings.
     * Null when Mondu does not answer (no or a wrong API key).
     *
     * @return int[]|null
     */
    public function getAccountTermOptions(string $monduMethod): ?array
    {
        $accountTerms = $this->getAccountTerms($monduMethod, false);
        if ($accountTerms === null) {
            return null;
        }

        $terms = $accountTerms ? array_values(array_unique(array_merge(...array_values($accountTerms)))) : [];
        sort($terms);

        return $terms;
    }

    /**
     * Terms of the merchant account for the payment method per country, cached in the session for a few minutes.
     *
     * @return array<string, int[]>|null
     */
    protected function getAccountTerms(string $monduMethod, bool $useCache = true): ?array
    {
        $session = Registry::getSession();
        $cacheKey = self::SESSION_ACCOUNT_TERMS . '_' . $monduMethod;
        $cached = $useCache ? $session->getVariable($cacheKey) : null;
        if (is_array($cached) && ($cached['time'] ?? 0) > time() - self::ACCOUNT_TERMS_MAX_AGE) {
            return $cached['terms'];
        }

        $rows = oxNew(MonduClient::class)->getPaymentTerms($monduMethod);
        $terms = null;
        if ($rows !== null) {
            $terms = [];
            foreach ($rows as $row) {
                if (isset($row['country_code'], $row['net_term'])) {
                    $terms[$row['country_code']][] = (int) $row['net_term'];
                }
            }
            $terms = array_map(fn ($list) => array_values(array_unique($list)), $terms);
        }

        if ($useCache) {
            $session->setVariable($cacheKey, ['time' => time(), 'terms' => $terms]);
        }

        return $terms;
    }
}
