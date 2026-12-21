<?php

declare(strict_types=1);

namespace Kommandhub\ChowdeckRelaySW\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Kommandhub\ChowdeckRelaySW\Delivery\DeliveryException;
use Kommandhub\ChowdeckRelaySW\Delivery\Service\DeliveryService;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Test\TestCaseBase\BasicTestDataBehaviour;
use Shopware\Core\Framework\Test\TestCaseBase\KernelTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * No surrounding transaction: a second connection has to see the delivery.
 */
#[CoversNothing]
#[Group('kernel')]
class RequestLockTest extends TestCase
{
    use KernelTestBehaviour;
    use BasicTestDataBehaviour;
    use DeliveryFixture;

    public function testSecondRequestWaitsForTheFirstAndIsThenRefused(): void
    {
        $context = Context::createDefaultContext();
        $service = static::getContainer()->get(DeliveryService::class);
        $connection = static::getContainer()->get(Connection::class);
        $first = DriverManager::getConnection($connection->getParams());
        $ids = $this->createDelivery();
        $id = ['id' => Uuid::fromHexToBytes($ids['id'])];

        try {
            $connection->executeStatement('SET SESSION innodb_lock_wait_timeout = 1');
            // Another click is in the middle of requesting the rider.
            $first->beginTransaction();
            $first->fetchOne('SELECT `status` FROM `kmh_chowdeck_delivery` WHERE `id` = :id FOR UPDATE', $id);

            try {
                $service->request($ids['id'], false, $context);
                static::fail('The second request did not wait for the first one.');
            } catch (LockWaitTimeoutException) {
            }

            $first->executeStatement("UPDATE `kmh_chowdeck_delivery` SET `status` = 'preparing' WHERE `id` = :id", $id);
            $first->commit();

            $this->expectExceptionObject(DeliveryException::notRequestable('preparing'));
            $service->request($ids['id'], false, $context);
        } finally {
            $first->close();
            $connection->executeStatement('SET SESSION innodb_lock_wait_timeout = DEFAULT');
            static::getContainer()->get('order.repository')->delete([['id' => $ids['orderId']]], $context);
        }
    }
}
