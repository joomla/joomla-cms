<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Installer
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Component\Installer\Administrator\Model;

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Event\Installer\BeforeInstallationEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Installer\Installer;
use Joomla\CMS\Language\Language;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Component\Installer\Administrator\Model\InstallModel;
use Joomla\Database\DatabaseInterface;
use Joomla\Event\Dispatcher;
use Joomla\Input\Input;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for InstallModel
 *
 * @package     Joomla.UnitTest
 * @subpackage  Installer
 * @since       __DEPLOY_VERSION__
 */
class InstallModelTest extends UnitTestCase
{
    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function tearDown(): void
    {
        Factory::$application = null;
        Factory::$language    = null;

        $plugins = new \ReflectionProperty(PluginHelper::class, 'plugins');
        $plugins->setValue(null, null);

        $instances = new \ReflectionProperty(Installer::class, 'instances');
        $instances->setValue(null, null);

        parent::tearDown();
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('Installing from a folder does not pass null package paths to the cleanup')]
    public function testInstallFromFolderDoesNotPassNullPackagePathsToCleanup(): void
    {
        $packageDir = sys_get_temp_dir() . '/com_installer_test_' . uniqid();
        mkdir($packageDir);
        file_put_contents(
            $packageDir . '/installer-cleanup-test.xml',
            '<?xml version="1.0" encoding="UTF-8"?><extension type="plugin" version="6.0" method="upgrade"><name>installer_cleanup_test</name></extension>'
        );

        $this->setupApplication(new Input([
            'installtype'       => 'folder',
            'install_directory' => $packageDir,
        ]));
        $this->setupInstaller();

        $model = $this->createModel(new Dispatcher());

        $deprecations = [];
        set_error_handler(
            static function (int $errno, string $errstr) use (&$deprecations): bool {
                if ($errno === E_DEPRECATED) {
                    $deprecations[] = $errstr;

                    return true;
                }

                return false;
            },
            E_DEPRECATED
        );

        try {
            $result = $model->install();
        } finally {
            restore_error_handler();
            unlink($packageDir . '/installer-cleanup-test.xml');
            rmdir($packageDir);
        }

        $this->assertTrue($result);
        $this->assertSame(
            [],
            array_filter(
                $deprecations,
                static fn (string $message): bool => str_contains($message, 'is_file(): Passing null')
            )
        );
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('Installing a package still cleans the package file and extract directory')]
    public function testInstallStillCleansPackageFileAndExtractDirectory(): void
    {
        $packageFile = tempnam(sys_get_temp_dir(), 'com_installer_package_');
        $extractDir  = sys_get_temp_dir() . '/com_installer_extract_' . uniqid();
        mkdir($extractDir);

        $package = [
            'packagefile' => $packageFile,
            'extractdir'  => $extractDir,
            'dir'         => $extractDir,
            'type'        => 'plugin',
        ];

        $this->setupApplication(new Input(['installtype' => 'upload']));
        $this->setupInstaller();

        $dispatcher = new Dispatcher();
        $dispatcher->addListener(
            'onInstallerBeforeInstallation',
            static function (BeforeInstallationEvent $event) use ($package): void {
                $event->updatePackage($package);
            }
        );

        $model = $this->createModel($dispatcher);

        $this->assertTrue($model->install());
        $this->assertFileDoesNotExist($packageFile);
        $this->assertDirectoryDoesNotExist($extractDir);
    }

    /**
     * Set up the application and language globals needed by the model.
     *
     * @param   Input  $input  The request input
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    private function setupApplication(Input $input): void
    {
        $app = $this->createStub(AdministratorApplication::class);
        $app->method('getInput')->willReturn($input);
        $app->method('get')->willReturnCallback(
            static fn ($key, $default = null) => $key === 'tmp_path' ? sys_get_temp_dir() : $default
        );

        Factory::$application = $app;
        Factory::$language    = new Language();

        $plugins = new \ReflectionProperty(PluginHelper::class, 'plugins');
        $plugins->setValue(null, []);
    }

    /**
     * Replace the installer singleton with a successful installer stub.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    private function setupInstaller(): void
    {
        $installer = $this->createStub(Installer::class);
        $installer->method('findManifest')->willReturn(true);
        $installer->method('install')->willReturn(true);
        $installer->method('get')->willReturn(null);

        $installerClass = new \ReflectionClass(Installer::class);
        $instances      = new \ReflectionProperty(Installer::class, 'instances');
        $instances->setValue(null, [\dirname($installerClass->getFileName()) => $installer]);
    }

    /**
     * Create the model with cache handling disabled.
     *
     * @param   Dispatcher  $dispatcher  The event dispatcher
     *
     * @return  InstallModel
     *
     * @since   __DEPLOY_VERSION__
     */
    private function createModel(Dispatcher $dispatcher): InstallModel
    {
        $model = new class (
            ['dbo' => $this->createStub(DatabaseInterface::class)],
            $this->createStub(MVCFactoryInterface::class)
        ) extends InstallModel {
            protected function cleanCache($group = null)
            {
            }
        };
        $model->setDispatcher($dispatcher);

        return $model;
    }
}
