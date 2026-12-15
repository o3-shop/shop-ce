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

namespace OxidEsales\EshopCommunity\Tests\Unit\Application\Controller\Admin;

use OxidEsales\Eshop\Core\Exception\AccessDeniedException;
use OxidEsales\EshopCommunity\Application\Controller\Admin\ActionsArticleAjax;
use OxidEsales\EshopCommunity\Application\Controller\Admin\ActionsMain;
use OxidEsales\EshopCommunity\Application\Controller\Admin\AdminRightsMain;
use OxidEsales\EshopCommunity\Application\Controller\Admin\AdminRightsMainAjax;
use OxidEsales\EshopCommunity\Core\AdminNaviRights;

/**
 * Admin role rights must also guard admin/oxajax.php, which bypasses ShopControl.
 */
class ListComponentAjaxRoleRightsTest extends \OxidTestCase
{
    public function testDeniedRoleRightsStopTheAjaxFunction(): void
    {
        $rights = $this->getMockBuilder(AdminNaviRights::class)->onlyMethods(['applyRights'])->getMock();
        $rights->expects($this->once())
            ->method('applyRights')
            ->with($this->isInstanceOf(AdminRightsMain::class))
            ->willThrowException(new AccessDeniedException());

        $ajax = $this->getAjaxWithRights($rights);
        $ajax->expects($this->never())->method('removeuserfromrole');

        $this->expectException(AccessDeniedException::class);
        $ajax->processRequest('removeuserfromrole');
    }

    public function testDeniedRoleRightsAlsoStopTheListQuery(): void
    {
        $rights = $this->getMockBuilder(AdminNaviRights::class)->onlyMethods(['applyRights'])->getMock();
        $rights->method('applyRights')->willThrowException(new AccessDeniedException());

        $ajax = $this->getAjaxWithRights($rights);
        $ajax->expects($this->never())->method('getQuery');

        $this->expectException(AccessDeniedException::class);
        $ajax->processRequest();
    }

    public function testAllowedRoleRightsRunTheAjaxFunction(): void
    {
        $rights = $this->getMockBuilder(AdminNaviRights::class)->onlyMethods(['applyRights'])->getMock();
        $rights->expects($this->once())->method('applyRights');

        $ajax = $this->getAjaxWithRights($rights);
        $ajax->expects($this->once())->method('removeuserfromrole');

        $ajax->processRequest('removeuserfromrole');
    }

    public function testAjaxFunctionRunsWhenRolesAreDisabled(): void
    {
        $ajax = $this->getAjaxWithRights(null);
        $ajax->expects($this->once())->method('removeuserfromrole');

        $ajax->processRequest('removeuserfromrole');
    }

    private function getAjaxWithRights(?AdminNaviRights $rights)
    {
        $ajax = $this->getMockBuilder(AdminRightsMainAjax::class)
            ->onlyMethods(['getAdminNaviRights', 'removeuserfromrole', 'getQuery'])
            ->getMock();
        $ajax->method('getAdminNaviRights')->willReturn($rights);
        $ajax->setName('adminrights_main');

        return $ajax;
    }

    public function testPopupContainerIsCheckedAgainstTheViewServingIt(): void
    {
        $rights = $this->getMockBuilder(AdminNaviRights::class)->onlyMethods(['applyRights'])->getMock();
        $rights->expects($this->once())
            ->method('applyRights')
            ->with($this->isInstanceOf(ActionsMain::class))
            ->willThrowException(new AccessDeniedException());

        $ajax = $this->getMockBuilder(ActionsArticleAjax::class)
            ->onlyMethods(['getAdminNaviRights', 'setActionArticle'])
            ->getMock();
        $ajax->method('getAdminNaviRights')->willReturn($rights);
        $ajax->expects($this->never())->method('setActionArticle');
        $ajax->setName('actions_article');

        $this->expectException(AccessDeniedException::class);
        $ajax->processRequest('setActionArticle');
    }

    public function testUnknownContainerIsDeniedForARestrictedAdmin(): void
    {
        $ajax = $this->getUnknownContainerAjax(true);
        $ajax->expects($this->never())->method('removeuserfromrole');

        $this->expectException(AccessDeniedException::class);
        $ajax->processRequest('removeuserfromrole');
    }

    public function testUnknownContainerRunsForAnUnrestrictedAdmin(): void
    {
        $ajax = $this->getUnknownContainerAjax(false);
        $ajax->expects($this->once())->method('removeuserfromrole');

        $ajax->processRequest('removeuserfromrole');
    }

    private function getUnknownContainerAjax(bool $restricted)
    {
        $rights = $this->getMockBuilder(AdminNaviRights::class)->onlyMethods(['applyRights', 'hasRestrictions'])->getMock();
        $rights->expects($this->never())->method('applyRights');
        $rights->method('hasRestrictions')->willReturn($restricted);

        $ajax = $this->getMockBuilder(AdminRightsMainAjax::class)
            ->onlyMethods(['getAdminNaviRights', 'removeuserfromrole'])
            ->getMock();
        $ajax->method('getAdminNaviRights')->willReturn($rights);
        $ajax->setName('some_module_popup_without_view');

        return $ajax;
    }

    public function testProtectedMethodIsNotCallableAsAjaxFunction(): void
    {
        $ajax = $this->getAjaxWithRights(null);
        $ajax->expects($this->never())->method('getQuery');

        $this->expectException(AccessDeniedException::class);
        $ajax->processRequest('getQuery');
    }

    public function testUnknownMethodIsNotCallableAsAjaxFunction(): void
    {
        $this->expectException(AccessDeniedException::class);
        $this->getAjaxWithRights(null)->processRequest('noSuchMethod');
    }

    /**
     * Every AJAX container used by the core admin templates must be guarded by an admin view
     * that has a menu id; otherwise its role rights could not be checked.
     */
    public function testEveryCoreAjaxContainerIsGuardedByAMenuView(): void
    {
        $templates = glob(getShopBasePath() . 'Application/views/admin/tpl/{,popups/}*.tpl', GLOB_BRACE);
        preg_match_all('/container=([a-z0-9_]+)/', implode('', array_map('file_get_contents', $templates)), $matches);
        $containers = array_unique($matches[1]);
        $this->assertNotEmpty($containers);

        $resolver = \OxidEsales\Eshop\Core\Registry::getControllerClassNameResolver();
        $unguarded = [];
        foreach ($containers as $container) {
            $ajaxClass = $resolver->getClassNameById($container . '_ajax') ?: $container . '_ajax';
            if (!class_exists($ajaxClass)) {
                continue; // leftover template without AJAX class: oxajax.php rejects it anyway
            }
            $ajax = oxNew($ajaxClass);
            $ajax->setName($container);
            $method = new \ReflectionMethod($ajax, 'getOwningViewClass');
            $method->setAccessible(true); // required before PHP 8.1
            $viewClass = $method->invoke($ajax);
            if (!$viewClass || !oxNew($viewClass)->getViewId()) {
                $unguarded[] = $container;
            }
        }

        $this->assertSame([], $unguarded, 'Map these containers in ListComponentAjax::OWNING_VIEWS.');
    }
}
