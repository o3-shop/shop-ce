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
 *
 * You should have received a copy of the GNU General Public License
 * along with O3-Shop.  If not, see <http://www.gnu.org/licenses/>
 *
 * @copyright  Copyright (c) 2026 O3-Shop (https://www.o3-shop.com)
 * @license    https://www.gnu.org/licenses/gpl-3.0  GNU General Public License 3 (GPLv3)
 */

declare(strict_types=1);

namespace OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Twig\Extensions;

use OxidEsales\EshopCommunity\Internal\Framework\Twig\Extensions\MailtoExtension;
use PHPUnit\Framework\TestCase;

/**
 * mailto() is registered as safe for HTML, so it must escape address and text
 * itself (o3-shop/o3-shop#289, same pattern as Smarty's CVE-2018-25047).
 */
final class MailtoExtensionTest extends TestCase
{
    private const EVIL_TEXT = "x');alert(1);//<b>";
    private const EVIL_ADDRESS = 'a@b.c"><img src=x onerror=alert(1)>';

    public function testPlainLinkIsUnchanged(): void
    {
        $this->assertSame(
            '<a href="mailto:info@example.com" >info@example.com</a>',
            (new MailtoExtension())->mailto('info@example.com')
        );
    }

    public function testPlainLinkEscapesTextAndAddress(): void
    {
        $html = (new MailtoExtension())->mailto(self::EVIL_ADDRESS, ['text' => self::EVIL_TEXT]);

        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringContainsString('&lt;b&gt;</a>', $html);
    }

    public function testJavascriptEncodingDoesNotEvalAndEscapes(): void
    {
        $html = (new MailtoExtension())->mailto(self::EVIL_ADDRESS, ['text' => self::EVIL_TEXT, 'encode' => 'javascript']);

        $this->assertStringNotContainsString('eval(', $html);
        $decoded = rawurldecode(preg_replace("/.*unescape\\('(.*)'\\).*/s", '$1', $html));
        $this->assertStringNotContainsString("x');alert(1)", $decoded);
        $this->assertStringNotContainsString('"><img', $decoded);
    }

    public function testJavascriptCharcodeEncodingEscapes(): void
    {
        $html = (new MailtoExtension())->mailto(self::EVIL_ADDRESS, ['text' => self::EVIL_TEXT, 'encode' => 'javascript_charcode']);

        preg_match('/fromCharCode\(([\d,]+)\)/', $html, $match);
        $decoded = implode('', array_map('chr', explode(',', $match[1])));
        $this->assertStringNotContainsString('<b>', $decoded);
        $this->assertStringNotContainsString('"><img', $decoded);
    }

    public function testHexEncodingEscapesTheAddress(): void
    {
        $html = (new MailtoExtension())->mailto(self::EVIL_ADDRESS, ['encode' => 'hex']);

        // Only \w characters are hex-encoded: a raw " in the address would close href early.
        $this->assertSame(2, substr_count($html, '"'), $html);
        $this->assertStringNotContainsString('<', substr($html, 1, -4));
    }
}
