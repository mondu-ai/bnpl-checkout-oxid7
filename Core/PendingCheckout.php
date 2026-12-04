<?php

namespace OxidEsales\MonduPayment\Core;

use OxidEsales\Eshop\Application\Model\Basket;
use OxidEsales\Eshop\Application\Model\BasketItem;
use OxidEsales\Eshop\Core\DatabaseProvider;
use OxidEsales\Eshop\Core\Registry;

/**
 * Checkout state of a Mondu order that is not placed in OXID yet.
 *
 * The OXID order is normally placed when the buyer comes back from the hosted checkout. When the buyer closes
 * the tab before that, the basket and the checkout choices stored here let the order/authorized webhook place
 * the order (see CheckoutRecovery).
 */
class PendingCheckout
{
    public const TABLE_NAME = 'oemondu_pending_checkouts';

    /** Session variables the order is placed with. */
    public const SESSION_VARIABLES = [
        'usr', 'paymentid', 'sShipSet', 'deladrid', 'dynvalue', 'ordrem', 'sess_challenge',
        // the stock the buyer reserved, when basket reservations are on (BasketReservation)
        'basketReservationToken',
    ];

    /** Entries the webhook did not need are removed after this time. */
    protected const MAX_AGE_DAYS = 7;

    public static function createTable(): void
    {
        DatabaseProvider::getDb()->execute(
            "CREATE TABLE IF NOT EXISTS `" . self::TABLE_NAME . "` (
                `ORDER_UUID` VARCHAR(36) NOT NULL,
                `OXSHOPID` INT NOT NULL DEFAULT 1,
                `OXLANG` INT NOT NULL DEFAULT 0,
                `BASKET` MEDIUMTEXT NOT NULL,
                `SESSION_DATA` TEXT NOT NULL,
                `DELIVERY_ADDRESS_MD5` VARCHAR(255) NOT NULL DEFAULT '',
                `CREATED_AT` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`ORDER_UUID`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;"
        );
    }

    /**
     * Stores the basket and checkout choices of the session for the new Mondu order.
     */
    public function save(string $orderUuid, Basket $basket, string $deliveryAddressMd5): void
    {
        $session = Registry::getSession();
        $variables = [];
        foreach (self::SESSION_VARIABLES as $name) {
            $variables[$name] = $session->getVariable($name);
        }

        $this->write(function () use ($orderUuid, $basket, $deliveryAddressMd5, $variables) {
            $this->insert($orderUuid, $basket, $deliveryAddressMd5, $variables);
        });
    }

    protected function insert(string $orderUuid, Basket $basket, string $deliveryAddressMd5, array $variables): void
    {
        $db = DatabaseProvider::getDb();
        $db->execute(
            "DELETE FROM `" . self::TABLE_NAME . "` WHERE `CREATED_AT` < NOW() - INTERVAL " . self::MAX_AGE_DAYS . " DAY"
        );
        $db->execute(
            "REPLACE INTO `" . self::TABLE_NAME . "`
                (`ORDER_UUID`, `OXSHOPID`, `OXLANG`, `BASKET`, `SESSION_DATA`, `DELIVERY_ADDRESS_MD5`)
             VALUES (?, ?, ?, ?, ?, ?)",
            [
                $orderUuid,
                (int) Registry::getConfig()->getShopId(),
                (int) Registry::getLang()->getBaseLanguage(),
                base64_encode(serialize($basket)),
                json_encode($variables),
                $deliveryAddressMd5,
            ]
        );
    }

