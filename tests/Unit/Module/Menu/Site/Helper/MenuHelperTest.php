<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  mod_menu
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Module\Menu\Site\Helper;

use Joomla\CMS\Application\CMSWebApplicationInterface;
use Joomla\CMS\Cache\Cache;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Cache\Controller\OutputController;
use Joomla\CMS\Factory;
use Joomla\CMS\Menu\AbstractMenu;
use Joomla\CMS\Menu\MenuItem;
use Joomla\CMS\User\User;
use Joomla\DI\Container;
use Joomla\Module\Menu\Site\Helper\MenuHelper;
use Joomla\Registry\Registry;
use Joomla\Tests\Unit\UnitTestCase;

/**
 * Tests for the site menu helper.
 *
 * @since  __DEPLOY_VERSION__
 */
class MenuHelperTest extends UnitTestCase
{
    /**
     * @since  __DEPLOY_VERSION__
     */
    public function testGetItemsRebuildsMenuWhenCacheReadFails(): void
    {
        $menu = $this->createMock(AbstractMenu::class);
        $menu->method('getActive')->willReturn(new MenuItem(['id' => 1]));
        $menu->expects($this->once())->method('getItems')->with('menutype', 'mainmenu')->willReturn([]);

        $user = $this->createStub(User::class);
        $user->method('getAuthorisedViewLevels')->willReturn([1]);

        $app = $this->createStub(CMSWebApplicationInterface::class);
        $app->method('getMenu')->willReturn($menu);
        $app->method('getIdentity')->willReturn($user);

        $cache        = $this->createPartialMock(OutputController::class, ['get', 'store']);
        $cache->cache = $this->createStub(Cache::class);
        $cache->cache->method('contains')->willReturn(true);
        $cache->expects($this->once())->method('get')->willReturn(false);
        $cache->expects($this->once())->method('store')->with([]);

        $factory = $this->createStub(CacheControllerFactoryInterface::class);
        $factory->method('createCacheController')->willReturn($cache);

        $container = Factory::$container;

        try {
            Factory::$container = (new Container())->set(CacheControllerFactoryInterface::class, $factory);
            $params             = new Registry(['menutype' => 'mainmenu']);

            $this->assertSame([], (new MenuHelper())->getItems($params, $app));
        } finally {
            Factory::$container = $container;
        }
    }
}
