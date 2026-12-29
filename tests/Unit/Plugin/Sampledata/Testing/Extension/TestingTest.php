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
     * The token of the stubbed session.
     *
     * @var    string
     * @since  6.2.0
     */
    private const SESSION_TOKEN = '0123456789abcdef';

    /**
     * The secret of the stubbed application.
     *
     * @var    string
     * @since  6.2.0
     */
    private const SECRET = 'secret';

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
     * Creates the administrator application the plugin runs in and puts the given query string in place.
     *
     * @param   array  $query  The query string of the request
     *
     * @return  AdministratorApplication
     *
     * @since   6.2.0
     */
    private function createApplication(array $query): AdministratorApplication
    {
        $_GET = $query;

        $user = new User();

        $session = $this->createStub(SessionInterface::class);
        $session->method('getToken')->willReturn(self::SESSION_TOKEN);
        $session->method('get')->willReturn($user);

        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnArgument(0);

        $app = $this->createStub(AdministratorApplication::class);
        $app->method('getInput')->willReturn(new Input(['type' => 'testing']));
        $app->method('getSession')->willReturn($session);
        $app->method('getIdentity')->willReturn($user);
        $app->method('getLanguage')->willReturn($language);
        $app->method('get')->willReturn(self::SECRET);

        Factory::$application = $app;

        return $app;
    }

    /**
     * Returns the CSRF token which the stubbed application accepts.
     *
     * @return  string
     *
     * @since   6.2.0
     */
    private function validToken(): string
    {
        // The same hash as Session::getFormToken() builds, for the guest user of the stubbed session.
        return md5(self::SECRET . '0' . self::SESSION_TOKEN);
    }

    /**
     * Runs a step of the plugin against the given query string.
     *
     * @param   integer  $step   The step to call
     * @param   array    $query  The query string of the request
     *
     * @return  mixed  The result the handler added to the event
     *
     * @since   6.2.0
     */
    private function applyStep(int $step, array $query)
    {
        $app = $this->createApplication($query);

        $plugin = new Testing(['name' => 'testing', 'type' => 'sampledata', 'params' => []]);
        $plugin->setApplication($app);

        $method = 'onAjaxSampledataApplyStep' . $step;
        $event  = new AjaxEvent($method, ['subject' => $app]);

        $plugin->$method($event);

        return $event->getArgument('result');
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
        $this->assertNull($this->applyStep($step, []));
    }

    /**
     * @param   integer  $step  The step to call
     *
     * @return  void
     *
     * @since   6.2.0
     */
    #[DataProvider('stepProvider')]
    #[TestDox('does not apply a step when the request carries a wrong CSRF token')]
    public function testStepIsNotAppliedWithWrongToken(int $step)
    {
        $this->assertNull($this->applyStep($step, [md5('wrong token') => 1]));
    }

    /**
     * @param   integer  $step  The step to call
     *
     * @return  void
     *
     * @since   6.2.0
     */
    #[DataProvider('stepProvider')]
    #[TestDox('applies a step when the request carries a valid CSRF token')]
    public function testStepIsAppliedWithToken(int $step)
    {
        $result = $this->applyStep($step, [$this->validToken() => 1]);

        /*
         * The handler ran past the token check and reported itself. The component cache of the fixture
         * holds no component the steps write to, so each of them answers with its skipped message instead
         * of creating anything.
         */
        $this->assertIsArray($result);
        $this->assertTrue($result[0]['success']);
        $this->assertSame('PLG_SAMPLEDATA_TESTING_STEP_SKIPPED', $result[0]['message']);
    }

    /**
     * @return  void
     *
     * @since   6.2.0
     */
    #[TestDox('accepts the CSRF token from the request header')]
    public function testStepIsAppliedWithTokenInHeader()
    {
        $backupServer                     = $_SERVER;
        $_SERVER['HTTP_X_CSRF_TOKEN']     = $this->validToken();

        try {
            $result = $this->applyStep(1, []);
        } finally {
            $_SERVER = $backupServer;
        }

        $this->assertIsArray($result);
        $this->assertTrue($result[0]['success']);
    }
}