    /**
     * @return array{shop_id: int, language: int, basket: ?Basket, session: array, delivery_address_md5: string}|null
     */
    public function load(string $orderUuid): ?array
    {
        try {
            $row = DatabaseProvider::getDb(DatabaseProvider::FETCH_MODE_ASSOC)->getRow(
                "SELECT * FROM `" . self::TABLE_NAME . "` WHERE `ORDER_UUID` = ?",
                [$orderUuid]
            );
        } catch (\Throwable $e) {
            // the table is missing until the module is activated again after an update
            return null;
        }
        if (!$row) {
            return null;
        }
        $row = array_change_key_case($row, CASE_UPPER);

        // the classes must be loaded through oxNew before unserialize, like Session::getBasket() does
        oxNew(BasketItem::class);
        $emptyBasket = oxNew(Basket::class);
        $basket = unserialize(base64_decode($row['BASKET']));

        return [
            'shop_id' => (int) $row['OXSHOPID'],
            'language' => (int) $row['OXLANG'],
            'basket' => $basket instanceof $emptyBasket ? $basket : null,
            'session' => json_decode($row['SESSION_DATA'], true) ?: [],
            'delivery_address_md5' => (string) $row['DELIVERY_ADDRESS_MD5'],
        ];
    }

    public function getShopId(string $orderUuid): ?int
    {
        try {
            $shopId = DatabaseProvider::getDb()->getOne(
                "SELECT `OXSHOPID` FROM `" . self::TABLE_NAME . "` WHERE `ORDER_UUID` = ?",
                [$orderUuid]
            );
        } catch (\Throwable $e) {
            return null;
        }

        return $shopId ? (int) $shopId : null;
    }

    public function delete(string $orderUuid): void
    {
        $this->write(function () use ($orderUuid) {
            DatabaseProvider::getDb()->execute(
                "DELETE FROM `" . self::TABLE_NAME . "` WHERE `ORDER_UUID` = ?",
                [$orderUuid]
            );
        });
    }

    /**
     * The table is created on activation. A shop updated without activating the module again does not have it
     * yet: it is created here, and if that fails too the checkout goes on without the recovery.
     */
    protected function write(callable $query): void
    {
        try {
            $query();
            return;
        } catch (\Throwable $e) {
        }

        try {
            self::createTable();
            $query();
        } catch (\Throwable $e) {
            Registry::getLogger()->error('MonduPendingCheckout: ' . $e->getMessage());
        }
    }

    /**
     * Starts a new order id for the session when the current one belongs to an order placed for a Mondu order.
     * This happens when the webhook placed the order (see CheckoutRecovery) and the buyer orders again in the
     * same session: OXID would take the new order for the placed one. Orders of other payment modules are left
     * alone, e.g. PayPal keeps its temporary order under the session's order id on purpose.
     */
    public static function renewUsedChallenge(): void
    {
        $session = Registry::getSession();
        $challenge = $session->getVariable('sess_challenge');
        if ($challenge && DatabaseProvider::getDb()->getOne('SELECT 1 FROM `oemondu_orders` WHERE `OXID_ORDER_ID` = ?', [$challenge])) {
            $session->setVariable('sess_challenge', Registry::getUtilsObject()->generateUID());
        }
    }

    /**
     * Serializes placing the order for one Mondu order: the returning buyer and the webhook can arrive at
     * the same time.
     */
    public static function lock(string $orderUuid, int $timeoutSeconds = 30): bool
    {
        return (bool) DatabaseProvider::getDb()->getOne('SELECT GET_LOCK(?, ?)', [self::lockName($orderUuid), $timeoutSeconds]);
    }

    public static function unlock(string $orderUuid): void
    {
        DatabaseProvider::getDb()->getOne('SELECT RELEASE_LOCK(?)', [self::lockName($orderUuid)]);
    }

    /**
     * OXID id of the order placed for the Mondu order, null when there is none yet.
     */
    public static function getPlacedOrderId(string $orderUuid): ?string
    {
        $orderId = DatabaseProvider::getDb()->getOne(
            'SELECT `OXID_ORDER_ID` FROM `oemondu_orders` WHERE `ORDER_UUID` = ?',
            [$orderUuid]
        );

        return $orderId ?: null;
    }

    protected static function lockName(string $orderUuid): string
    {
        return 'oemondu_' . $orderUuid;
    }
}
