<?php

namespace OxidEsales\MonduPayment\Core;

use OxidEsales\Eshop\Core\Registry;
use OxidEsales\EshopCommunity\Core\Di\ContainerFacade;
use OxidEsales\MonduPayment\Settings\Service\ModuleSettingsServiceInterface;

class Config
{
    protected const API_URL = 'https://api.mondu.ai/api/v1';
    protected const SANDBOX_API_URL = 'https://api.demo.mondu.ai/api/v1';
    protected const LOCAL_API_URL = 'http://localhost:3000/api/v1';
    protected const LOGO_URL = 'https://checkout.mondu.ai/logo.svg';

    public const MODULE_ID = 'oemondu';

    private ?ModuleSettingsServiceInterface $moduleSettings = null;

    public function isSandbox()
    {
        return $this->getModuleSettings()->isSandbox();
    }

    public function getBaseApiUrl()
    {
        return $this->isSandbox() ? self::SANDBOX_API_URL : self::API_URL;
    }

    public function getApiUrl($url = '')
    {
        return $this->getBaseApiUrl() . '/' . $url;
    }

    public function getApiToken($shopId = null)
    {
        return $this->getModuleSettings()->getApiToken();
    }

    public function getModuleName()
    {
        return 'oxid';
    }

    public function getModuleVersion()
    {
        $moduleData = $this->getModuleData();

        if ($moduleData) {
            return $moduleData['version'];
        }

        return '';
    }

    public function getShopVersion()
    {
        return oxNew(\OxidEsales\EshopCommunity\Core\ShopVersion::class)::getVersion();
    }

    public function getWebhooksSecret($shopId = null)
    {
        return Registry::getConfig()->getShopConfVar(
            'oemonduWebhookSecret',
            $shopId,
            self::MODULE_ID
        );
    }

    public function setWebhooksSecret($webhookSecret, $shopId)
    {
        Registry::getConfig()->saveShopConfVar(
            'str',
            'oemonduWebhookSecret',
            $webhookSecret,
            $shopId,
            self::MODULE_ID
        );
    }

    public function getIsMerchantIdentified($shopId = null)
    {
        return Registry::getConfig()->getShopConfVar('oemonduIsMerchantIdentified', $shopId, self::MODULE_ID);
    }

    public function setIsMerchantIdentified($isMerchantIdentified, $shopId = null)
    {
        Registry::getConfig()->saveShopConfVar(
            'bool',
            'oemonduIsMerchantIdentified',
            $isMerchantIdentified,
            $shopId,
            self::MODULE_ID
        );
    }

    public function getMonduLogo()
    {
        return self::LOGO_URL;
    }

    public function isLoggingEnabled($shopId = null)
    {
        return $this->getModuleSettings()->isLoggingEnabled();
    }

    protected function getModuleData()
    {
        $module = oxNew(\OxidEsales\Eshop\Core\Module\Module::class);

        if ($module->load('oemondu')) {
            return $module->getModuleData();
        }

        return null;
    }

    /**
     * The settings service is looked up on first use, so that creating a Config does not fail while the
     * module is being deactivated and its services are gone from the container.
     */
    protected function getModuleSettings(): ModuleSettingsServiceInterface
    {
        return $this->moduleSettings ??= $this->getService(ModuleSettingsServiceInterface::class);
    }

    protected function getService(string $id): object
    {
        return ContainerFacade::get($id);
    }
}
