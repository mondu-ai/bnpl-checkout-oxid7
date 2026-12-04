<?php

namespace OxidEsales\MonduPayment\Tests\Integration;

use OxidEsales\Eshop\Application\Model\Basket;
use OxidEsales\Eshop\Core\DatabaseProvider;
use OxidEsales\Eshop\Core\Registry;
use OxidEsales\Eshop\Application\Model\User;
use OxidEsales\MonduPayment\Controller\MonduWebhooksController;
use OxidEsales\MonduPayment\Core\CheckoutRecovery;
use OxidEsales\MonduPayment\Core\NetTerms;
use OxidEsales\MonduPayment\Core\PendingCheckout;
use OxidEsales\MonduPayment\Model\MonduPayment;
use PHPUnit\Framework\TestCase;

/**
 * Guards around the webhook recovery: a used order id, a missing table, another shop, a held lock; net terms for a
 * country without account terms; removing the old data privacy notice.
 *
 * Needs an OXID 7 shop with this module, see tests/Integration/README.md.
 */
class CheckoutRecoveryGuardsTest extends TestCase
{
    private static bool $shopLoaded = false;
    private array $cleanup = [];

    public static function setUpBeforeClass(): void
    {
        $bootstrap = getenv('OXID_BOOTSTRAP');
        if ($bootstrap && is_file($bootstrap)) {
            require_once $bootstrap;
            self::$shopLoaded = true;
        }
    }

    protected function setUp(): void
    {
        if (!self::$shopLoaded) {
            $this->markTestSkipped('OXID_BOOTSTRAP is not set, see tests/Integration/README.md');
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->cleanup as $cleanup) {
            $cleanup();
        }
        Registry::getSession()->deleteVariable('sess_challenge');
    }

    public function testUsedOrderIdIsRenewed(): void
    {
        $orderId = md5(uniqid('mondu-challenge', true));
        $db = DatabaseProvider::getDb();
        $db->execute("insert into oxorder (oxid, oxshopid, oxordernr) values (?, 1, ?)", [$orderId, random_int(100000000, 999999999)]);
        $this->cleanup[] = fn () => $db->execute('delete from oxorder where oxid = ?', [$orderId]);

        $session = Registry::getSession();
        $session->setVariable('sess_challenge', $orderId);

        // an order of another payment module (e.g. PayPal's temporary order) keeps its id
        PendingCheckout::renewUsedChallenge();
        $this->assertSame($orderId, $session->getVariable('sess_challenge'));

        $db->execute(
            "insert into oemondu_orders (oxid, oxid_order_id, order_uuid, order_state) values (?, ?, ?, 'confirmed')",
            [md5($orderId), $orderId, 'challenge-' . substr($orderId, 0, 20)]
        );
        $this->cleanup[] = fn () => $db->execute('delete from oemondu_orders where oxid_order_id = ?', [$orderId]);
        PendingCheckout::renewUsedChallenge();
        $renewed = $session->getVariable('sess_challenge');
        $this->assertNotEmpty($renewed);
        $this->assertNotSame($orderId, $renewed);

        // an unused id stays
        PendingCheckout::renewUsedChallenge();
        $this->assertSame($renewed, $session->getVariable('sess_challenge'));
    }

    public function testWebhookReadsTheBuyersBasketReservation(): void
    {
        $config = Registry::getConfig();
        $enabled = $config->getConfigParam('blPsBasketReservationEnabled');
        $config->setConfigParam('blPsBasketReservationEnabled', true);
        $session = Registry::getSession();
        $session->deleteVariable('basketReservationToken');
        $this->cleanup[] = function () use ($config, $enabled, $session) {
            $config->setConfigParam('blPsBasketReservationEnabled', $enabled);
            $session->deleteVariable('basketReservationToken');
        };

        // the webhook loads no storefront components, so no basket reservation is started before the restore
        $controller = oxNew(MonduWebhooksController::class);
        $controller->init();
        $this->assertNull($session->getVariable('basketReservationToken'));

        // a reservation loaded anyway is dropped by the restore
        $early = $session->getBasketReservations();
        $early->getReservations();
        $restore = new \ReflectionMethod(CheckoutRecovery::class, 'restoreSession');
        $restore->setAccessible(true);
        $restore->invoke(oxNew(CheckoutRecovery::class), [
            'language' => 0,
            'session' => ['basketReservationToken' => 'buyer-reservation-token'],
            'delivery_address_md5' => '',
        ], oxNew(User::class));

        $this->assertNotSame($early, $session->getBasketReservations());
        $this->assertSame('buyer-reservation-token', $session->getVariable('basketReservationToken'));
    }

