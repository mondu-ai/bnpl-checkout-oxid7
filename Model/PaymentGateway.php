<?php


namespace OxidEsales\MonduPayment\Model;

use OxidEsales\Eshop\Application\Model\Order;
use OxidEsales\MonduPayment\Core\PaymentHandler\MonduDirectDebitHandler;
use OxidEsales\MonduPayment\Core\PaymentHandler\MonduInstallmentHandler;
use OxidEsales\MonduPayment\Core\PaymentHandler\MonduInstallmentByInvoiceHandler;
use OxidEsales\MonduPayment\Core\PaymentHandler\MonduInvoiceHandler;
use OxidEsales\MonduPayment\Core\PaymentHandler\MonduPayNowHandler;

class PaymentGateway extends PaymentGateway_parent
{
    protected $paymentHandlerMap = [
        MonduPayment::MONDU_INVOICE      => MonduInvoiceHandler::class,
        MonduPayment::MONDU_DIRECT_DEBIT => MonduDirectDebitHandler::class,
        MonduPayment::MONDU_INSTALLMENT  => MonduInstallmentHandler::class,
        MonduPayment::MONDU_INSTALLMENT_BY_INVOICE => MonduInstallmentByInvoiceHandler::class,
        MonduPayment::MONDU_PAY_NOW      => MonduPayNowHandler::class,
    ];

    public function executePayment($dAmount, &$oOrder)
    {
        $result = parent::executePayment($dAmount, $oOrder);
        $paymentHandler = $this->createPaymentHandler($oOrder);

        if ($paymentHandler) {
            $result = $paymentHandler->execute($oOrder);
        }

        return $result;
    }

    protected function createPaymentHandler(Order $oOrder)
    {
        $paymentId = $oOrder->getFieldData('OXPAYMENTTYPE');
        $handlerClass = $this->paymentHandlerMap[$paymentId] ?? null;

        if ($handlerClass) {
            return oxNew($handlerClass);
        }
        return false;
    }
}
