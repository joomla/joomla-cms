<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Extension
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Plugin\Sampledata\Testing\Extension;

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Component\ComponentRecord;
use Joomla\CMS\Event\Plugin\AjaxEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\User\User;
use Joomla\Input\Input;
use Joomla\Plugin\SampleData\Testing\Extension\Testing;
use Joomla\Session\SessionInterface;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Test class for the Testing sample data plugin
 *
 * @package     Joomla.UnitTest
 * @subpackage  Sampledata
 *
 * @since       6.2.0
 */
#[TestDox('The Testing sample data plugin')]
class TestingTest extends UnitTestCase
{
    /**
     * The application which was set before the test ran.
     *
     * @var    ?\Joomla\CMS\Application\CMSApplicationInterface
     * @since  6.2.0
     */
    private $backupApplication;

    /**
     * The query string which was set before the test ran.
     *
     * @var    array
     * @since  6.2.0
     */
    private $backupGet;

    /**
     * The component cache which was set before the test ran.
     *
     * @var    array
     * @since  6.2.0
     */
    private $backupComponents;

    /**
     * Sets up the fixture.
     *
     * @return  void
     *
     * @since   6.2.0
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->backupApplication = Factory::$application;
        $this->backupGet         = $_GET;
        $this->backupComponents  = $this->componentCache();

        // Seed the component cache so that the plugin does not query the database for the component states.
        $this->componentCache(['com_joomlaupdate' => new ComponentRecord(['enabled' => 0])]);
    }

    /**
     * Restores the global state.
     *
     * @return  void
     *
     * @since   6.2.0
     */
    protected function tearDown(): void
    {
        Factory::$application = $this->backupApplication;
        $_GET                 = $this->backupGet;
        $this->componentCache($this->backupComponents);

        parent::tearDown();
    }

    /**
     * Reads or writes the component cache of the component helper.
     *
     * @param   ?array  $components  The cache to write, null to only read it
     *
     * @return  array
     *
     * @since   6.2.0
     */
    private function componentCache(?array $components = null): array
    {
        $property = new \ReflectionProperty(ComponentHelper::class, 'components');

        if ($components !== null) {
            $property->setValue(null, $components);
        }

        return $property->getValue();
    }

    /**
     * The numbers of the steps which write to the database.
     *
     * @return  array
     *
     * @since   6.2.0
     */
    public static function stepProvider(): array
    {
        return [[1], [2], [3], [4], [5], [6], [7], [8]];
    }

    /**
     * @param   integer  $step  The step to call
     *
     * @return  void
     *
     * @since   6.2.0
     */
    #[DataProvider('stepProvider')]
    #[TestDox('does not apply a step when the request carries no CSRF token')]
    public function testStepIsNotAppliedWithoutToken(int $step)
    {
        $_GET = [];

        $session = $this->createStub(SessionInterface::class);
        $session->method('getToken')->willReturn('0123456789abcdef');

        $app = $this->createStub(AdministratorApplication::class);
        $app->method('getInput')->willReturn(new Input(['type' => 'testing']));
        $app->method('getSession')->willReturn($session);
        $app->method('getIdentity')->willReturn(new User());
        $app->method('getLanguage')->willReturn($this->createStub(Language::class));
        $app->method('get')->willReturn('secret');

        Factory::$application = $app;

        $plugin = new Testing(['name' => 'testing', 'type' => 'sampledata', 'params' => []]);
        $plugin->setApplication($app);

        $method = 'onAjaxSampledataApplyStep' . $step;
        $event  = new AjaxEvent($method, ['subject' => $app]);

        $plugin->$method($event);

        $this->assertNull($event->getArgument('result'));
    }
}
