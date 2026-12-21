<?php

declare(strict_types=1);

namespace Kommandhub\ChowdeckRelaySW\Tests\Integration;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Kommandhub\ChowdeckRelaySW\Core\Content\Delivery\DeliveryEntity;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;

#[CoversNothing]
#[Group('kernel')]
class DeliveryStorageTest extends TestCase
{
    use IntegrationTestBehaviour;
    use DeliveryFixture;

    public function testEveryValueSurvivesTheDatabaseAndGoesWithTheOrder(): void
    {
        $context = Context::createDefaultContext();
        $ids = $this->createDelivery([
            'status' => 'preparing',
            'feeId' => 39710,
            'quotedAmount' => 3900.5,
            'chargedAmount' => 4200.0,
            'currency' => 'NGN',
            'reference' => 'kmh-storage',
            'chowdeckId' => 98765,
            'trackingUrl' => 'https://track.chowdeck.com/x',
            'deliveryPin' => 9999,
            'rider' => ['name' => 'Tunde', 'phone' => '+2348011111111'],
            'requestedAt' => new \DateTimeImmutable('2026-12-21 10:00:00 UTC'),
        ]);
        $repository = static::getContainer()->get('kmh_chowdeck_delivery.repository');

        $delivery = $repository->search(new Criteria([$ids['id']]), $context)->getEntities()->first();

        static::assertInstanceOf(DeliveryEntity::class, $delivery);
        static::assertSame($ids['orderId'], $delivery->getOrderId());
        static::assertSame($ids['orderDeliveryId'], $delivery->getOrderDeliveryId());
        static::assertSame('preparing', $delivery->getStatus());
        static::assertSame(39710, $delivery->getFeeId());
        static::assertSame(3900.5, $delivery->getQuotedAmount());
        static::assertSame(4200.0, $delivery->getChargedAmount());
        static::assertSame('NGN', $delivery->getCurrency());
        static::assertSame('kmh-storage', $delivery->getReference());
        static::assertSame(98765, $delivery->getChowdeckId());
        static::assertSame('https://track.chowdeck.com/x', $delivery->getTrackingUrl());
        static::assertSame(9999, $delivery->getDeliveryPin());
        static::assertSame(['name' => 'Tunde', 'phone' => '+2348011111111'], $delivery->getRider());
        static::assertSame('2026-12-21T10:00:00+00:00', $delivery->getRequestedAt()?->format(\DATE_ATOM));
        static::assertNull($delivery->getRefundAmount());

        static::getContainer()->get('order.repository')->delete([['id' => $ids['orderId']]], $context);

        static::assertSame(0, $repository->searchIds(new Criteria([$ids['id']]), $context)->getTotal());
    }

    public function testOneReferenceBelongsToOneDelivery(): void
    {
        $this->createDelivery(['reference' => 'kmh-twice']);

        $this->expectException(UniqueConstraintViolationException::class);

        $this->createDelivery(['reference' => 'kmh-twice']);
    }
}
