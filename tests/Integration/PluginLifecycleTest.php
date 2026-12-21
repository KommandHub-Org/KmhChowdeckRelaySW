<?php

declare(strict_types=1);

namespace Kommandhub\ChowdeckRelaySW\Tests\Integration;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Plugin\PluginEntity;
use Shopware\Core\Framework\Plugin\PluginLifecycleService;
use Shopware\Core\Framework\Test\TestCaseBase\KernelLifecycleManager;
use Shopware\Core\Framework\Test\TestCaseBase\KernelTestBehaviour;

/**
 * No surrounding transaction: creating and dropping tables commits it anyway.
 */
#[CoversNothing]
#[Group('kernel')]
class PluginLifecycleTest extends TestCase
{
    use KernelTestBehaviour;

    private const INSTALLED = ['tables' => 2, 'flows' => 3, 'mailTypes' => 3, 'shippingMethods' => 1, 'activeShippingMethods' => 0];

    protected function tearDown(): void
    {
        if ($this->plugin()->getInstalledAt() === null) {
            $this->install();
        }
    }

    public function testUninstallKeepsOrRemovesDataAndAReinstallRestoresIt(): void
    {
        static::assertSame(self::INSTALLED, $this->state());
        $this->connection()->executeStatement("UPDATE `shipping_method` SET `active` = 1 WHERE `technical_name` = 'kmh_chowdeck_relay'");

        $this->uninstall(true);
        static::assertSame(self::INSTALLED, $this->state(), 'keeping user data only switches the shipping method off');
        $this->install();
        static::assertSame(self::INSTALLED, $this->state());

        $this->uninstall(false);
        static::assertSame(['tables' => 0, 'flows' => 0, 'mailTypes' => 0, 'shippingMethods' => 1, 'activeShippingMethods' => 0], $this->state());
        $this->install();
        static::assertSame(self::INSTALLED, $this->state());
    }

    private function uninstall(bool $keepUserData): void
    {
        static::getContainer()->get(PluginLifecycleService::class)->uninstallPlugin($this->plugin(), Context::createDefaultContext(), $keepUserData);
        KernelLifecycleManager::bootKernel();
    }

    private function install(): void
    {
        $service = static::getContainer()->get(PluginLifecycleService::class);
        $service->installPlugin($this->plugin(), Context::createDefaultContext());
        $service->activatePlugin($this->plugin(), Context::createDefaultContext());
        KernelLifecycleManager::bootKernel();
    }

    private function plugin(): PluginEntity
    {
        $criteria = (new Criteria())->addFilter(new EqualsFilter('name', 'KmhChowdeckRelaySW'));
        $plugin = static::getContainer()->get('plugin.repository')->search($criteria, Context::createDefaultContext())->getEntities()->first();
        static::assertInstanceOf(PluginEntity::class, $plugin);

        return $plugin;
    }

    private function connection(): Connection
    {
        return static::getContainer()->get(Connection::class);
    }

    /**
     * @return array<string, int>
     */
    private function state(): array
    {
        return array_map(fn (string $sql): int => (int)$this->connection()->fetchOne($sql), [
            'tables' => "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE 'kmh\\_chowdeck\\_%'",
            'flows' => "SELECT COUNT(*) FROM `flow` WHERE `event_name` LIKE 'kmh\\_chowdeck.%'",
            'mailTypes' => "SELECT COUNT(*) FROM `mail_template_type` WHERE `technical_name` LIKE 'kmh\\_chowdeck\\_%'",
            'shippingMethods' => "SELECT COUNT(*) FROM `shipping_method` WHERE `technical_name` = 'kmh_chowdeck_relay'",
            'activeShippingMethods' => "SELECT COUNT(*) FROM `shipping_method` WHERE `technical_name` = 'kmh_chowdeck_relay' AND `active` = 1",
        ]);
    }
}
