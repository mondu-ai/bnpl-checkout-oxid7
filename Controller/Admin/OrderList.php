<?php

namespace OxidEsales\MonduPayment\Controller\Admin;

use OxidEsales\MonduPayment\Core\Http\MonduClient;
use OxidEsales\MonduPayment\Core\Utils\MonduHelper;
use OxidEsales\Eshop\Application\Model\Order;
use OxidEsales\MonduPayment\Model\MonduOrder;

class OrderList extends OrderList_parent
{
    protected MonduClient $_client;
    protected ?Order $_oOrder;
    protected ?MonduOrder $_oMonduOrder;

    public function __construct()
    {
        parent::__construct();

        $this->_client = oxNew(MonduClient::class);
        $this->_oOrder = $this->getOrder();
        $this->_oMonduOrder = $this->getMonduOrder();
    }

    public function cancelOrder()
    {
        if ($this->isMonduPayment() && !$this->cancelMonduOrder()) {
            return MonduHelper::showErrorMessage('MONDU_CANCEL_ORDER_ERROR');
        }

        $this->_oOrder->cancelOrder();
        $this->resetContentCache();
        $this->init();
    }

    public function deleteEntry()
    {
        if ($this->isMonduPayment() && !$this->cancelMonduOrder()) {
            return MonduHelper::showErrorMessage('MONDU_CANCEL_ORDER_ERROR');
        }

        parent::deleteEntry();
    }

    /**
     * Mondu states in which the order is closed and can't be canceled again.
     */
    protected const CLOSED_MONDU_STATES = ['canceled', 'declined'];

    /**
     * Cancels the Mondu order. An order that is already canceled or declined in Mondu (for example
     * canceled in OXID before it is deleted) needs no cancel request.
     */
    protected function cancelMonduOrder()
    {
        if (!$this->_oMonduOrder) {
            return false;
        }

        $orderUuid = $this->_oMonduOrder->getFieldData('order_uuid');
        if ($this->isMonduOrderClosed($orderUuid)) {
            return true;
        }

        $response = $this->_client->cancelOrder($orderUuid);
        if ($response) {
            $this->_oMonduOrder->updateOrderState('canceled');
            return true;
        }

        // the cancel can also fail because the order was closed in Mondu in the meantime
        return $this->isMonduOrderClosed($orderUuid, true);
    }

    protected function isMonduOrderClosed($orderUuid, bool $askMondu = false): bool
    {
        if (in_array($this->_oMonduOrder->getFieldData('order_state'), self::CLOSED_MONDU_STATES, true)) {
            return true;
        }

        if (!$askMondu) {
            return false;
        }

        $monduOrder = $this->_client->getMonduOrder($orderUuid);
        if ($monduOrder && in_array($monduOrder['state'] ?? null, self::CLOSED_MONDU_STATES, true)) {
            $this->_oMonduOrder->updateOrderState($monduOrder['state']);
            return true;
        }

        return false;
    }

    protected function getOrder()
    {
        $oOrder = oxNew(Order::class);
        $oxId = $this->getEditObjectId();

        if (isset($oxId) && $oxId != "-1") {
            $oOrder->load($oxId);
            return $oOrder;
        }

        return null;
    }

    protected function getMonduOrder()
    {
        if ($this->isMonduPayment()) {
            return array_values($this->_oOrder->getMonduOrders()->getArray())[0];
        }

        return null;
    }

    protected function isMonduPayment()
    {
        return $this->_oOrder && $this->_oOrder->isMonduPayment();
    }
}
