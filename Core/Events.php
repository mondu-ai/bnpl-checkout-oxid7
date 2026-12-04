<?php

namespace OxidEsales\MonduPayment\Core;

use OxidEsales\Eshop\Core\Field;
use OxidEsales\Eshop\Core\Registry;
use OxidEsales\Eshop\Core\DatabaseProvider;
use OxidEsales\Eshop\Application\Model\Payment;
use OxidEsales\MonduPayment\Core\PendingCheckout;
use OxidEsales\MonduPayment\Model\MonduPayment;

class Events
{
    protected static function createMonduOrdersTable()
    {
        $query = "CREATE TABLE IF NOT EXISTS `oemondu_orders` (
            `OXID` CHAR(32) CHARACTER SET latin1 COLLATE latin1_general_ci NOT NULL DEFAULT '',
            `OXID_ORDER_ID` CHAR(32) CHARACTER SET latin1 COLLATE latin1_general_ci NOT NULL,
            `ORDER_UUID` VARCHAR(36) NOT NULL,
            `ORDER_STATE` VARCHAR(20) NOT NULL,
            `AUTHORIZED_NET_TERM` INT,
            `CREATED_AT` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `UPDATED_AT` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`OXID`),
            FOREIGN KEY (`OXID_ORDER_ID`) REFERENCES `oxorder` (`OXID`) ON UPDATE CASCADE ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;";

