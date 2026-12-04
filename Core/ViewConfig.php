<?php

namespace OxidEsales\MonduPayment\Core;

use OxidEsales\EshopCommunity\Internal\Framework\Module\Facade\ModuleSettingServiceInterface;
use \OxidEsales\MonduPayment\Core\Config;
use OxidEsales\MonduPayment\Core\NetTerms;
use OxidEsales\Eshop\Core\Registry;
use OxidEsales\MonduPayment\Core\Utils\MonduHelper;
use OxidEsales\MonduPayment\Model\MonduPayment;

class ViewConfig extends ViewConfig_parent
{
	/**
	 * Config is created on first use: the view config is also built while the module is being
	 * deactivated, when the module services are no longer in the container.
	 */
	protected $_config = null;

	/** Languages the payment method logos exist in; others get the English ones. */
	protected const LOGO_LANGUAGES = ['de', 'en', 'nl'];

	/**
	 * Logo of a Mondu payment method in the shop language, or the general Mondu logo.
	 */
	public function getMonduLogo($paymentId = null)
	{
		$method = $paymentId ? MonduPayment::getMonduPaymentMethodFromPaymentId($paymentId) : null;
		if (!$method || empty($method['logo'])) {
			return $this->getMonduConfig()->getMonduLogo();
		}

		$language = Registry::getLang()->getLanguageAbbr();
		if (!in_array($language, self::LOGO_LANGUAGES, true)) {
			$language = 'en';
		}

		return $this->getModuleUrl('oemondu', 'images/' . $language . '/' . $method['logo']);
	}

	protected function getMonduConfig(): Config
	{
		return $this->_config ??= oxNew(Config::class);
	}

	/**
	 * Net terms the buyer can choose for the Mondu payment method, for the billing country of the user.
	 *
	 * @return int[]
	 */
	public function getMonduNetTerms($paymentId): array
	{
		$method = MonduPayment::getMonduPaymentMethodFromPaymentId($paymentId);
		if (!$method) {
			return [];
		}

		return oxNew(NetTerms::class)->getAvailableTerms($method['mondu_payment_method'], $this->getUserCountryCode());
	}

	/**
	 * Term preselected in the payment form: the buyer's earlier choice, otherwise the first one.
	 */
	public function getMonduSelectedNetTerm($paymentId): ?int
	{
		$method = MonduPayment::getMonduPaymentMethodFromPaymentId($paymentId);
		if (!$method) {
			return null;
		}

		$netTerms = oxNew(NetTerms::class);

		return $netTerms->pickTerm($method['mondu_payment_method'], $this->getUserCountryCode(), $netTerms->getRequestedTerm($paymentId));
	}

	public function getMonduNetTermField($paymentId): string
	{
		return NetTerms::FORM_FIELD_PREFIX . $paymentId;
	}

	protected function getUserCountryCode(): ?string
	{
		$user = $this->getUser();
		if (!$user) {
			return null;
		}

		$code = oxNew(\OxidEsales\Eshop\Application\Model\Country::class)->getCodeById($user->getFieldData('oxuser__oxcountryid'));

		return $code ?: null;
	}

	public function isMonduPayment($paymentId)
	{
		return MonduHelper::isMonduPayment($paymentId);
	}

	/** @var bool|null whether the decline notice is shown on this page */
	protected $_monduDeclinedNotice = null;

	/**
	 * True on the first Mondu payment method after Mondu declined the order, so the payment page shows the
	 * notice once. The flag is cleared, the notice is not shown again on the next page.
	 */
	public function getMonduDeclinedNotice(): bool
	{
		if ($this->_monduDeclinedNotice !== null) {
			return false;
		}

		$session = Registry::getSession();
		$this->_monduDeclinedNotice = (bool) $session->getVariable(\OxidEsales\MonduPayment\Controller\DeclinedController::SESSION_DECLINED);
		$session->deleteVariable(\OxidEsales\MonduPayment\Controller\DeclinedController::SESSION_DECLINED);

		return $this->_monduDeclinedNotice;
	}
}
