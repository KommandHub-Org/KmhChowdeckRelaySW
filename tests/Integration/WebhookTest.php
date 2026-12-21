<?php

declare(strict_types=1);

namespace Kommandhub\ChowdeckRelaySW\Tests\Integration;

use Doctrine\DBAL\Connection;
use Kommandhub\ChowdeckRelaySW\Setting\Service\Config;
use Kommandhub\ChowdeckRelaySW\Webhook\Message\ChowdeckWebhookHandler;
use Kommandhub\ChowdeckRelaySW\Webhook\Message\ChowdeckWebhookMessage;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Test\TestCaseBase\KernelLifecycleManager;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\HttpFoundation\Response;

#[CoversNothing]
#[Group('kernel')]
class WebhookTest extends TestCase
{
    use IntegrationTestBehaviour;
    use DeliveryFixture;

    private const SECRET = 'test-only-webhook-secret';

    public function testSignedWebhookUpdatesTheOrderOnceAndARepeatIsIgnored(): void
    {
        static::getContainer()->get(SystemConfigService::class)->set(Config::KEY . 'webhookSecret', self::SECRET);
        $connection = static::getContainer()->get(Connection::class);
        $ids = $this->createDelivery(['status' => 'preparing', 'reference' => 'kmh-webhook']);
        $body = json_encode(['category' => 'order.picked', 'payload' => ['reference' => 'kmh-webhook', 'status' => 'picked']], \JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha256', $body, self::SECRET);

        $this->assertAnswer(Response::HTTP_UNAUTHORIZED, 'invalid_signature', $this->send($body, 'wrong'));
        $this->assertAnswer(Response::HTTP_UNAUTHORIZED, 'invalid_signature', $this->send($body . ' ', $signature));
        static::assertSame([], $this->eventIds($connection));

        $this->assertAnswer(Response::HTTP_OK, 'accepted', $this->send($body, $signature));
        $this->assertAnswer(Response::HTTP_OK, 'duplicate', $this->send($body, $signature));
        $events = $this->eventIds($connection);
        static::assertCount(1, $events);

        static::getContainer()->get(ChowdeckWebhookHandler::class)(new ChowdeckWebhookMessage($events[0]));

        static::assertSame('picked_up', $connection->fetchOne('SELECT `status` FROM `kmh_chowdeck_delivery` WHERE `id` = ?', [Uuid::fromHexToBytes($ids['id'])]));
        static::assertSame('shipped', $connection->fetchOne(
            'SELECT s.`technical_name` FROM `order_delivery` d JOIN `state_machine_state` s ON s.`id` = d.`state_id` WHERE d.`id` = ?',
            [Uuid::fromHexToBytes($ids['orderDeliveryId'])],
        ));
        $event = $connection->fetchAssociative('SELECT `processed_at`, `error` FROM `kmh_chowdeck_webhook_event`');
        static::assertIsArray($event);
        static::assertNotNull($event['processed_at']);
        static::assertNull($event['error']);
    }

    private function send(string $body, string $signature): Response
    {
        $browser = KernelLifecycleManager::createBrowser(static::getKernel());
        $browser->request('POST', $_SERVER['APP_URL'] . '/kmh-chowdeck/webhook/default', [], [], ['HTTP_X_CHOWDECK_SIGNATURE' => $signature, 'CONTENT_TYPE' => 'application/json'], $body);

        return $browser->getResponse();
    }

    private function assertAnswer(int $code, string $status, Response $response): void
    {
        static::assertSame($code, $response->getStatusCode(), substr((string)$response->getContent(), 0, 1000));
        static::assertSame(json_encode(['status' => $status]), $response->getContent());
    }

    /**
     * @return list<string>
     */
    private function eventIds(Connection $connection): array
    {
        return $connection->fetchFirstColumn('SELECT LOWER(HEX(`id`)) FROM `kmh_chowdeck_webhook_event`');
    }
}
