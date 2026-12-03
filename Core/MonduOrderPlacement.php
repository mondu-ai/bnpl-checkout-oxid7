<?php

namespace OxidEsales\MonduPayment\Core;

use OxidEsales\Eshop\Application\Model\Basket;
use OxidEsales\Eshop\Application\Model\Order;
use OxidEsales\Eshop\Application\Model\User;
use OxidEsales\Eshop\Core\DatabaseProvider;
use OxidEsales\Eshop\Core\Registry;
use OxidEsales\Eshop\Core\UtilsView;
use OxidEsales\MonduPayment\Controller\MonduCheckoutController;
use OxidEsales\MonduPayment\Core\Http\MonduClient;
use OxidEsales\MonduPayment\Core\Mappers\MonduAdjustmentMapper;
use Psr\Log\LoggerInterface;

/**
 * Places the OXID order of an authorized Mondu order and confirms it in Mondu.
 *
 * Used when the buyer comes back from the hosted checkout (OrderController) and by the order/authorized
 * webhook when the buyer never came back (CheckoutRecovery). The session must hold the checkout state.
 */
class MonduOrderPlacement
{
    public const PAY_NOW_PAYMENT_ID = 'oxmondu_pay_now';

    protected MonduClient $client;
    protected LoggerInterface $logger;

    public function __construct()
    {
        $this->client = oxNew(MonduClient::class);
        $this->logger = Registry::getLogger();
    }

    public function setClient(MonduClient $client): self
    {
        $this->client = $client;
        return $this;
    }

    /**
     * @return int OXID order state, Order::ORDER_STATE_OK (1) on success
     */
    public function place(Basket $basket, User $user, string $orderUuid, bool $displayErrors = true): int
    {
        $session = Registry::getSession();
        if (!$session->getVariable('sess_challenge')) {
            $session->setVariable('sess_challenge', Registry::getUtilsObject()->generateUID());
        }
        // read by the payment handler, see MonduInvoiceHandler
        $session->setVariable('mondu_order_uuid', $orderUuid);

        $state = 0;
        $order = oxNew(Order::class);

        try {
            $state = $order->finalizeOrder($basket, $user);
        } catch (\Exception $e) {
            if ($displayErrors) {
                Registry::get(UtilsView::class)->addErrorToDisplay($e);
            }
            $this->logger->error("MonduOrderPlacement [place]: order for {$orderUuid} failed: " . $e->getMessage());
        }

        if ($state === Order::ORDER_STATE_OK) {
            // special actions after the order, e.g. assignment to user groups
            $user->onOrderExecute($basket, $state);
        }

        if ($basket->getOrderId()) {
            $session->deleteVariable(MonduCheckoutController::SESSION_ORDER_AMOUNT);
            oxNew(PendingCheckout::class)->delete($orderUuid);
            // the order is stored (also when only the order mail failed)
            $this->syncMonduOrderAmount($basket->getOrderId(), $orderUuid);
        } else {
            // also on ORDEREXISTS: an order with this id exists, but not for this Mondu order
            $this->cancelUnplacedMonduOrder($orderUuid, $state);
        }

        $this->confirmOrder($basket, $orderUuid);

        return $state;
    }

    /**
     * OXID did not place the order after the buyer authorized the payment on the hosted checkout (for example the
     * payment method or the shipping is not valid any more). The authorized Mondu order would stay open without an
     * OXID order, so it is canceled. The buyer gets the OXID error and can order again.
     */
    public function cancelUnplacedMonduOrder(string $orderUuid, $orderState): void
    {
        // an OXID order for this Mondu order exists already, e.g. the buyer came back twice
        if (PendingCheckout::getPlacedOrderId($orderUuid)) {
            return;
        }

        $this->client->cancelOrder($orderUuid);
        oxNew(PendingCheckout::class)->delete($orderUuid);
        $this->logger->warning(
            "MonduOrderPlacement [cancelUnplacedMonduOrder]: OXID did not place the order (state {$orderState}), Mondu order {$orderUuid} canceled"
        );
    }

    /**
     * Fallback after the order is placed: if the OXID order still differs from the Mondu order (the basket check
     * could not run, or the stored order differs from the basket), the Mondu order is adjusted to it. If Mondu does
     * not accept the adjustment, the order is moved to the problems folder so that the merchant sees it before
     * invoicing.
     */
    protected function syncMonduOrderAmount($orderId, string $orderUuid): void
    {
        $order = oxNew(Order::class);
        if (!$orderId || !$order->load($orderId)) {
            return;
        }

        $monduOrder = $this->client->getMonduOrder($orderUuid);
        if (!$monduOrder || !isset($monduOrder['real_price_cents'])) {
            return;
        }

        $adjustmentMapper = oxNew(MonduAdjustmentMapper::class);
        $oxidAmount = $adjustmentMapper->getOrderAmounts($order)['gross_amount_cents'];
        $monduAmount = (int) $monduOrder['real_price_cents'];

        if ($oxidAmount === $monduAmount) {
            return;
        }

        $this->client->adjustOrder($orderUuid, $adjustmentMapper->getMappedOrderData($order));

        // the adjust response does not carry the recalculated amount, read the order again
        $adjusted = $this->client->getMonduOrder($orderUuid);
        if ($adjusted && (int) ($adjusted['real_price_cents'] ?? -1) === $oxidAmount) {
            $this->logger->info(
                "MonduOrderPlacement [syncMonduOrderAmount]: order {$orderUuid} adjusted from {$monduAmount} to {$oxidAmount} cents"
            );
            return;
        }

        $this->logger->error(
            "MonduOrderPlacement [syncMonduOrderAmount]: Mondu order {$orderUuid} has {$monduAmount} cents, "
            . "OXID order {$order->getFieldData('oxorder__oxordernr')} has {$oxidAmount} cents, the adjustment was not accepted"
        );
        DatabaseProvider::getDb()->execute(
            "UPDATE oxorder SET oxfolder = 'ORDERFOLDER_PROBLEMS' WHERE oxid = ?",
            [$orderId]
        );
    }

    protected function confirmOrder(Basket $basket, string $orderUuid): void
    {
        if (!$basket->getOrderId()) {
            return;
        }

        $order = oxNew(Order::class);
        $order->load($basket->getOrderId());
        $data = ['external_reference_id' => (string) $order->getFieldData('oxorder__oxordernr')];

        $response = $this->client->confirmOrder($orderUuid, $data);
        $this->logger->debug('MonduOrderPlacement [confirmOrder $response]: ' . print_r($response, true));

        $state = $response['state'] ?? null;
        if ($state) {
            DatabaseProvider::getDb()->execute(
                'UPDATE oemondu_orders SET order_state = ? WHERE order_uuid = ?',
                [$state, $orderUuid]
            );
        }

        if ($state === 'pending') {
            // Pay Now: the payment is on its way, the order is regular and stays in the new orders (order/confirmed
            // follows when the money arrived). Other methods: the order is reviewed by Mondu first.
            $folder = $order->getFieldData('oxorder__oxpaymenttype') === self::PAY_NOW_PAYMENT_ID
                ? 'ORDERFOLDER_NEW'
                : 'ORDERFOLDER_PROBLEMS';
            DatabaseProvider::getDb()->execute(
                "UPDATE oxorder SET oxfolder = ?, oxtransstatus = 'PENDING' WHERE oxid = ?",
                [$folder, $order->getId()]
            );
        }
    }
}
