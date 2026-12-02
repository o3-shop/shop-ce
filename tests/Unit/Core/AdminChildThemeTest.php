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
 * @copyright  Copyright (c) 2022 O3-Shop (https://www.o3-shop.com)
 * @license    https://www.gnu.org/licenses/gpl-3.0  GNU General Public License 3 (GPLv3)
 */

namespace OxidEsales\EshopCommunity\Tests\Unit\Core;

use OxidEsales\Eshop\Core\Config;
use OxidEsales\Eshop\Core\Language;
use OxidEsales\Eshop\Core\Registry;
use OxidEsales\Eshop\Core\UtilsView;

/**
 * Admin child theme (config param sAdminCustomTheme), o3-shop/o3-shop#25.
 */
class AdminChildThemeTest extends \OxidTestCase
{
    private string $root;

    public function setUp(): void
    {
        parent::setUp();
        Registry::getUtils()->cleanStaticCache();

        $vfs = $this->getVfsStreamWrapper();
        // nested on purpose: path keys sharing a parent folder overwrite each other in the wrapper
        $this->root = $vfs->createStructure([
            'views' => [
                'admin' => ['tpl' => ['login.tpl' => '', 'home.tpl' => '']],
                'child' => ['tpl' => ['login.tpl' => '']],
            ],
            'out' => [
                'admin' => ['src' => ['main.css' => '', 'login.css' => '']],
                'child' => ['src' => ['main.css' => '']],
            ],
        ]);
    }

    public function tearDown(): void
    {
        Registry::getUtils()->cleanStaticCache();
        $this->getConfig()->setConfigParam('sAdminCustomTheme', '');
        parent::tearDown();
    }

    public function testChildTemplateWins(): void
    {
        $this->assertSame($this->root . 'views/child/tpl/login.tpl', $this->getConfigMock('child')->getTemplatePath('login.tpl', true));
    }

    public function testMissingChildTemplateFallsBackToAdminTheme(): void
    {
        $this->assertSame($this->root . 'views/admin/tpl/home.tpl', $this->getConfigMock('child')->getTemplatePath('home.tpl', true));
    }

    public function testChildResourceWins(): void
    {
        $this->assertSame($this->root . 'out/child/src/main.css', $this->getConfigMock('child')->getResourcePath('main.css', true));
    }

    public function testMissingChildResourceFallsBackToAdminTheme(): void
    {
        $this->assertSame($this->root . 'out/admin/src/login.css', $this->getConfigMock('child')->getResourcePath('login.css', true));
    }

    public function testFolderLookupsKeepPointingToAdminTheme(): void
    {
        $config = $this->getConfigMock('child');

        $this->assertSame($this->root . 'out/admin/src/', $config->getResourcePath('', true));
        $this->assertSame($this->root . 'views/admin/tpl/', $config->getTemplateDir(true));
    }

    public function testEmptyParamKeepsAdminTheme(): void
    {
        $config = $this->getConfigMock('');

        $this->assertSame($this->root . 'views/admin/tpl/login.tpl', $config->getTemplatePath('login.tpl', true));
        $this->assertSame($this->root . 'out/admin/src/main.css', $config->getResourcePath('main.css', true));
    }

    public function testStorefrontIgnoresAdminChildTheme(): void
    {
        $this->assertSame($this->root . 'out/admin/src/main.css', $this->getConfigMock('child')->getDir('main.css', 'src', false, 0, 1, 'admin'));
    }

    public function testChildTemplateDirComesFirstInAdmin(): void
    {
        Registry::set(Config::class, $this->getConfigMock('child'));

        $this->assertSame(
            [$this->root . 'views/child/tpl/', $this->root . 'views/admin/tpl/'],
            $this->getUtilsViewMock(true)->getTemplateDirs()
        );
    }

    public function testTemplateDirsWithoutChildTheme(): void
    {
        Registry::set(Config::class, $this->getConfigMock(''));

        $this->assertSame([$this->root . 'views/admin/tpl/'], $this->getUtilsViewMock(true)->getTemplateDirs());
    }

    public function testChildLangFilesLoadAfterAdminLangFiles(): void
    {
        $this->getConfig()->setConfigParam('sAdminCustomTheme', 'child');
        $appDir = $this->getConfig()->getAppDir();

        $files = $this->getProxyClass(Language::class)->UNITgetAdminLangFilesPathArray(0);
        $adminLang = array_search($appDir . 'views/admin/de/lang.php', $files, true);
        $childLang = array_search($appDir . 'views/child/de/lang.php', $files, true);
        $adminCust = array_search($appDir . 'views/admin/de/cust_lang.php', $files, true);
        $childCust = array_search($appDir . 'views/child/de/cust_lang.php', $files, true);

        $this->assertIsInt($adminLang);
        $this->assertGreaterThan($adminLang, $childLang);
        $this->assertIsInt($adminCust);
        $this->assertGreaterThan($adminCust, $childCust);
    }

    public function testNoChildLangFilesWithoutParam(): void
    {
        $this->getConfig()->setConfigParam('sAdminCustomTheme', '');

        $files = $this->getProxyClass(Language::class)->UNITgetAdminLangFilesPathArray(0);

        $this->assertNotContains($this->getConfig()->getAppDir() . 'views/child/de/lang.php', $files);
    }

    private function getConfigMock(string $customAdminTheme): Config
    {
        $config = $this->getMock(Config::class, ['getOutDir', 'getViewsDir']);
        $config->method('getOutDir')->willReturn($this->root . 'out/');
        $config->method('getViewsDir')->willReturn($this->root . 'views/');
        $config->init();
        $config->setConfigParam('sAdminCustomTheme', $customAdminTheme);

        return $config;
    }

    private function getUtilsViewMock(bool $admin): UtilsView
    {
        $utilsView = $this->getMock(UtilsView::class, ['isAdmin']);
        $utilsView->method('isAdmin')->willReturn($admin);

        return $utilsView;
    }
}
