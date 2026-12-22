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
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Cache\Controller\OutputController;
use Joomla\CMS\Document\Document;
use Joomla\CMS\Document\FactoryInterface;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Document\Renderer\Html\ModulesRenderer;
use Joomla\CMS\Factory;
use Joomla\CMS\Menu\AbstractMenu;
use Joomla\Input\Input;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Tests the Itemid used for the progressive module cache key.
 *
 * @since   __DEPLOY_VERSION__
 */
class HtmlDocumentModuleCacheTest extends UnitTestCase
{
    /**
     * @var    CMSApplication|null
     * @since  __DEPLOY_VERSION__
     */
    private $backupApp;

    /**
     * @var    Document|null
     * @since  __DEPLOY_VERSION__
     */
    private $backupDocument;

    /**
     * @var    mixed
     * @since  __DEPLOY_VERSION__
     */
    private $backupBuffer;

    /**
     * Backup the global application, document and document buffer.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function setUp(): void
    {
        $this->backupApp      = Factory::$application;
        $this->backupDocument = Factory::$document;
        $this->backupBuffer   = Document::$_buffer;
    }

    /**
     * Restore the global application, document and document buffer.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function tearDown(): void
    {
        Factory::$application = $this->backupApp;
        Factory::$document    = $this->backupDocument;
        Document::$_buffer    = $this->backupBuffer;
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
     * @param   integer  $requested  The Itemid from the request
     * @param   array    $existing   The ids of the existing menu items
     * @param   integer  $expected   The expected Itemid for the cache key
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('itemIdProvider')]
    #[TestDox('Only Itemids of existing menu items are used for the module cache key')]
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
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('The module cache Itemid is 0 when the application has no menu')]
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

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('Invalid Itemids share one module cache key with Itemid 0 while valid ones keep their own')]
    public function testGetBufferSharesCacheKeyForInvalidItemids(): void
    {
        $position = 'sidebar-right';
        $attribs  = ['style' => 'none'];
        $input    = new Input(['Itemid' => 0]);

        $menu = $this->createStub(AbstractMenu::class);
        $menu->method('getItem')->willReturnCallback(
            fn ($id) => (int) $id === 7 ? new \stdClass() : null
        );

        $app = $this->createStub(CMSApplication::class);
        $app->method('getInput')->willReturn($input);
        $app->method('getMenu')->willReturn($menu);

        $storedKeys = [];
        $cache      = $this->createMock(OutputController::class);
        $cache->expects($this->exactly(4))
            ->method('get')
            ->with('cbuffer_modules')
            ->willReturn(false);
        $cache->expects($this->exactly(4))
            ->method('store')
            ->with($this->isArray(), 'cbuffer_modules')
            ->willReturnCallback(
                function (array $data) use (&$storedKeys, $input) {
                    $this->assertCount(1, $data);
                    $storedKeys[$input->getInt('Itemid')] = array_key_first($data);

                    return true;
                }
            );

        $cacheFactory = $this->createMock(CacheControllerFactoryInterface::class);
        $cacheFactory->expects($this->exactly(4))
            ->method('createCacheController')
            ->with('output', ['defaultgroup' => 'com_modules'])
            ->willReturn($cache);

        $renderer = $this->createStub(ModulesRenderer::class);
        $renderer->method('render')->willReturn('module output');

        $documentFactory = $this->createStub(FactoryInterface::class);
        $documentFactory->method('createRenderer')->willReturn($renderer);

        $document = new class (['factory' => $documentFactory]) extends HtmlDocument {
            public function __construct(array $options = [])
            {
                parent::__construct($options);

                $this->_caching = 2;
            }
        };

        $document->setCacheControllerFactory($cacheFactory);

        Factory::$application = $app;
        Factory::$document    = $document;

        foreach ([1001, 1002, 0, 7] as $itemId) {
            // Reset static buffer
            Document::$_buffer = null;

            $input->set('Itemid', $itemId);
            $document->getBuffer('modules', $position, $attribs);
        }

        $this->assertSame($storedKeys[0], $storedKeys[1001]);
        $this->assertSame($storedKeys[0], $storedKeys[1002]);
        $this->assertNotSame($storedKeys[0], $storedKeys[7]);
    }
}
