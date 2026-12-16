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
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with O3-Shop.  If not, see <http://www.gnu.org/licenses/>
 *
 * @copyright  Copyright (c) 2022 OXID eSales AG (https://www.oxid-esales.com)
 * @copyright  Copyright (c) 2025 O3-Shop (https://www.o3-shop.com)
 * @license    https://www.gnu.org/licenses/gpl-3.0  GNU General Public License 3 (GPLv3)
 */

declare(strict_types=1);

namespace OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Logger;

use OxidEsales\EshopCommunity\Internal\Framework\Logger\PhpErrorSyslogRegistrar;
use PHPUnit\Framework\TestCase;

class PhpErrorSyslogRegistrarTest extends TestCase
{
    private $previousHandler;

    protected function setUp(): void
    {
        $this->previousHandler = $this->currentHandler();
    }

    protected function tearDown(): void
    {
        PhpErrorSyslogRegistrar::register([]);
        for ($i = 0; $i < 5 && $this->currentHandler() !== $this->previousHandler; $i++) {
            restore_error_handler();
        }
    }

    private function currentHandler(): ?callable
    {
        $handler = set_error_handler(static fn () => false);
        restore_error_handler();

        return $handler;
    }

    public function testNothingIsRegisteredWithoutHost(): void
    {
        $before = $this->currentHandler();

        PhpErrorSyslogRegistrar::register([]);

        $this->assertSame($before, $this->currentHandler());
        $this->assertFalse(PhpErrorSyslogRegistrar::isFileLogSwitchedOff());
    }

    public function testNothingIsRegisteredIfPhpErrorsAreOff(): void
    {
        $before = $this->currentHandler();

        PhpErrorSyslogRegistrar::register(['host' => '127.0.0.1', 'phpErrors' => '0', 'file' => '0']);

        $this->assertSame($before, $this->currentHandler());
        $this->assertTrue(PhpErrorSyslogRegistrar::isFileLogSwitchedOff());
    }

    public function testErrorHandlerIsRegisteredAndFileLogStaysOnByDefault(): void
    {
        $before = $this->currentHandler();

        PhpErrorSyslogRegistrar::register(['host' => '127.0.0.1']);

        $this->assertNotSame($before, $this->currentHandler());
        $this->assertFalse(PhpErrorSyslogRegistrar::isFileLogSwitchedOff());
    }

    public function testFileLogIsNotSwitchedOffIfSyslogCannotBeSetUp(): void
    {
        $previous = ini_set('error_log', '/dev/null');
        try {
            PhpErrorSyslogRegistrar::register(['host' => '127.0.0.1', 'file' => '0', 'facility' => 'nonsense']);
        } finally {
            ini_set('error_log', $previous === false ? '' : $previous);
        }

        $this->assertFalse(PhpErrorSyslogRegistrar::isFileLogSwitchedOff());
    }
}
