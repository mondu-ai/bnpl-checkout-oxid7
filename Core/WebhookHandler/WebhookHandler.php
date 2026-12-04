<?php

namespace OxidEsales\MonduPayment\Core\WebhookHandler;

use OxidEsales\Eshop\Application\Model\Order;
use OxidEsales\Eshop\Core\Registry;
use OxidEsales\MonduPayment\Core\CheckoutRecovery;
use OxidEsales\MonduPayment\Core\Http\MonduClient;
use OxidEsales\MonduPayment\Core\PendingCheckout;
use OxidEsales\MonduPayment\Model\MonduInvoice;
use OxidEsales\MonduPayment\Model\MonduOrder;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Response;
use OxidEsales\Eshop\Core\DatabaseProvider;

class WebhookHandler
{
    private LoggerInterface $_logger;

    public function __construct()
    {
        $this->_logger = Registry::getLogger();
    }

    public function handleWebhook($params)
    {
        $logger = \OxidEsales\Eshop\Core\Registry::getLogger();
        $logger->debug('MonduWebhooksController [WebhooksSecret]: ' . print_r($params, true));

        switch ($params['topic'] ?? '') {
            case 'order/confirmed':
            case 'order/authorized':
            case 'order/pending':
            case 'order/declined':
            case 'order/canceled':
                return $this->handleOrderStateChanged($params);
            case 'invoice/created':
                return $this->handleInvoiceStateChanged($params, 'created');
            case 'invoice/canceled':
                return $this->handleInvoiceStateChanged($params, 'canceled');
            default:
                // Mondu also sends topics the module does not act on (for example "order" without a
                // sub-topic). They are confirmed, otherwise Mondu keeps retrying them.
                $this->_logger->info('MonduWebhookHandler [handleWebhook]: ignored topic ' . ($params['topic'] ?? ''));
                return [['message' => 'Topic ignored'], Response::HTTP_OK];
        }
    }

    public function handleOrderStateChanged($params)
    {
        $this->_logger->debug('MonduWebhookHandler [handleOrderStateChanged]: ' . print_r($params, true));
        $orderUuid = (string) ($params['order_uuid'] ?? '');
        $topic = (string) ($params['topic'] ?? '');
        $isAuthorized = stripos($topic, 'confirmed') !== false
            || stripos($topic, 'authorized') !== false
            || stripos($topic, 'pending') !== false;

        $monduOrder = $this->getOrder($orderUuid);

        if (!$monduOrder->isLoaded() && $isAuthorized && oxNew(CheckoutRecovery::class)->recover($orderUuid)) {
            // the buyer did not come back from the hosted checkout, the order was placed now
            $monduOrder = $this->getOrder($orderUuid);
        }

        if (!$monduOrder->isLoaded()) {
            if (stripos($topic, 'declined') !== false || stripos($topic, 'canceled') !== false) {
                oxNew(PendingCheckout::class)->delete($orderUuid);
                return [['message' => 'No order placed for this Mondu order'], Response::HTTP_OK];
            }

            return [['error' => 'Order not found'], Response::HTTP_BAD_REQUEST];
        }

        $orderId = $monduOrder->getFieldData('oemondu_orders__oxid_order_id');

        if (stripos($topic, 'confirmed') !== false) {
            DatabaseProvider::getDb()->execute(
                "UPDATE oxorder SET oxfolder = 'ORDERFOLDER_NEW', oxtransstatus = 'OK' WHERE oxid = ?",
                [$orderId]
            );
        } elseif (stripos($topic, 'authorized') !== false) {
            // can arrive after the order was confirmed as pending (Pay Now), which order/confirmed ends
            DatabaseProvider::getDb()->execute(
                "UPDATE oxorder SET oxfolder = 'ORDERFOLDER_NEW', oxtransstatus = 'OK' WHERE oxid = ? AND oxtransstatus <> 'PENDING'",
                [$orderId]
            );
        } elseif (stripos($topic, 'declined') !== false) {
            DatabaseProvider::getDb()->execute(
                "UPDATE oxorder SET oxfolder = 'ORDERFOLDER_PROBLEMS', oxtransstatus = 'CANCELLED' WHERE oxid = ?",
                [$orderId]
            );
        }

        $currentState = $monduOrder->getFieldData('oemondu_orders__order_state');
        $isLateAuthorized = stripos($topic, 'authorized') !== false && in_array($currentState, ['pending', 'confirmed'], true);
        if (!empty($params['order_state']) && !$isLateAuthorized) {
            $monduOrder->updateOrderState($params['order_state']);
        }
        if ($isAuthorized && !$monduOrder->getFieldData('oemondu_orders__authorized_net_term')) {
            $this->fillAuthorizedNetTerm($monduOrder, $orderUuid);
        }

        return [['order' => $monduOrder], Response::HTTP_OK];
    }

    /**
     * The net term is known once the buyer authorized the order. An order stored before that gets it here.
     */
    protected function fillAuthorizedNetTerm(MonduOrder $monduOrder, string $orderUuid): void
    {
        $order = oxNew(MonduClient::class)->getMonduOrder($orderUuid);
        if (!empty($order['authorized_net_term'])) {
            $monduOrder->updateAuthorizedNetTerm((int) $order['authorized_net_term']);
        }
    }

    public function getWebhookSecretByShopId($shopId)
    {
        return Registry::getConfig()->getShopConfVar(
            'oemonduWebhookSecret',
            $shopId,
            'oemondu'
        );
    }

    public function getShopId($params)
    {
        if (empty($params['order_uuid'])) {
            return null;
        }

        $monduOrder = $this->getOrder($params['order_uuid']);
        if (!$monduOrder->isLoaded()) {
            // an order the buyer did not come back for, see CheckoutRecovery
            return oxNew(PendingCheckout::class)->getShopId((string) $params['order_uuid']);
        }

        $order = oxNew(Order::class);
        if (!$order->load($monduOrder->getFieldData('oemondu_orders__oxid_order_id'))) {
            return null;
        }

        return $order->getFieldData('oxorder__oxshopid');
    }

    public function handleInvoiceStateChanged($params, $state)
    {
        $this->_logger->debug('MonduWebhookHandler [handleInvoiceStateChanged]: ' . print_r($params, true));
        $monduInvoice = $this->getInvoice($params['invoice_uuid']);

        if ($monduInvoice->isLoaded()) {
            $monduInvoice->updateInvoiceState($state);
            return [['invoice' => $monduInvoice], Response::HTTP_OK];
        }

        return [['error' => 'Invoice not found'], Response::HTTP_BAD_REQUEST];
    }

    private function getOrder($orderUuid)
    {
        $monduOrder = oxNew(MonduOrder::class);
        $monduOrder->loadByOrderUuid($orderUuid);
        return $monduOrder;
    }

    private function getInvoice($invoiceUuid)
    {
        $monduInvoice = oxNew(MonduInvoice::class);
        $monduInvoice->loadByInvoiceUuid($invoiceUuid);
        return $monduInvoice;
    }
}