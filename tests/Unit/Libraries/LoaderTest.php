<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Loader
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries;

use Joomla\Tests\Unit\UnitTestCase;

/**
 * Test class for JLoader realpath containment boundaries.
 *
 * @since   __DEPLOY_VERSION__
 */
class LoaderTest extends UnitTestCase
{
    /**
     * Temporary directory root for autoload containment tests.
     *
     * @var  string
     *
     * @since   __DEPLOY_VERSION__
     */
    private $tmpRoot;

    /**
     * Set up temporary namespace and prefix directories plus sibling directories sharing the same prefix.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->tmpRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'jloader_unit_' . uniqid('', true);
        mkdir($this->tmpRoot . '/ns', 0777, true);
        mkdir($this->tmpRoot . '/ns_sibling', 0777, true);
        mkdir($this->tmpRoot . '/pfx', 0777, true);
        mkdir($this->tmpRoot . '/pfx_sibling', 0777, true);

        file_put_contents(
            $this->tmpRoot . '/ns/ValidPsrClass.php',
            "<?php namespace JLoaderTestNs; class ValidPsrClass {}
"
        );
        file_put_contents(
            $this->tmpRoot . '/ns_sibling/OutsidePsrClass.php',
            "<?php \$GLOBALS['__jloader_test_outside_psr'] = true;
"
        );
        file_put_contents(
            $this->tmpRoot . '/pfx/validpfx.php',
            "<?php class JLoaderTestPfxValidpfx {}
"
        );
        file_put_contents(
            $this->tmpRoot . '/pfx_sibling/outsidepfx.php',
            "<?php \$GLOBALS['__jloader_test_outside_pfx'] = true;
"
        );

        $GLOBALS['__jloader_test_outside_psr'] = false;
        $GLOBALS['__jloader_test_outside_pfx'] = false;

        \JLoader::registerNamespace('JLoaderTestNs', $this->tmpRoot . '/ns', true, false, 'psr4');
        \JLoader::registerPrefix('JLoaderTestPfx', $this->tmpRoot . '/pfx', true, false);
    }

    /**
     * Remove temporary fixture directories.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function tearDown(): void
    {
        unset($GLOBALS['__jloader_test_outside_psr'], $GLOBALS['__jloader_test_outside_pfx']);

        if (is_dir($this->tmpRoot)) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($this->tmpRoot, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );

            foreach ($iterator as $item) {
                if ($item->isDir()) {
                    @rmdir($item->getPathname());
                } else {
                    @unlink($item->getPathname());
                }
            }

            @rmdir($this->tmpRoot);
        }

        parent::tearDown();
    }

    /**
     * Legitimate PSR-4 classes inside the registered namespace root load normally,
     * while sibling-prefix paths outside the directory boundary are rejected.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testLoadByPsrEnforcesDirectoryBoundary(): void
    {
        $this->assertTrue(\JLoader::loadByPsr('JLoaderTestNs\\ValidPsrClass'));
        $this->assertFalse(\JLoader::loadByPsr('JLoaderTestNs\\..\\ns_sibling\\OutsidePsrClass'));
        $this->assertFalse($GLOBALS['__jloader_test_outside_psr']);
    }

    /**
     * Legitimate prefix classes inside the registered base root load normally,
     * while sibling-prefix paths outside the directory boundary are rejected.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testPrefixAutoloadEnforcesDirectoryBoundary(): void
    {
        $this->assertTrue(\JLoader::_autoload('JLoaderTestPfxValidpfx'));
        $this->assertFalse(\JLoader::_autoload('JLoaderTestPfx/../pfx_sibling/outsidepfx'));
        $this->assertFalse($GLOBALS['__jloader_test_outside_pfx']);
    }
}
