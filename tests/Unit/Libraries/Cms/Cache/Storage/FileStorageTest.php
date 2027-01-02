<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Cache
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Cache\Storage;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Cache\Controller\CallbackController;
use Joomla\CMS\Cache\Storage\FileStorage;
use Joomla\CMS\Factory;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for FileStorage.
 *
 * @package     Joomla.UnitTest
 * @subpackage  Cache
 * @since       6.2.2
 */
class FileStorageTest extends UnitTestCase
{
    /**
     * The die() statement prepended to every cache file
     *
     * @var    string
     * @since  6.2.2
     */
    private const GUARD = '<?php die("Access Denied"); ?>#x#';

    /**
     * Temporary cache folder
     *
     * @var    string
     * @since  6.2.2
     */
    private $cacheBase;

    /**
     * Sets up the test environment.
     *
     * @return  void
     *
     * @since   6.2.2
     */
    protected function setUp(): void
    {
        $app = $this->createStub(CMSApplicationInterface::class);
        $app->method('get')->willReturnCallback(static fn ($name, $default = null) => $default);

        Factory::$application = $app;

        $this->cacheBase = sys_get_temp_dir() . '/joomla-filestorage-test-' . uniqid();
        mkdir($this->cacheBase);
    }

    /**
     * Cleans up the test environment.
     *
     * @return  void
     *
     * @since   6.2.2
     */
    protected function tearDown(): void
    {
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->cacheBase, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }

        rmdir($this->cacheBase);

        Factory::$application = null;
    }

    /**
     * Returns a storage object writing into the temporary folder
     *
     * @return  FileStorage
     *
     * @since   6.2.2
     */
    private function getStorage(): FileStorage
    {
        return new FileStorage(['cachebase' => $this->cacheBase, 'lifetime' => 15, 'locking' => false]);
    }

    /**
     * Data containing the die() statement is returned unchanged
     *
     * @return  void
     *
     * @since   6.2.2
     */
    public function testGetKeepsGuardInsideData(): void
    {
        $storage = $this->getStorage();
        $data    = serialize(['first' => self::GUARD . self::GUARD, 'second' => 'value']);

        $this->assertTrue($storage->store('test', 'group', $data));
        $this->assertSame($data, $storage->get('test', 'group'));
        $this->assertSame(['first' => self::GUARD . self::GUARD, 'second' => 'value'], unserialize($storage->get('test', 'group')));
    }

    /**
     * Files not starting with the die() statement are rejected
     *
     * @return  void
     *
     * @since   6.2.2
     */
    public function testGetRejectsFileWithoutLeadingGuard(): void
    {
        $storage = $this->getStorage();

        $this->assertTrue($storage->store('test', 'group', 'value'));

        $path = (new \ReflectionMethod($storage, '_getFilePath'))->invoke($storage, 'test', 'group');

        file_put_contents($path, 'value' . self::GUARD);

        $this->assertFalse($storage->get('test', 'group'));
    }

    /**
     * Truncating a locked file must also reset the position left by the preceding read.
     *
     * @since  __DEPLOY_VERSION__
     */
    public function testStoreAfterLockedReadReplacesTheFile(): void
    {
        $storage = $this->getStorage();
        $this->assertTrue($storage->store('test', 'group', 'previous value'));
        $this->assertTrue($storage->lock('test', 'group', 1)->locked);

        try {
            $this->assertSame('previous value', $storage->get('test', 'group'));
            $this->assertTrue($storage->store('test', 'group', 'new'));
        } finally {
            $storage->unlock('test', 'group');
        }

        $this->assertSame('new', $storage->get('test', 'group'));
    }

    /**
     * @since  __DEPLOY_VERSION__
     */
    public static function damagedEntries(): array
    {
        return [
            'invalid guard' => [str_repeat("\0", 128)],
            'guard only'    => [self::GUARD],
        ];
    }

    /**
     * The retry reads to the end of the locked handle before the callback writes to it.
     *
     * @since  __DEPLOY_VERSION__
     */
    #[DataProvider('damagedEntries')]
    public function testCallbackReplacesUnreadableFile(string $damage): void
    {
        $options = ['cachebase' => $this->cacheBase, 'storage' => 'file', 'caching' => true, 'defaultgroup' => 'group'];
        $cache   = new CallbackController($options);
        $calls   = 0;

        $callback = static function () use (&$calls) {
            ++$calls;

            return ['Home'];
        };

        $this->assertSame(['Home'], $cache->get($callback, [], 'test'));
        $file    = glob($this->cacheBase . '/group/*.php')[0];
        $healthy = file_get_contents($file);
        $this->assertSame(\strlen($damage), file_put_contents($file, $damage));
        clearstatcache();

        $this->assertSame(['Home'], $cache->get($callback, [], 'test'));
        $this->assertSame($healthy, file_get_contents($file));
        $this->assertSame(['Home'], (new CallbackController($options))->get($callback, [], 'test'));
        $this->assertSame(2, $calls);
    }
}
