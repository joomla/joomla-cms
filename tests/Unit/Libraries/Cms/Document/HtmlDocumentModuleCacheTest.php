<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Document
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Document;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Menu\AbstractMenu;
use Joomla\Input\Input;
use Joomla\Tests\Unit\UnitTestCase;

/**
 * Tests the Itemid used for the progressive module cache key.
 *
 * @since   __DEPLOY_VERSION__
 */
class HtmlDocumentModuleCacheTest extends UnitTestCase
{
    /**
     * The application which was set before the test.
     *
     * @var    CMSApplication|null
     * @since  __DEPLOY_VERSION__
     */
    private $backupApp;

    /**
     * Backup the global application.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function setUp(): void
    {
        $this->backupApp = Factory::$application;
    }

    /**
     * Restore the global application.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function tearDown(): void
    {
        Factory::$application = $this->backupApp;
    }

    /**
     * Data provider for the module cache Itemid test.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function itemIdProvider(): array
    {
        return [
            'no itemid'       => [0, [], 0],
            'valid menu item' => [7, [7], 7],
            'another valid'   => [12, [7, 12], 12],
            'unknown itemid'  => [1001, [7], 0],
            'huge unknown'    => [PHP_INT_MAX, [7], 0],
            'negative itemid' => [-5, [7], 0],
        ];
    }

    /**
     * @testdox  Only Itemids of existing menu items are used for the module cache key
     *
     * @param   integer  $requested  The Itemid from the request
     * @param   array    $existing   The ids of the existing menu items
     * @param   integer  $expected   The expected Itemid for the cache key
     *
     * @return  void
     *
     * @dataProvider  itemIdProvider
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testModuleCacheItemId(int $requested, array $existing, int $expected): void
    {
        $menu = $this->createStub(AbstractMenu::class);
        $menu->method('getItem')->willReturnCallback(
            fn ($id) => \in_array((int) $id, $existing, true) ? new \stdClass() : null
        );

        $app = $this->createStub(CMSApplication::class);
        $app->method('getInput')->willReturn(new Input(['Itemid' => $requested]));
        $app->method('getMenu')->willReturn($menu);

        Factory::$application = $app;

        $document = new class () extends HtmlDocument {
            public function cacheItemId(): int
            {
                return $this->getModuleCacheItemId();
            }
        };

        $this->assertSame($expected, $document->cacheItemId());
    }

    /**
     * @testdox  The module cache Itemid is 0 when the application has no menu
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testModuleCacheItemIdWithoutMenu(): void
    {
        $app = $this->createStub(CMSApplication::class);
        $app->method('getInput')->willReturn(new Input(['Itemid' => 7]));
        $app->method('getMenu')->willReturn(null);

        Factory::$application = $app;

        $document = new class () extends HtmlDocument {
            public function cacheItemId(): int
            {
                return $this->getModuleCacheItemId();
            }
        };

        $this->assertSame(0, $document->cacheItemId());
    }
}
