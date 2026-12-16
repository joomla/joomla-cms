<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Base
 *
 * @copyright   (C) 2022 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Plugin;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Registry\Registry;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for \Joomla\CMS\Plugin\CMSPlugin
 *
 * @package     Joomla.UnitTest
 * @subpackage  Plugin
 *
 * @since       4.2.0
 */
#[TestDox('The CMSPlugin')]
class CMSPluginTest extends UnitTestCase
{
    /**
     * @return  void
     *
     * @since   4.2.0
     */
    #[TestDox('has the correct dispatcher')]
    public function testInjectedApplication()
    {
        $app        = $this->createStub(CMSApplicationInterface::class);

        $plugin = new class () extends CMSPlugin {
            public function getApplication(): CMSApplicationInterface
            {
                return parent::getApplication();
            }
        };
        $plugin->setApplication($app);

        $this->assertSame($app, $plugin->getApplication());
    }

    /**
     * @return  void
     *
     * @since   4.2.0
     */
    #[TestDox('has null params when not set')]
    public function testEmptyParams()
    {
        $plugin = new class () extends CMSPlugin {
        };

        $this->assertNull($plugin->params);
    }

    /**
     * @return  void
     *
     * @since   4.2.0
     */
    #[TestDox('gets the injected params from a registry object')]
    public function testInjectedRegistryParams()
    {
        $registry   = new Registry();

        $plugin = new class (['params' => $registry]) extends CMSPlugin {
        };

        $this->assertSame($registry, $plugin->params);
    }

    /**
     * @return  void
     *
     * @since   4.2.0
     */
    #[TestDox('gets the injected params from array')]
    public function testInjectedArrayParams()
    {
        $plugin = new class (['params' => ['test' => 'unit']]) extends CMSPlugin {
        };

        $this->assertSame('unit', $plugin->params->get('test'));
    }

    /**
     * @return  void
     *
     * @since   4.2.0
     */
    #[TestDox('gets the injected name')]
    public function testInjectedName()
    {
        $plugin = new class (['name' => 'test']) extends CMSPlugin {
            public function getName()
            {
                return $this->_name;
            }
        };

        $this->assertSame('test', $plugin->getName());
    }

    /**
     * @return  void
     *
     * @since   4.2.0
     */
    #[TestDox('gets the injected type')]
    public function testInjectedType()
    {
        $plugin = new class (['type' => 'test']) extends CMSPlugin {
            public function getType()
            {
                return $this->_type;
            }
        };

        $this->assertSame('test', $plugin->getType());
    }

    /**
     * @return  void
     *
     * @since   4.2.0
     */
    #[TestDox('can load the language')]
    public function testLoadLanguage()
    {
        $language   = $this->createMock(Language::class);
        $language->expects($this->once())->method('load')->with('plg__', JPATH_ADMINISTRATOR)->willReturn(true);

        $app = $this->createStub(CMSApplicationInterface::class);
        $app->method('getLanguage')->willReturn($language);

        $plugin = new class () extends CMSPlugin {
        };
        $plugin->setApplication($app);
        $plugin->loadLanguage();
    }

    /**
     * @return  void
     *
     * @since   4.2.0
     */
    #[TestDox('can load the language for a custom extension and path')]
    public function testLoadLanguageWithExtensionAndPath()
    {
        $language   = $this->createMock(Language::class);
        $language->expects($this->once())->method('load')->with('test', __DIR__)->willReturn(true);

        $app = $this->createStub(CMSApplicationInterface::class);
        $app->method('getLanguage')->willReturn($language);

        $plugin = new class () extends CMSPlugin {
        };
        $plugin->setApplication($app);
        $plugin->loadLanguage('test', __DIR__);
    }

    /**
     * @return  void
     *
     * @since   4.2.0
     */
    #[TestDox('does not load the language when the path exists')]
    public function testNotLoadLanguageWhenExists()
    {
        $language   = $this->createMock(Language::class);
        $language->method('getPaths')->willReturn(true);
        $language->expects($this->never())->method('load');

        $app = $this->createStub(CMSApplicationInterface::class);
        $app->method('getLanguage')->willReturn($language);

        $plugin = new class () extends CMSPlugin {
        };
        $plugin->setApplication($app);
        $plugin->loadLanguage();
    }
}
