<?php

namespace OxidEsales\MonduPayment\Core\Http;

use OxidEsales\Eshop\Core\Registry;
use OxidEsales\MonduPayment\Core\Config;
use OxidEsales\Eshop\Core\Exception\StandardException;
use OxidEsales\MonduPayment\Core\Exception\InvalidRequestException;
use OxidEsales\MonduPayment\Core\Utils\MonduHelper;
use OxidEsales\MonduPayment\Core\Logger;

class MonduClient
{
    private Config $_config;
    private HttpRequest $_client;
    private string $_baseUrl;
    private \Monolog\Logger $_logger;

    public function __construct()
    {
        $this->_config = oxNew(Config::class);
        $this->_baseUrl = $this->_config->getApiUrl();
        $this->_logger = oxNew(Logger::class)->getLogger();

        $this->_client = oxNew(
            HttpRequest::class,
            $this->_baseUrl,
            [
                'Content-Type: application/json',
                'Api-Token: ' . $this->_config->getApiToken(),
                'x-plugin-name: ' . $this->_config->getModuleName(),
                'x-plugin-version: ' . $this->_config->getModuleVersion()
            ]
        );
    }

    public function createOrder($data = [])
    {
        $order = $this->sendRequest('POST', 'orders', $data);
        return $order['order'] ?? null;
    }

    public function updateOrderExternalInfo($orderUuid, $data = [])
    {
        $order = $this->sendRequest('POST', 'orders/' . $orderUuid . '/update_external_info', $data);
        return $order['order'] ?? null;
    }

    public function confirmOrder($orderUuid, $data = null)
    {
        $order = $this->sendRequest('POST', 'orders/' . $orderUuid . '/confirm', $data);
        return $order['order'] ?? null;
    }

    public function getMonduOrder($orderUuid)
    {
        $order = $this->sendRequest('GET', 'orders/' . $orderUuid);
        return $order['order'] ?? null;
    }

    public function createInvoice($orderUuid, $data)
    {
        $invoice = $this->sendRequest('POST', 'orders/' . $orderUuid . '/invoices', $data);
        return $invoice['invoice'] ?? null;
    }

    public function cancelInvoice($orderUuid, $invoiceUuid)
    {
        $invoice = $this->sendRequest('POST', 'orders/' . $orderUuid . '/invoices/' . $invoiceUuid . '/cancel');
        return $invoice['invoice'] ?? null;
    }

    public function getPaymentMethods()
    {
        $paymentMethods = $this->sendRequest('GET', 'payment_methods');
        return $paymentMethods['payment_methods'] ?? null;
    }

    /**
     * Net terms of the merchant account, one row per country: [['net_term' => 30, 'country_code' => 'DE'], ...]
     */
    /**
     * Net terms of the merchant account per country. Scoped to the storefront checkout (the hosted checkout is
     * looked up as a widget order) and, when given, to one payment method: the terms differ per method.
     */
    public function getPaymentTerms(?string $paymentMethod = null): ?array
    {
        $query = http_build_query(array_filter(['source' => 'widget', 'payment_method' => $paymentMethod]));
        $response = $this->sendRequest('GET', 'payment_terms?' . $query, [], false);
        return isset($response['payment_terms']) && is_array($response['payment_terms']) ? $response['payment_terms'] : null;
    }

    public function cancelOrder($orderUuid)
    {
        $order = $this->sendRequest('POST', 'orders/' . $orderUuid . '/cancel');
        return $order['order'] ?? null;
    }

    public function adjustOrder($orderUuid, $data = [])
    {
        $order = $this->sendRequest('POST', 'orders/' . $orderUuid . '/adjust', $data);
        return $order['order'] ?? null;
    }

    public function getWebhooksSecret()
    {
        $response = $this->sendRequest('GET', 'webhooks/keys');
        $this->_config->setWebhooksSecret($response['webhook_secret'] ?? '', Registry::getConfig()->getShopId());
        return $response['webhook_secret'] ?? null;
    }

    /**
     * Returns all webhooks of the merchant, or null when the list can not be loaded.
     */
    public function getWebhooks(): ?array
    {
        $webhooks = [];
        $perPage = 100;

        for ($page = 1; $page <= 20; $page++) {
            $response = $this->sendRequest('GET', 'webhooks?page=' . $page . '&per_page=' . $perPage, [], false);

            if (!isset($response['webhooks']) || !is_array($response['webhooks'])) {
                return null;
            }

            $webhooks = array_merge($webhooks, $response['webhooks']);
            $total = $response['meta']['pagination']['total_amount'] ?? null;

            if (count($response['webhooks']) < $perPage || ($total !== null && count($webhooks) >= $total)) {
                break;
            }
        }

        return $webhooks;
    }

    public function registerWebhook($webhookParams)
    {
        return $this->sendRequest('POST', 'webhooks/', $webhookParams, false);
    }

    public function deleteWebhook($webhookParams)
    {
        return $this->sendRequest('DELETE', 'webhooks/uuid');
    }

    public function logEvent($eventData)
    {
        try {
            $this->_client->post('plugin/events', $eventData);
        } catch (StandardException $e) {
            $this->_logger->error('MonduClient::logEvent Failed with an exception message: ' . $e->getString());
        }
    }

    /**
     * @param bool $displayErrors false keeps the API error details out of the error box, they are only logged
     */
    protected function sendRequest($method = 'GET', $url = '', $body = [], bool $displayErrors = true)
    {
        $this->_client->setDisplayErrors($displayErrors);

        try {
            $url = $this->_baseUrl . $url;

            return $this->_client->send_request($url, $body, $method);
        } catch (InvalidRequestException $e) {
            $this->_logger->error("MonduClient [{$method} {$url}]: Failed with an exception message: {$e->getString()}");

            $logParams = MonduHelper::removeEmptyElementsFromArray([
                'plugin' => $this->_config->getModuleName(),
                'version' => $this->_config->getModuleVersion(),
                'language_version' => 'PHP ' . phpversion(),
                'shop_version' => $this->_config->getShopVersion(),
                'origin_event' => MonduHelper::camelToSnakeCase(debug_backtrace()[1]['function']),
                'request_body' => $e->getRequestBody(),
                'response_status' => (string) $e->getResponseStatus(),
                'response_body' => $e->getResponseBody(),
                'error_trace' => $e->getString()
            ]);

            $this->logEvent($logParams);

            return [
                'status' => $e->getResponseStatus(),
                'body' => $e->getResponseBody()
            ];
        }
    }
}