        DatabaseProvider::getDb()->execute($query);
    }

    protected static function createMonduInvoicesTable()
    {
        $query = "CREATE TABLE IF NOT EXISTS `oemondu_invoices` (
            `OXID` CHAR(32) CHARACTER SET latin1 COLLATE latin1_general_ci NOT NULL DEFAULT '',
            `INVOICE_ID` CHAR(32) CHARACTER SET latin1 COLLATE latin1_general_ci NOT NULL,
            `INVOICE_UUID` VARCHAR(36) NOT NULL,
            `MONDU_ORDER_ID` CHAR(32) CHARACTER SET latin1 COLLATE latin1_general_ci NOT NULL DEFAULT '',
            `INVOICE_STATE` VARCHAR(20) NOT NULL,
            `CREATED_AT` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `UPDATED_AT` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`OXID`),
            FOREIGN KEY (`MONDU_ORDER_ID`) REFERENCES `oemondu_orders` (`OXID`) ON UPDATE CASCADE ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;";

        DatabaseProvider::getDb()->execute($query);
    }

    protected static function addPaymentMethods()
    {
        $language = Registry::getLang();
        $languages = $language->getLanguageIds();

        foreach (MonduPayment::MONDU_PAYMENT_METHODS as $paymentMethod) {
            $payment = oxNew(Payment::class);
            if ($payment->load($paymentMethod['payment_id'])) {
                continue;
            }

            $payment->setId($paymentMethod['payment_id']);
            $payment->oxpayments__oxactive = new Field(1);
            $payment->oxpayments__oxaddsum = new Field(0);
            $payment->oxpayments__oxaddsumtype = new Field('abs');
            $payment->oxpayments__oxfromboni = new Field(0);
            $payment->oxpayments__oxfromamount = new Field(0);
            $payment->oxpayments__oxtoamount = new Field(10000);

            foreach ($paymentMethod['translations'] as $languageAbbreviation => $translation) {
                $languageId = array_search($languageAbbreviation, $languages);
                if ($languageId !== false) {
                    $payment->setLanguage($languageId);
                    $payment->oxpayments__oxdesc = new Field($translation['name']);
                    $payment->oxpayments__oxlongdesc = new Field($translation['description']);
                    $payment->save();
                }
            }

            $payment->save();
            self::copyPaymentAssignments(MonduPayment::MONDU_INVOICE, $paymentMethod['payment_id']);
        }
    }

    /**
     * A method added by a module update gets the shipping methods, countries and user groups of the invoice
     * method, so that it shows in the checkout without extra setup.
     */
    protected static function copyPaymentAssignments(string $fromPaymentId, string $toPaymentId): void
    {
        if ($fromPaymentId === $toPaymentId) {
            return;
        }

        $db = DatabaseProvider::getDb();
        $db->execute(
            "INSERT IGNORE INTO `oxobject2payment` (`OXID`, `OXPAYMENTID`, `OXOBJECTID`, `OXTYPE`)
             SELECT MD5(CONCAT(?, `OXOBJECTID`, `OXTYPE`)), ?, `OXOBJECTID`, `OXTYPE`
             FROM `oxobject2payment` WHERE `OXPAYMENTID` = ? AND `OXTYPE` <> 'rdfapayment'",
            [$toPaymentId, $toPaymentId, $fromPaymentId]
        );
        $db->execute(
            "INSERT IGNORE INTO `oxobject2group` (`OXID`, `OXSHOPID`, `OXOBJECTID`, `OXGROUPSID`)
             SELECT MD5(CONCAT(?, `OXGROUPSID`)), `OXSHOPID`, ?, `OXGROUPSID`
             FROM `oxobject2group` WHERE `OXOBJECTID` = ?",
            [$toPaymentId, $toPaymentId, $fromPaymentId]
        );
    }

    /**
     * Replaces the payment names of earlier module versions with the current names and removes their data privacy
     * notice from the description. Names the merchant changed and the merchant's own description text stay.
     */
    protected static function updatePaymentTexts()
    {
        $languages = Registry::getLang()->getLanguageIds();

        foreach (MonduPayment::MONDU_PAYMENT_METHODS as $paymentMethod) {
            foreach ($paymentMethod['translations'] as $languageAbbreviation => $translation) {
                $languageId = array_search($languageAbbreviation, $languages);
                if ($languageId === false) {
                    continue;
                }

                $payment = oxNew(Payment::class);
                $payment->setLanguage($languageId);
                if (!$payment->load($paymentMethod['payment_id'])) {
                    continue;
                }

                $changed = false;
                if (in_array(trim((string) $payment->oxpayments__oxdesc->rawValue), MonduPayment::PREVIOUS_DEFAULTS['names'], true)) {
                    $payment->oxpayments__oxdesc = new Field($translation['name']);
                    $changed = true;
                }

                $longDescription = (string) $payment->oxpayments__oxlongdesc->rawValue;
                $withoutNotice = MonduPayment::removePreviousNotice($longDescription);
                if ($withoutNotice !== $longDescription) {
                    $payment->oxpayments__oxlongdesc = new Field($withoutNotice !== '' ? $withoutNotice : $translation['description']);
                    $changed = true;
                }

                if ($changed) {
                    $payment->save();
                }
            }
        }
    }

    protected static function enablePaymentMethods()
    {
        $payment = oxNew(Payment::class);

        foreach (MonduPayment::MONDU_PAYMENT_METHODS as $paymentMethod) {
            if ($payment->load($paymentMethod['payment_id'])) {
                $payment->oxpayments__oxactive = new Field(1);
                $payment->save();
            }
        }
    }

    protected static function enableMonduRDFA()
    {
        $query = "INSERT IGNORE INTO `oxobject2payment` (`OXID`, `OXPAYMENTID`, `OXOBJECTID`, `OXTYPE`) VALUES('oemondurdfa', 'oxmondu', 'Mondu', 'rdfapayment')";
        DatabaseProvider::getDb()->execute($query);
    }

    protected static function disablePaymentMethods()
    {
        $payment = oxNew(Payment::class);

        foreach (MonduPayment::MONDU_PAYMENT_METHODS as $paymentMethod) {
            if ($payment->load($paymentMethod['payment_id'])) {
                $payment->oxpayments__oxactive = new Field(0);
                $payment->save();
            }
        }
    }

    protected static function disableMonduRDFA()
    {
        $query = "DELETE FROM `oxobject2payment` WHERE `OXID` = 'oemondurdfa'";
        DatabaseProvider::getDb()->execute($query);
    }

    protected static function deleteSessionBasket()
    {
        Registry::getSession()->delBasket();
    }

    public static function onActivate()
    {
        self::createMonduOrdersTable();
        self::createMonduInvoicesTable();
        PendingCheckout::createTable();

        self::addPaymentMethods();
        self::updatePaymentTexts();
        self::enablePaymentMethods();
        self::enableMonduRDFA();
    }

    public static function onDeactivate()
    {
        self::disablePaymentMethods();
        self::disableMonduRDFA();
        self::deleteSessionBasket();
    }
}