    public function testMissingTableIsCreatedOnSave(): void
    {
        $db = DatabaseProvider::getDb();
        $backup = 'oemondu_pending_checkouts_backup_' . time();
        $db->execute('RENAME TABLE `' . PendingCheckout::TABLE_NAME . "` TO `{$backup}`");
        $this->cleanup[] = function () use ($db, $backup) {
            $db->execute('DROP TABLE IF EXISTS `' . PendingCheckout::TABLE_NAME . '`');
            $db->execute("RENAME TABLE `{$backup}` TO `" . PendingCheckout::TABLE_NAME . '`');
        };

        $pending = oxNew(PendingCheckout::class);
        $this->assertNull($pending->load('missing-table'));
        $this->assertNull($pending->getShopId('missing-table'));
        $pending->delete('missing-table');

        $uuid = 'e2e-' . md5(uniqid('', true));
        $pending->save($uuid, oxNew(Basket::class), '');
        $this->assertNotNull($pending->load($uuid));
    }

    public function testRecoveryRunsOnlyInTheShopOfTheCheckout(): void
    {
        $uuid = 'e2e-' . md5(uniqid('', true));
        oxNew(PendingCheckout::class)->save($uuid, oxNew(Basket::class), '');
        $db = DatabaseProvider::getDb();
        $db->execute('UPDATE `' . PendingCheckout::TABLE_NAME . '` SET `OXSHOPID` = 999 WHERE `ORDER_UUID` = ?', [$uuid]);
        $this->cleanup[] = fn () => oxNew(PendingCheckout::class)->delete($uuid);

        // returns before asking Mondu for the order
        $this->assertFalse(oxNew(CheckoutRecovery::class)->recover($uuid));
    }

    public function testRecoveryGivesUpWhenTheBuyerHoldsTheLock(): void
    {
        $uuid = 'e2e-' . md5(uniqid('', true));
        // the buyer's request, on another connection
        $config = Registry::getConfig();
        $pdo = new \PDO(
            'mysql:host=' . $config->getConfigParam('dbHost') . ';port=' . ($config->getConfigParam('dbPort') ?: 3306)
                . ';dbname=' . $config->getConfigParam('dbName'),
            $config->getConfigParam('dbUser'),
            $config->getConfigParam('dbPwd')
        );
        $pdo->query("SELECT GET_LOCK('oemondu_{$uuid}', 0)");
        $this->cleanup[] = fn () => $pdo->query("SELECT RELEASE_LOCK('oemondu_{$uuid}')");

        $recovery = new class extends CheckoutRecovery {
            public bool $ran = false;

            protected function recoverLocked(string $orderUuid): bool
            {
                $this->ran = true;
                return true;
            }
        };

        $start = microtime(true);
        $this->assertFalse($recovery->recover($uuid));
        $this->assertFalse($recovery->ran);
        $this->assertGreaterThan(25, microtime(true) - $start, 'waits for the lock first');
    }

    public function testNoTermsForACountryWithoutAccountTerms(): void
    {
        $netTerms = new class extends NetTerms {
            public function getConfiguredTerms(string $monduMethod): array
            {
                return [30, 60];
            }

            protected function getAccountTerms(string $monduMethod, bool $useCache = true): ?array
            {
                return $monduMethod === 'invoice' ? ['DE' => [30, 60], 'AT' => [30]] : null;
            }
        };

        $this->assertSame([30, 60], $netTerms->getAvailableTerms('invoice', 'DE'));
        $this->assertSame([30], $netTerms->getAvailableTerms('invoice', 'AT'));
        $this->assertSame([], $netTerms->getAvailableTerms('invoice', 'CH'));
        $this->assertNull($netTerms->pickTerm('invoice', 'CH', 30));
        // Mondu did not answer: the setting decides
        $this->assertSame([30, 60], $netTerms->getAvailableTerms('direct_debit', 'CH'));
    }

    public function testOnlyTheOldNoticeIsRemoved(): void
    {
        $notice = 'Hinweise zur Verarbeitung Ihrer personenbezogenen Daten durch die Mondu GmbH finden Sie '
            . '<a href=https://www.mondu.ai/de/datenschutzgrundverordnung-kaeufer/ target="_blank">hier</a>.';

        $this->assertSame('', MonduPayment::removePreviousNotice($notice));
        $this->assertSame(
            '<p>Zahlbar in 30 Tagen.</p>',
            MonduPayment::removePreviousNotice('<p>Zahlbar in 30 Tagen.</p><p>' . str_replace('href=', 'href="', str_replace('/ target', '/" target', $notice)) . '</p>')
        );
        $this->assertSame('Kauf auf Rechnung. Danke!', MonduPayment::removePreviousNotice("Kauf auf Rechnung. {$notice} Danke!"));
        $this->assertSame('Eigener Text', MonduPayment::removePreviousNotice('Eigener Text'));
        // without the notice nothing is trimmed or dropped, so the description is not saved again
        $unchanged = "<p>Eigener Text</p><p> </p>\n";
        $this->assertSame($unchanged, MonduPayment::removePreviousNotice($unchanged));
    }
}
