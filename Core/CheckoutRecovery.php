<?php

namespace OxidEsales\MonduPayment\Core;

use OxidEsales\Eshop\Application\Model\Order;
use OxidEsales\Eshop\Application\Model\User;
use OxidEsales\Eshop\Core\Registry;
use OxidEsales\MonduPayment\Core\Http\MonduClient;
use OxidEsales\MonduPayment\Core\Mappers\MonduOrderMapper;
use Psr\Log\LoggerInterface;

/**
 * Places the OXID order from the order/authorized (or order/pending, order/confirmed) webhook when the buyer
 * authorized the payment on the hosted checkout but never came back to the shop, e.g. the tab was closed
 * during the redirect. Without it the order stays authorized in Mondu and is missing in OXID.
 */
class CheckoutRecovery
{
    /** Mondu states in which the buyer has authorized the payment. */
    protected const PLACEABLE_STATES = ['authorized', 'pending', 'confirmed'];

    protected LoggerInterface $logger;

    public function __construct()
    {
        $this->logger = Registry::getLogger();
    }

    /**
     * @return bool true when the OXID order exists afterwards
     */
    public function recover(string $orderUuid): bool
    {
        if (!PendingCheckout::lock($orderUuid)) {
            // the buyer's request is placing the order, Mondu sends the webhook again
            $this->logger->info("MonduCheckoutRecovery [recover]: {$orderUuid} is locked, not placed now");
            return false;
        }

        try {
            return $this->recoverLocked($orderUuid);
        } catch (\Throwable $e) {
            $this->logger->error("MonduCheckoutRecovery [recover]: {$orderUuid}: " . $e->getMessage());
            return false;
        } finally {
            PendingCheckout::unlock($orderUuid);
        }
    }

    protected function recoverLocked(string $orderUuid): bool
    {
        if (PendingCheckout::getPlacedOrderId($orderUuid)) {
            // the buyer came back and the order is placed
            return true;
        }

        $pendingCheckout = oxNew(PendingCheckout::class);
        $checkout = $pendingCheckout->load($orderUuid);
        if (!$checkout) {
            return false;
        }

        $shopId = (int) Registry::getConfig()->getShopId();
        if ($checkout['shop_id'] !== $shopId) {
            // the webhook runs in the shop of its URL; articles, assignments and settings of another shop would be used
            $this->logger->error("MonduCheckoutRecovery [recover]: {$orderUuid} belongs to shop {$checkout['shop_id']}, the webhook runs in shop {$shopId}, not placed");
            return false;
        }

        $monduOrder = oxNew(MonduClient::class)->getMonduOrder($orderUuid);
        if (!$monduOrder || !in_array($monduOrder['state'] ?? null, self::PLACEABLE_STATES, true)) {
            $this->logger->info("MonduCheckoutRecovery [recover]: {$orderUuid} is " . ($monduOrder['state'] ?? 'unknown') . ', not placed');
            return false;
        }

        $basket = $checkout['basket'];
        $user = oxNew(User::class);
        if (!$basket || !$user->load((string) ($checkout['session']['usr'] ?? ''))) {
            $this->logger->error("MonduCheckoutRecovery [recover]: basket or user of {$orderUuid} could not be restored");
            return false;
        }

        $this->restoreSession($checkout, $user);
        $basket->setBasketUser($user);

        // The stored basket is the one the buyer confirmed, with the totals the Mondu order was created with.
        // It is placed as it is: calculating it again here can come out different, e.g. when two shipping rules
        // have the same priority OXID can pick the other one. Only a basket that does not match the Mondu order
        // any more is calculated again.
        $mapper = oxNew(MonduOrderMapper::class);
        $mapper->setBasket($basket);
        $basketCents = $mapper->getBasketGrossAmountCents();
        $monduCents = (int) ($monduOrder['real_price_cents'] ?? $basketCents);
        if ($basketCents !== $monduCents) {
            $basket->calculateBasket(true);
            $basketCents = $mapper->getBasketGrossAmountCents();
        }
        if ($basketCents !== $monduCents) {
            $this->logger->error(
                "MonduCheckoutRecovery [recover]: basket of {$orderUuid} has {$basketCents} cents, the Mondu order {$monduCents}, not placed"
            );
            return false;
        }

        $state = oxNew(MonduOrderPlacement::class)->place($basket, $user, $orderUuid, false);
        $placed = PendingCheckout::getPlacedOrderId($orderUuid) !== null;

        $this->logger->info("MonduCheckoutRecovery [recover]: order for {$orderUuid} placed from the webhook, state {$state}");

        return $placed || $state === Order::ORDER_STATE_OK;
    }

    /**
     * Puts the checkout choices of the buyer's session into the session of the webhook request.
     */
    protected function restoreSession(array $checkout, User $user): void
    {
        Registry::getLang()->setBaseLanguage($checkout['language']);

        $session = Registry::getSession();
        foreach ($checkout['session'] as $name => $value) {
            if ($value !== null) {
                $session->setVariable($name, $value);
            }
        }
        $session->setUser($user);

        // a basket reservation loaded before the restore belongs to a new, empty token: drop it so that the
        // buyer's reservation (basketReservationToken) is read
        (function () {
            $this->_oBasketReservations = null;
        })->call($session);

        // checked by Order::validateDeliveryAddress(), the buyer's browser sends it with the order form
        $_GET['sDeliveryAddressMD5'] = $checkout['delivery_address_md5'];
        $_POST['sDeliveryAddressMD5'] = $checkout['delivery_address_md5'];
    }
}
