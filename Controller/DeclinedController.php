<?php

namespace OxidEsales\MonduPayment\Controller;

use OxidEsales\Eshop\Core\Registry;

/**
 * The buyer comes back here when Mondu declined the order. The payment page shows a short notice above the
 * Mondu payment methods (see ViewConfig::getMonduDeclinedNotice()).
 */
class DeclinedController extends \OxidEsales\Eshop\Application\Controller\FrontendController
{
    public const SESSION_DECLINED = 'mondu_declined';

    public function render()
    {
        Registry::getSession()->setVariable(self::SESSION_DECLINED, true);
        Registry::getUtils()->redirect(Registry::getConfig()->getShopSecureHomeUrl() . 'cl=payment', false);
    }
}
