<?php

declare(strict_types=1);

namespace Kommandhub\ChowdeckRelaySW\Tests\Integration;

use Shopware\Core\Checkout\Cart\Price\Struct\CalculatedPrice;
use Shopware\Core\Checkout\Cart\Tax\Struct\CalculatedTaxCollection;
use Shopware\Core\Checkout\Cart\Tax\Struct\TaxRuleCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryStates;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Test\Integration\Builder\Order\OrderBuilder;
use Shopware\Core\Test\Stub\Framework\IdsCollection;
use Shopware\Core\Test\TestDefaults;

/**
 * Stores a real order with one delivery and the Chowdeck delivery that
 * belongs to it.
 */
trait DeliveryFixture
{
    /**
     * @param array<string, mixed> $data
     *
     * @return array{id: string, orderId: string, orderDeliveryId: string}
     */
    private function createDelivery(array $data = []): array
    {
        $ids = new IdsCollection();
        $number = Uuid::randomHex();
        $context = Context::createDefaultContext();

        $order = (new OrderBuilder($ids, $number))
            ->addAddress('billing_address', ['id' => $ids->get('billing_address'), 'country' => ['id' => $this->getValidCountryId()], 'salutationId' => $this->getValidSalutationId()])
            ->add('deliveries', [[
                'id' => $ids->get('order-delivery'),
                'stateId' => $this->getStateMachineState(OrderDeliveryStates::STATE_MACHINE, OrderDeliveryStates::STATE_OPEN),
                'shippingMethodId' => $this->getValidShippingMethodId(),
                'shippingOrderAddressId' => $ids->get('billing_address'),
                'shippingDateEarliest' => new \DateTimeImmutable(),
                'shippingDateLatest' => new \DateTimeImmutable(),
                'shippingCosts' => new CalculatedPrice(3900.0, 3900.0, new CalculatedTaxCollection(), new TaxRuleCollection()),
            ]])
            ->build();
        static::getContainer()->get('order.repository')->create([$order], $context);

        static::getContainer()->get('kmh_chowdeck_delivery.repository')->create([array_merge([
            'id' => $ids->get('delivery'),
            'orderId' => $ids->get($number),
            'orderDeliveryId' => $ids->get('order-delivery'),
            'salesChannelId' => TestDefaults::SALES_CHANNEL,
            'status' => 'quoted',
        ], $data)], $context);

        return ['id' => $ids->get('delivery'), 'orderId' => $ids->get($number), 'orderDeliveryId' => $ids->get('order-delivery')];
    }
}
