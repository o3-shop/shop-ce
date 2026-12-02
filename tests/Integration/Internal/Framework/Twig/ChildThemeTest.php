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
 * along with O3-Shop.  If not, see <http://www.gnu.org/licenses/>.
 *
 * @copyright  Copyright (c) 2026 O3-Shop (https://www.o3-shop.com)
 * @license    https://www.gnu.org/licenses/gpl-3.0  GNU General Public License 3 (GPLv3)
 */

declare(strict_types=1);

namespace OxidEsales\EshopCommunity\Tests\Integration\Internal\Framework\Twig;

use OxidEsales\Eshop\Core\Registry;
use OxidEsales\EshopCommunity\Internal\Container\ContainerFactory;
use PHPUnit\Framework\TestCase;

/**
 * A child theme (sCustomTheme) of a Twig parent theme inherits the parent's templates, as with Smarty.
 */
final class ChildThemeTest extends TestCase
{
    use FixtureThemeTrait;

    private string $childLink = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->installFixtureTheme();
        $this->childLink = Registry::getConfig()->getViewsDir() . 'twigchild';
        if (is_link($this->childLink)) {
            unlink($this->childLink);
        }
        symlink(__DIR__ . '/Fixtures/views/twigchild', $this->childLink);
        $this->activateTheme('twigfixture', 'twigchild');
    }

    protected function tearDown(): void
    {
        $this->activateTheme('twigfixture', '');
        if (is_link($this->childLink)) {
            unlink($this->childLink);
        }
        $this->uninstallFixtureTheme();
        parent::tearDown();
    }

    public function testChildTemplateExtendsAndIncludesParentTemplates(): void
    {
        $engine = ContainerFactory::getInstance()->getContainer()->get('oxid_esales.templating.twig_engine');

        $output = $engine->render('page/child.html.twig');

        $this->assertStringContainsString('TWIG-FIXTURE-LAYOUT', $output, 'extends resolves in the parent theme.');
        $this->assertStringContainsString('CHILD-OVERRIDE', $output);
        $this->assertStringContainsString('TWIG-FIXTURE-MINIBASKET', $output, 'include resolves in the parent theme.');
    }

    public function testParentTemplateIsFoundByTwigName(): void
    {
        $engine = ContainerFactory::getInstance()->getContainer()->get('oxid_esales.templating.twig_engine');

        $this->assertTrue($engine->exists('layout/base.html.twig'));
    }
}
