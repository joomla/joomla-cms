<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Installer
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Installer;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Cache\CacheController;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Cache\Exception\CacheConnectingException;
use Joomla\CMS\Event\Model\AfterCleanCacheEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Installer\Installer;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerHelper;
use Joomla\DI\Container;
use Joomla\Event\Dispatcher;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests the cache handling of Joomla\CMS\Installer\Installer and Joomla\CMS\Installer\InstallerHelper.
 *
 * @since   __DEPLOY_VERSION__
 */
class InstallerCacheTest extends UnitTestCase
{
    /**
     * The global container, restored after each test
     *
     * @var    Container|null
     * @since  __DEPLOY_VERSION__
     */
    private $container;

    /**
     * The global application, restored after each test
     *
     * @var    object|null
     * @since  __DEPLOY_VERSION__
     */
    private $application;

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->container   = Factory::$container;
        $this->application = Factory::$application;
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function tearDown(): void
    {
        Factory::$container   = $this->container;
        Factory::$application = $this->application;

        parent::tearDown();
    }

    /**
     * Data for the cache group test
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function groupProvider(): array
    {
        return [
            'component'               => ['component', 'com_foo', true, ['com_foo']],
            'module'                  => ['module', 'mod_foo', true, ['mod_foo']],
            'shared group only once'  => ['module', 'mod_menu', true, []],
            'failure'                 => ['component', 'com_foo', false, []],
            'plugin is ignored'       => ['plugin', 'page', true, []],
            'empty element is safe'   => ['module', '', true, []],
            'missing element is safe' => ['module', null, true, []],
        ];
    }

    /**
     * Tests that the installer cleans the shared groups and the group of the extension itself
     *
     * @param   string   $type      The extension type
     * @param   ?string  $element   The element
     * @param   bool     $success   The result of the installer
     * @param   array    $expected  The groups which should be cleaned in addition to the shared ones
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('groupProvider')]
    public function testInstallerCleansGroups(string $type, ?string $element, bool $success, array $expected)
    {
        $events = $this->mockEnvironment();

        $adapter = $this->createStub(InstallerAdapter::class);
        $adapter->method('getElement')->willReturn($element);

        $method = new \ReflectionMethod(Installer::class, 'cleanCache');
        $method->invoke((new \ReflectionClass(Installer::class))->newInstanceWithoutConstructor(), $type, $adapter, $success);

        $this->assertSame(array_merge(['_system', 'com_modules', 'com_plugins', 'mod_menu'], $expected), array_keys($events->getArrayCopy()));
    }

    /**
     * Tests that a group which can't be cleaned is reported in the event and doesn't stop the others
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testHelperContinuesWhenAGroupFails()
    {
        $events = $this->mockEnvironment('com_modules');

        InstallerHelper::cleanExtensionCache();

        $this->assertSame(
            ['_system' => true, 'com_modules' => false, 'com_plugins' => true, 'mod_menu' => true],
            $events->getArrayCopy()
        );
    }

    /**
     * Mocks the application and the cache
     *
     * @param   ?string  $failingGroup  The group which can't be cleaned
     *
     * @return  \ArrayObject  Collects the result of the clean cache events by group
     *
     * @since   __DEPLOY_VERSION__
     */
    private function mockEnvironment(?string $failingGroup = null): \ArrayObject
    {
        $events  = new \ArrayObject();
        $cleaned = new \ArrayObject();

        $factory = $this->createStub(CacheControllerFactoryInterface::class);
        $factory->method('createCacheController')->willReturnCallback(
            function ($handler, $options) use ($failingGroup, $cleaned) {
                $controller = $this->createStub(CacheController::class);
                $controller->method('__call')->willReturnCallback(
                    function ($name) use ($options, $failingGroup, $cleaned) {
                        if ($options['defaultgroup'] === $failingGroup) {
                            throw new CacheConnectingException('Not available');
                        }

                        $cleaned[$options['defaultgroup']] = $name;

                        return true;
                    }
                );

                return $controller;
            }
        );

        $dispatcher = new Dispatcher();
        $dispatcher->addListener(
            'onContentCleanCache',
            function (AfterCleanCacheEvent $event) use ($events, $cleaned) {
                $group = $event->getDefaultGroup();

                // The event has to match what has happened to the cache
                $this->assertSame($event->getResult() ? 'clean' : null, $cleaned[$group] ?? null);

                $events[$group] = $event->getResult();
            }
        );

        $app = $this->createStub(CMSApplication::class);
        $app->method('get')->willReturnArgument(1);
        $app->method('getDispatcher')->willReturn($dispatcher);

        Factory::$container   = (new Container())->set(CacheControllerFactoryInterface::class, $factory);
        Factory::$application = $app;

        return $events;
    }
}
