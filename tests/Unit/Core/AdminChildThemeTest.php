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

use OxidEsales\Eshop\Core\Base;
use OxidEsales\Eshop\Core\Config;
use OxidEsales\Eshop\Core\Language;
use OxidEsales\Eshop\Core\Registry;
use OxidEsales\Eshop\Core\UtilsView;
use OxidEsales\Eshop\Core\ViewConfig;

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

        // nested on purpose: path keys sharing a parent folder overwrite each other in the wrapper
        $this->root = $this->getVfsStreamWrapper()->createStructure([
            'views' => [
                'admin' => [
                    'tpl' => ['login.tpl' => '', 'home.tpl' => ''],
                    'de' => [
                        'lang.php' => "<?php \$aLang = ['LOGIN_TITLE' => 'admin title', 'GENERAL_USER' => 'admin user'];",
                        'map.php' => "<?php \$aMap = ['TO' => 'ADMIN_MAP'];",
                    ],
                ],
                'child' => [
                    'tpl' => ['login.tpl' => ''],
                    'de' => [
                        'lang.php' => "<?php \$aLang = ['LOGIN_TITLE' => 'child title'];",
                        'map.php' => "<?php \$aMap = ['TO' => 'CHILD_MAP'];",
                    ],
                ],
                'shoptheme' => ['theme.php' => '<?php'],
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
        // Base keeps the config in a static property: let it pick up the restored Registry config again
        oxNew(Base::class)->setConfig(null);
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

    /** The stock admin templates call getResourceUrl('main.css') (headitem.tpl). */
    public function testHeaditemCssCallUsesChildFile(): void
    {
        $this->useConfig($this->getConfigMock('child'));

        $this->assertStringEndsWith('/out/child/src/main.css', $this->getAdminViewConfig()->getResourceUrl('main.css'));
    }

    /** Without a child the file call returns the same URL the templates built from the folder before. */
    public function testHeaditemCssCallUnchangedWithoutChild(): void
    {
        $this->useConfig($this->getConfigMock(''));
        $viewConfig = $this->getAdminViewConfig();

        $this->assertSame($viewConfig->getResourceUrl() . 'main.css', $viewConfig->getResourceUrl('main.css'));
    }

    /** Folder URL + file name in a stock admin template would bypass the child theme. */
    public function testStockAdminTemplatesRequestSingleFiles(): void
    {
        $templateDir = $this->getConfig()->getConfigParam('sShopDir') . 'Application/views/admin/tpl/';
        $folderConcats = [];
        $templates = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($templateDir, \FilesystemIterator::SKIP_DOTS));
        foreach ($templates as $template) {
            preg_match_all('#get(?:Resource|Image)Url\(\)\}\]/?([^"\'\s>]+)#', file_get_contents($template->getPathname()), $matches);
            foreach ($matches[1] as $file) {
                $folderConcats[] = $template->getFilename() . ': ' . $file;
            }
        }

        // these two images do not exist in out/admin/img, a file call would turn the broken URL into ''
        $this->assertEqualsCanonicalizing(
            ['article_userdef.tpl: edit_back.gif', 'user_overview.tpl: edit_back.gif', 'email_pricealarm_customer.tpl: logo_white.gif'],
            $folderConcats
        );
    }

    public static function invalidChildThemeProvider(): array
    {
        return [
            'path traversal' => ['../child'],
            'slash' => ['child/x'],
            'admin theme itself' => ['admin'],
            'storefront theme' => ['shoptheme'],
        ];
    }

    /**
     * @dataProvider invalidChildThemeProvider
     */
    public function testInvalidChildThemeIsIgnored(string $value): void
    {
        $config = $this->getConfigMock($value);

        $this->assertSame('', $config->getAdminCustomTheme());
        $this->assertSame($this->root . 'out/admin/src/main.css', $config->getResourcePath('main.css', true));
    }

    public function testValidChildThemeIsReturned(): void
    {
        $this->assertSame('child', $this->getConfigMock('child')->getAdminCustomTheme());
    }

    public function testChildTemplateDirComesFirstInAdmin(): void
    {
        $this->useConfig($this->getConfigMock('child'));

        $this->assertSame(
            [$this->root . 'views/child/tpl/', $this->root . 'views/admin/tpl/'],
            $this->getUtilsViewMock(true)->getTemplateDirs()
        );
    }

    public function testTemplateDirsWithoutChildTheme(): void
    {
        $this->useConfig($this->getConfigMock(''));

        $this->assertSame([$this->root . 'views/admin/tpl/'], $this->getUtilsViewMock(true)->getTemplateDirs());
    }

    public function testStorefrontTemplateDirsIgnoreChildTheme(): void
    {
        $this->useConfig($this->getConfigMock('child'));

        $this->assertNotContains($this->root . 'views/child/tpl/', $this->getUtilsViewMock(false)->getTemplateDirs());
    }

    public function testCompileIdDiffersWithChildTheme(): void
    {
        $this->useConfig($this->getConfigMock(''));
        $withoutChild = $this->getUtilsViewMock(true)->getTemplateCompileId();

        $this->useConfig($this->getConfigMock('child'));
        $withChild = $this->getUtilsViewMock(true)->getTemplateCompileId();

        $this->assertNotSame($withoutChild, $withChild);
    }

    public function testLangCacheNameContainsChildThemeForAdminOnly(): void
    {
        $this->getConfig()->setConfigParam('sAdminCustomTheme', 'child');
        $language = $this->getProxyClass(Language::class);

        $this->assertStringContainsString('_child_default', $language->UNITgetLangFileCacheName(true, 0));
        $this->assertStringNotContainsString('child', $language->UNITgetLangFileCacheName(false, 0));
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

    public function testChildTranslationWinsAndAdminOnesStay(): void
    {
        $this->useConfig($this->getConfigMock('child'));
        Registry::getUtils()->resetLanguageCache();

        $translations = $this->getProxyClass(Language::class)->UNITgetLanguageFileData(true, 0);

        $this->assertSame('child title', $translations['LOGIN_TITLE']);
        $this->assertSame('admin user', $translations['GENERAL_USER']);
    }

    public function testChildMapWins(): void
    {
        $this->useConfig($this->getConfigMock('child'));

        $this->assertSame(['TO' => 'CHILD_MAP'], $this->getProxyClass(Language::class)->UNITgetLanguageMap(0, true));
    }

    public function testAdminMapWithoutChild(): void
    {
        $this->useConfig($this->getConfigMock(''));

        $this->assertSame(['TO' => 'ADMIN_MAP'], $this->getProxyClass(Language::class)->UNITgetLanguageMap(0, true));
    }

    private function getConfigMock(string $customAdminTheme): Config
    {
        $config = $this->getMock(Config::class, ['getOutDir', 'getViewsDir', 'getAppDir']);
        $config->method('getOutDir')->willReturn($this->root . 'out/');
        $config->method('getViewsDir')->willReturn($this->root . 'views/');
        $config->method('getAppDir')->willReturn($this->root);
        $config->init();
        $config->setConfigParam('sAdminCustomTheme', $customAdminTheme);

        return $config;
    }

    private function useConfig(Config $config): void
    {
        Registry::set(Config::class, $config);
        oxNew(Base::class)->setConfig($config);
    }

    private function getUtilsViewMock(bool $admin): UtilsView
    {
        $utilsView = $this->getMock(UtilsView::class, ['isAdmin']);
        $utilsView->method('isAdmin')->willReturn($admin);

        return $utilsView;
    }

    private function getAdminViewConfig(): ViewConfig
    {
        $viewConfig = $this->getMock(ViewConfig::class, ['isAdmin']);
        $viewConfig->method('isAdmin')->willReturn(true);

        return $viewConfig;
    }
}
