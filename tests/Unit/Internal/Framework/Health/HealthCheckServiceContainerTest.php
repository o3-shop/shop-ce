<?php

/**
 * This file is part of O3-Shop.
 *
 * O3-Shop is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, version 3.
 *
 * O3-Shop is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU
 * General Public License for more details.
 * You should have received a copy of the GNU General Public License
 * along with O3-Shop.  If not, see <http://www.gnu.org/licenses/>
 *
 * @copyright  Copyright (c) 2026 O3-Shop (https://www.o3-shop.com)
 * @license    https://www.gnu.org/licenses/gpl-3.0  GNU General Public License 3 (GPLv3)
 */

declare(strict_types=1);

namespace OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Health;

use OxidEsales\EshopCommunity\Internal\Container\ContainerFactory;
use OxidEsales\EshopCommunity\Internal\Framework\Health\Check\DatabaseCheck;
use OxidEsales\EshopCommunity\Internal\Framework\Health\Check\FilesystemCheck;
use OxidEsales\EshopCommunity\Internal\Framework\Health\Check\MailCheck;
use OxidEsales\EshopCommunity\Internal\Framework\Health\Check\ShopCheck;
use OxidEsales\EshopCommunity\Internal\Framework\Health\HealthCheckServiceInterface;
use OxidEsales\EshopCommunity\Internal\Framework\Health\HealthReport;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Service\ServiceProviderInterface;

/**
 * Wiring test against the real container and test database.
 */
class HealthCheckServiceContainerTest extends TestCase
{
    public function testContainerProvidesTheCoreChecksAndTheyPass(): void
    {
        $service = ContainerFactory::getInstance()->getContainer()->get(HealthCheckServiceInterface::class);

        /** @var ServiceProviderInterface $checks */
        $checks = (new \ReflectionProperty($service, 'checks'))->getValue($service);
        // modules may add more checks
        foreach ([DatabaseCheck::class, FilesystemCheck::class, MailCheck::class, ShopCheck::class] as $serviceId) {
            $this->assertArrayHasKey($serviceId, $checks->getProvidedServices());
        }

        $report = $service->check();
        $this->assertSame('ok', $report->checks['database']);
        $this->assertSame('ok', $report->checks['filesystem']);
        $this->assertArrayHasKey('shop', $report->checks);
        $this->assertNotSame(HealthReport::FAIL, $report->status);
    }
}
