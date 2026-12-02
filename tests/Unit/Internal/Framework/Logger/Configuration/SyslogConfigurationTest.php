<?php

/**
 * This file is part of O3-Shop.
 *
 * O3-Shop is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, version 3.
 *
 * O3-Shop is distributed in the hope that it will be useful, but
 * WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU
 * General Public License for more details.
 * You should have received a copy of the GNU General Public License
 * along with O3-Shop.  If not, see <http://www.gnu.org/licenses/>
 *
 * @copyright  Copyright (c) 2022 OXID eSales AG (https://www.oxid-esales.com)
 * @copyright  Copyright (c) 2022 O3-Shop (https://www.o3-shop.com)
 * @license    https://www.gnu.org/licenses/gpl-3.0  GNU General Public License 3 (GPLv3)
 */

declare(strict_types=1);

namespace OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Logger\Configuration;

use OxidEsales\EshopCommunity\Internal\Framework\Logger\Configuration\SyslogConfiguration;
use PHPUnit\Framework\TestCase;

class SyslogConfigurationTest extends TestCase
{
    public function testDisabledWithoutHost(): void
    {
        $this->assertFalse(SyslogConfiguration::fromArray([])->isEnabled());
        $this->assertFalse(SyslogConfiguration::fromArray(['host' => '  '])->isEnabled());
    }

    public function testDefaults(): void
    {
        $configuration = SyslogConfiguration::fromArray(['host' => 'syslog.local', 'port' => '', 'level' => '']);

        $this->assertTrue($configuration->isEnabled());
        $this->assertSame(514, $configuration->getPort());
        $this->assertSame('udp', $configuration->getTransport());
        $this->assertSame('o3shop', $configuration->getIdent());
        $this->assertSame('local0', $configuration->getFacility());
        $this->assertNull($configuration->getLevel());
        $this->assertTrue($configuration->isFileLogEnabled());
        $this->assertTrue($configuration->isPhpErrorsEnabled());
    }

    public function testValuesArePassedThrough(): void
    {
        $configuration = SyslogConfiguration::fromArray([
            'host' => 'syslog.local',
            'port' => '6514',
            'transport' => 'TCP',
            'ident' => 'shop-a',
            'facility' => 'Local3',
            'level' => 'Warning',
            'file' => '0',
            'phpErrors' => '0',
        ]);

        $this->assertSame(6514, $configuration->getPort());
        $this->assertSame('tcp', $configuration->getTransport());
        $this->assertSame('shop-a', $configuration->getIdent());
        $this->assertSame('local3', $configuration->getFacility());
        $this->assertSame('warning', $configuration->getLevel());
        $this->assertFalse($configuration->isFileLogEnabled());
        $this->assertFalse($configuration->isPhpErrorsEnabled());
    }

    /**
     * @dataProvider invalidSettingsProvider
     */
    public function testInvalidSettingsThrow(array $settings, string $expectedMessage): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        SyslogConfiguration::fromArray(['host' => 'h'] + $settings);
    }

    public static function invalidSettingsProvider(): array
    {
        return [
            'transport' => [['transport' => 'carrier-pigeon'], "'carrier-pigeon' is not supported"],
            'port zero' => [['port' => '0'], 'not a valid port'],
            'port too high' => [['port' => '70000'], 'not a valid port'],
            'level' => [['level' => 'loud'], "'loud' is not a PSR-3"],
        ];
    }

    public function testInvalidSettingsFallBackToDisabledAndReport(): void
    {
        $log = tempnam(sys_get_temp_dir(), 'syslogcfg');
        $previous = ini_set('error_log', $log);

        try {
            $configuration = SyslogConfiguration::fromArrayOrDisabled(['host' => 'h', 'transport' => 'smoke']);
        } finally {
            ini_set('error_log', $previous === false ? '' : $previous);
        }

        $this->assertFalse($configuration->isEnabled());
        $this->assertStringContainsString("Syslog transport 'smoke' is not supported", (string) file_get_contents($log));
        unlink($log);
    }

    /**
     * @dataProvider emptyBooleanProvider
     */
    public function testEmptyOrUnparsableBooleansMeanDefaultOn(mixed $value, bool $expected): void
    {
        $configuration = SyslogConfiguration::fromArray(['host' => 'h', 'file' => $value, 'phpErrors' => $value]);

        $this->assertSame($expected, $configuration->isFileLogEnabled());
        $this->assertSame($expected, $configuration->isPhpErrorsEnabled());
    }

    public static function emptyBooleanProvider(): array
    {
        return [
            'empty string' => ['', true],
            'null' => [null, true],
            'garbage' => ['maybe', true],
            'zero' => ['0', false],
            'false' => ['false', false],
            'one' => ['1', true],
        ];
    }

    /**
     * @dataProvider identProvider
     */
    public function testIdentIsSanitized(string $ident, string $expected): void
    {
        $this->assertSame($expected, SyslogConfiguration::fromArray(['ident' => $ident])->getIdent());
    }

    public static function identProvider(): array
    {
        return [
            'space' => ['my shop', 'my-shop'],
            'umlaut' => ["sh\u{F6}p", 'sh--p'],
            'empty' => ['   ', 'o3shop'],
            'too long' => [str_repeat('a', 60), str_repeat('a', 48)],
        ];
    }
}
