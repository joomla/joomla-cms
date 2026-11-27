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
use Joomla\CMS\Cache\Storage\FileStorage;
use Joomla\CMS\Factory;
use Joomla\Tests\Unit\UnitTestCase;

/**
 * Tests for FileStorage.
 *
 * @package     Joomla.UnitTest
 * @subpackage  Cache
 * @since       __DEPLOY_VERSION__
 */
class FileStorageTest extends UnitTestCase
{
    /**
     * The die() statement prepended to every cache file
     *
     * @var    string
     * @since  __DEPLOY_VERSION__
     */
    private const GUARD = '<?php die("Access Denied"); ?>#x#';

    /**
     * Temporary cache folder
     *
     * @var    string
     * @since  __DEPLOY_VERSION__
     */
    private $cacheBase;

    /**
     * Sets up the test environment.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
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
     * @since   __DEPLOY_VERSION__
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
     * @since   __DEPLOY_VERSION__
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
     * @since   __DEPLOY_VERSION__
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
     * @since   __DEPLOY_VERSION__
     */
    public function testGetRejectsFileWithoutLeadingGuard(): void
    {
        $storage = $this->getStorage();

        $this->assertTrue($storage->store('test', 'group', 'value'));

        $path = (new \ReflectionMethod($storage, '_getFilePath'))->invoke($storage, 'test', 'group');

        file_put_contents($path, 'value' . self::GUARD);

        $this->assertFalse($storage->get('test', 'group'));
    }
}
