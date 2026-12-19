<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Cache
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Cache\Controller;

use Joomla\CMS\Application\CMSWebApplicationInterface;
use Joomla\CMS\Cache\Cache;
use Joomla\CMS\Cache\Controller\CallbackController;
use Joomla\CMS\Cache\Controller\OutputController;
use Joomla\CMS\Cache\Controller\PageController;
use Joomla\CMS\Cache\Controller\ViewController;
use Joomla\CMS\Document\Document;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Simulate another request completing a write between the first read and the lock.
 *
 * @since  __DEPLOY_VERSION__
 */
class CacheControllerReadTest extends UnitTestCase
{
    private $application;

    protected function setUp(): void
    {
        parent::setUp();
        $this->application    = Factory::$application;
        Factory::$application = $this->createStub(CMSWebApplicationInterface::class);
    }

    protected function tearDown(): void
    {
        Factory::$application = $this->application;
        parent::tearDown();
    }

    /**
     * @since  __DEPLOY_VERSION__
     */
    private function getCache(bool $locked = true, bool $waited = false): Cache
    {
        $cache = $this->createMock(Cache::class);
        $cache->expects($this->once())->method('lock')->with('key')->willReturn(
            (object) ['locked' => $locked, 'locklooped' => $waited]
        );
        $cache->expects($locked ? $this->once() : $this->never())->method('unlock')->with('key');

        return $cache;
    }

    /**
     * @since  __DEPLOY_VERSION__
     */
    public static function lockProvider(): array
    {
        return [
            'immediate' => [false],
            'waited'    => [true],
        ];
    }

    /**
     * @since  __DEPLOY_VERSION__
     */
    #[DataProvider('lockProvider')]
    public function testOutputReadsAgainUnderTheLock(bool $waited): void
    {
        $controller        = new OutputController([]);
        $controller->cache = $this->getCache(waited: $waited);
        $controller->cache->expects($this->exactly(2))->method('get')->with('key', 'group')->willReturn(false, serialize([]));

        $this->assertSame([], $controller->get('key', 'group'));
    }

    /**
     * @since  __DEPLOY_VERSION__
     */
    public function testHitDoesNotLock(): void
    {
        $controller        = new OutputController([]);
        $controller->cache = $this->createMock(Cache::class);
        $controller->cache->expects($this->once())->method('get')->willReturn(serialize('cached'));
        $controller->cache->expects($this->never())->method('lock');
        $controller->cache->expects($this->never())->method('unlock');

        $this->assertSame('cached', $controller->get('key'));
    }

    /**
     * @since  __DEPLOY_VERSION__
     */
    public function testSerializedEmptyStringIsAHit(): void
    {
        $controller        = new OutputController([]);
        $controller->cache = $this->createMock(Cache::class);
        $controller->cache->expects($this->once())->method('get')->willReturn(serialize(''));
        $controller->cache->expects($this->never())->method('lock');

        $this->assertSame('', $controller->get('key'));
    }

    /**
     * @since  __DEPLOY_VERSION__
     */
    public function testTimeoutDoesNotRetryOrUnlock(): void
    {
        $controller        = new OutputController([]);
        $controller->cache = $this->getCache(false, true);
        $controller->cache->expects($this->once())->method('get')->willReturn(false);

        $this->assertFalse($controller->get('key'));
    }

    /**
     * @since  __DEPLOY_VERSION__
     */
    public function testDisabledLockDoesNotRetryOrUnlock(): void
    {
        $controller        = new OutputController([]);
        $controller->cache = $this->getCache(false, false);
        $controller->cache->expects($this->once())->method('get')->willReturn(false);

        $this->assertFalse($controller->get('key'));
    }

    /**
     * @since  __DEPLOY_VERSION__
     */
    public function testOutputReleasesTheLockOnAMiss(): void
    {
        $controller        = new OutputController([]);
        $controller->cache = $this->getCache();
        $controller->cache->expects($this->exactly(2))->method('get')->willReturn(false);

        $this->assertFalse($controller->get('key'));
    }

    /**
     * @since  __DEPLOY_VERSION__
     */
    public function testRetryReleasesTheLockOnException(): void
    {
        $controller        = new OutputController([]);
        $controller->cache = $this->getCache();
        $reads             = 0;
        $controller->cache->expects($this->exactly(2))->method('get')->willReturnCallback(
            static function () use (&$reads) {
                if (++$reads === 2) {
                    throw new \RuntimeException('Read failed');
                }

                return false;
            }
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Read failed');
        $controller->get('key');
    }

    /**
     * @since  __DEPLOY_VERSION__
     */
    public function testCallbackUsesTheNewEntryWithoutExecutingAgain(): void
    {
        $controller          = new CallbackController([]);
        $controller->options = ['caching' => true];
        $controller->cache   = $this->getCache();
        $controller->cache->expects($this->exactly(2))->method('get')
            ->willReturn(false, serialize(['output' => 'menu', 'result' => null]));
        $controller->cache->expects($this->never())->method('store');

        $this->expectOutputString('menu');
        $this->assertNull($controller->get(static fn () => 'regenerated', [], 'key'));
    }

    /**
     * @since  __DEPLOY_VERSION__
     */
    public function testCallbackStoresTheResultBeforeUnlockingOnAMiss(): void
    {
        $controller          = new CallbackController([]);
        $controller->options = ['caching' => true];
        $controller->cache   = $this->getCache();
        $controller->cache->expects($this->exactly(2))->method('get')->willReturn(false);
        $controller->cache->expects($this->once())->id('store')->method('store')
            ->with(serialize(['result' => 'fresh', 'output' => '']), 'key');
        $controller->cache->expects($this->once())->after('store')->method('unlock');

        $this->assertSame('fresh', $controller->get(static fn () => 'fresh', [], 'key'));
    }

    /**
     * @since  __DEPLOY_VERSION__
     */
    public function testViewUsesTheNewEntryWithoutRenderingAgain(): void
    {
        $controller        = new ViewController([]);
        $controller->cache = $this->getCache();
        $controller->cache->expects($this->exactly(2))->method('get')->willReturn(false, serialize('view'));
        $controller->cache->expects($this->never())->method('store');

        $this->expectOutputString('view');
        $this->assertTrue($controller->get(new \stdClass(), 'display', 'key', false));
    }

    /**
     * @since  __DEPLOY_VERSION__
     */
    public function testPageUsesTheNewEntry(): void
    {
        $controller        = new PageController([]);
        $controller->cache = $this->getCache();
        $controller->cache->expects($this->exactly(2))->method('get')->with('key', 'page')
            ->willReturn(false, serialize(['body' => 'page']));

        $session = $this->createStub(Session::class);
        $session->method('get')->willReturn($this->createStub(User::class));
        Factory::$application->method('getSession')->willReturn($session);
        $document = Factory::$document;

        try {
            Factory::$document = $this->createStub(Document::class);

            $this->assertSame('page', $controller->get('key'));
        } finally {
            Factory::$document = $document;
        }
    }

    /**
     * @since  __DEPLOY_VERSION__
     */
    public function testPageRetainsTheLockUntilStoreOnAMiss(): void
    {
        $controller        = new PageController([]);
        $controller->cache = $this->getCache();
        $controller->cache->expects($this->exactly(2))->method('get')->willReturn(false);
        $controller->cache->expects($this->once())->id('store')->method('store')
            ->with(serialize('page'), 'key', 'page')->willReturn(true);
        $controller->cache->expects($this->once())->after('store')->method('unlock');

        $this->assertFalse($controller->get('key'));
        $this->assertTrue($controller->store('page', false, null, false));
    }
}
