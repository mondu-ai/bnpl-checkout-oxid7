<?php

namespace OxidEsales\MonduPayment\Controller;

use OxidEsales\Eshop\Application\Model\Basket;
use OxidEsales\Eshop\Application\Model\Order;
use OxidEsales\Eshop\Application\Model\User;
use OxidEsales\Eshop\Core\DatabaseProvider;
use OxidEsales\Eshop\Core\Exception\DatabaseConnectionException;
use OxidEsales\Eshop\Core\Exception\DatabaseErrorException;
use OxidEsales\Eshop\Core\Exception\StandardException;
use OxidEsales\Eshop\Core\Registry;
use OxidEsales\Eshop\Core\Request;
use OxidEsales\Eshop\Core\UtilsView;
use OxidEsales\MonduPayment\Core\Http\MonduClient;
use OxidEsales\MonduPayment\Core\MonduOrderPlacement;
use OxidEsales\MonduPayment\Core\PendingCheckout;
use OxidEsales\MonduPayment\Core\Mappers\MonduOrderMapper;
use OxidEsales\MonduPayment\Core\Utils\MonduHelper;
use Psr\Log\LoggerInterface;
use Symfony\Component\Config\Definition\Exception\Exception;

class OrderController extends OrderController_parent
{
    private MonduClient $_client;
    private User|null|false $_oUser;
    private LoggerInterface $_logger;

    public function __construct()
    {
        parent::__construct();

        $this->_client = oxNew(MonduClient::class);
        $this->_oUser = $this->getUser();
        $this->_logger = Registry::getLogger();
    }

    public function isMonduPayment()
    {
        $session = Registry::getSession();
        $paymentId = $session->getVariable('paymentid');

        return MonduHelper::isMonduPayment($paymentId);
    }

    public function getPaymentPageUrl()
    {
        $shopUrl = Registry::getConfig()->getShopSecureHomeURL();
        return $shopUrl . '&cl=payment&payerror=2';
    }

    public function render()
    {
        // the webhook may have placed an order with the id of this session, see PendingCheckout
        PendingCheckout::renewUsedChallenge();

        return parent::render();
    }

    /**
     * @throws \Exception
     */
    public function execute()
    {
        if($this->isMonduPayment()) {
            $orderUuid = (string) Registry::getRequest()->getRequestEscapedParameter('order_uuid');

            if (!$orderUuid) {
                throw new \Exception('Mondu: Not found');
            }

            // the order/authorized webhook may be placing this order at the same time
            $locked = PendingCheckout::lock($orderUuid);

            try {
                return $this->executeMonduOrder($orderUuid);
            } finally {
                if ($locked) {
                    PendingCheckout::unlock($orderUuid);
                }
            }
        }

        // if user is not logged in set the user
        if(!$this->getUser() && isset($this->_oUser)){
            $this->setUser($this->_oUser);
        }

        return parent::execute();
    }

    protected function executeMonduOrder(string $orderUuid)
    {
        $oBasket = $this->getBasket();

        if ($placedOrderId = PendingCheckout::getPlacedOrderId($orderUuid)) {
            // the webhook placed the order already (see CheckoutRecovery), with the id of this session
            $this->_logger->info("MonduOrderController [execute]: order for {$orderUuid} was placed already ({$placedOrderId})");
            Registry::getSession()->setVariable('sess_challenge', $placedOrderId);
            Registry::getSession()->deleteVariable(MonduCheckoutController::SESSION_ORDER_AMOUNT);

            return 'thankyou';
        }

        $oBasket->calculateBasket(true);

        if ($this->hasMonduAmountChanged($oBasket, $orderUuid)) {
            return $this->rejectChangedBasket($oBasket, $orderUuid);
        }

        try {
            $iSuccess = $this->monduExecute($oBasket, $orderUuid);

            return $this->getNextStep($iSuccess);
        } catch (Exception $e) {
            throw new \Exception('Mondu: Error during the order process');
        }
    }

    /**
     * Places the OXID order and confirms it in Mondu.
     */
    protected function monduExecute(Basket $oBasket, $orderUuid)
    {
        return $this->getMonduOrderPlacement()->place($oBasket, $this->_oUser, (string) $orderUuid);
    }

    protected function getMonduOrderPlacement(): MonduOrderPlacement
    {
        return oxNew(MonduOrderPlacement::class)->setClient($this->_client);
    }

    /**
     * OXID recalculates the basket when the buyer comes back from the hosted checkout. Shipping, discounts or
     * costs can come out different from the order page, where the Mondu order was created (for example when two
     * shipping rules have the same priority). Like OXID's own basket check, the order is then not placed with an
     * amount the buyer did not see.
     */
    protected function hasMonduAmountChanged(Basket $oBasket, $orderUuid): bool
    {
        $created = Registry::getSession()->getVariable(MonduCheckoutController::SESSION_ORDER_AMOUNT);
        if (!is_array($created) || ($created['uuid'] ?? null) !== $orderUuid) {
            // no amount stored for this Mondu order, e.g. the order was placed already
            return false;
        }

        $mapper = oxNew(MonduOrderMapper::class);
        $mapper->setBasket($oBasket);
        $amount = $mapper->getBasketGrossAmountCents();

        if ($amount === (int) $created['gross_amount_cents']) {
            return false;
        }

        $this->_logger->warning(
            "MonduOrderController [hasMonduAmountChanged]: Mondu order {$orderUuid} was created with "
            . "{$created['gross_amount_cents']} cents, the basket has {$amount} cents now"
        );

        return true;
    }

    /**
     * The authorized Mondu order does not match the basket any more: it is canceled and the buyer goes back to the
     * order page, sees the new total and confirms again, which creates a new Mondu order.
     */
    protected function rejectChangedBasket(Basket $oBasket, $orderUuid): string
    {
        Registry::getSession()->deleteVariable(MonduCheckoutController::SESSION_ORDER_AMOUNT);
        $this->getMonduOrderPlacement()->cancelUnplacedMonduOrder((string) $orderUuid, 'basket changed');

        $next = $oBasket->getProductsCount() ? 'order' : 'basket';
        Registry::getUtilsView()->addErrorToDisplay('MONDU_BASKET_CHANGED', false, true, '', $next);

        return $next;
    }
}
