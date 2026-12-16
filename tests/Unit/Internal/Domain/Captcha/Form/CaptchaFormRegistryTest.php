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
 * @copyright  Copyright (c) 2026 O3-Shop (https://www.o3-shop.com)
 * @license    https://www.gnu.org/licenses/gpl-3.0  GNU General Public License 3 (GPLv3)
 */

declare(strict_types=1);

namespace OxidEsales\EshopCommunity\Tests\Unit\Internal\Domain\Captcha\Form;

use OxidEsales\EshopCommunity\Internal\Domain\Captcha\Form\CaptchaFormRegistry;
use PHPUnit\Framework\TestCase;

class CaptchaFormRegistryTest extends TestCase
{
    public function testListsTheEightFormIds(): void
    {
        $this->assertSame(
            ['contact', 'newsletter', 'suggest', 'forgotpwd', 'register', 'pricealarm', 'invite', 'revocation'],
            (new CaptchaFormRegistry())->getFormIds()
        );
    }

    public function testKnowsWhetherAFormIsRegistered(): void
    {
        $registry = new CaptchaFormRegistry();
        $this->assertTrue($registry->has('contact'));
        $this->assertTrue($registry->has('revocation'));
        $this->assertFalse($registry->has('checkout'));
    }

    /** @dataProvider adminLanguageProvider */
    public function testEveryFormIdHasAnAdminLabel(string $language): void
    {
        $aLang = [];
        require __DIR__ . '/../../../../../../source/Application/views/admin/' . $language . '/lang.php';

        foreach ((new CaptchaFormRegistry())->getFormIds() as $formId) {
            $this->assertArrayHasKey('O3_CAPTCHA_FORM_' . $formId, $aLang, "Missing '$language' admin label for '$formId'.");
        }
    }

    public function adminLanguageProvider(): array
    {
        return [['de'], ['en']];
    }
}
