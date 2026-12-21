<?php

declare(strict_types=1);

namespace Kommandhub\ChowdeckRelaySW\Tests\Integration;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Test\TestCaseBase\AdminFunctionalTestBehaviour;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\Response;

#[CoversNothing]
#[Group('kernel')]
class DeliveryPermissionTest extends TestCase
{
    use AdminFunctionalTestBehaviour;
    use DeliveryFixture;

    public function testViewersCannotActOnADeliveryAndEditorsCan(): void
    {
        // Already delivered, so an allowed action stops before calling Chowdeck.
        $id = $this->createDelivery(['status' => 'completed'])['id'];
        $answers = ['request' => 'not_requestable', 'refresh' => 'not_requested', 'cancel' => 'not_cancellable'];

        $viewer = $this->getBrowser(true, [], ['kmh_chowdeck_delivery:read']);

        foreach (array_keys($answers) as $action) {
            static::assertSame(Response::HTTP_FORBIDDEN, $this->act($viewer, $id, $action)->getStatusCode(), $action);
        }

        $this->resetBrowser();
        $editor = $this->getBrowser(true, [], ['kmh_chowdeck_delivery:read', 'kmh_chowdeck_delivery:update']);

        foreach ($answers as $action => $reason) {
            $response = $this->act($editor, $id, $action);
            static::assertSame(Response::HTTP_OK, $response->getStatusCode(), $action);
            static::assertSame($reason, json_decode((string)$response->getContent(), true)['reason'], $action);
        }
    }

    private function act(KernelBrowser $browser, string $id, string $action): Response
    {
        $browser->jsonRequest('POST', '/api/_action/kmh-chowdeck/delivery/' . $id . '/' . $action);

        return $browser->getResponse();
    }
}
