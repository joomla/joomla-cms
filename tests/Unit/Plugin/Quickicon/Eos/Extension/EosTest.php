<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Extension
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Plugin\Quickicon\Eos\Extension;

use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Joomla\Input\Input;
use Joomla\Plugin\Quickicon\Eos\Extension\Eos;
use Joomla\Registry\Registry;
use Joomla\Session\SessionInterface;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\TestDox;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Test class for the end of support quickicon plugin
 *
 * @package     Joomla.UnitTest
 * @subpackage  Quickicon
 *
 * @since       6.2.0
 */
#[TestDox('The end of support quickicon plugin')]
class EosTest extends UnitTestCase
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
     * The identifier of the message the fixture snoozes.
     *
     * @var    integer
     * @since  6.2.0
     */
    private const MESSAGE_ID = 4;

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
     * The parameters of the plugin under test.
     *
     * @var    Registry
     * @since  6.2.0
     */
    private $params;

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

        parent::tearDown();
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
        // The same hash as Session::getFormToken() builds, for the user of the stubbed session.
        return md5(self::SECRET . '0' . self::SESSION_TOKEN);
    }

    /**
     * Creates the plugin with a snoozable message in place and puts the given query string in place.
     *
     * @param   array  $query  The query string of the request
     *
     * @return  Eos
     *
     * @since   6.2.0
     */
    private function createPlugin(array $query): Eos
    {
        $_GET = $query;

        $user = $this->createStub(User::class);
        $user->method('authorise')->willReturn(true);
        $user->id = 0;

        $session = $this->createStub(SessionInterface::class);
        $session->method('getToken')->willReturn(self::SESSION_TOKEN);
        $session->method('get')->willReturn($user);

        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnArgument(0);

        $app = $this->createStub(AdministratorApplication::class);
        $app->method('getInput')->willReturn(new Input([]));
        $app->method('getSession')->willReturn($session);
        $app->method('getIdentity')->willReturn($user);
        $app->method('getLanguage')->willReturn($language);
        $app->method('get')->willReturn(self::SECRET);

        Factory::$application = $app;

        $db = $this->createStub(DatabaseInterface::class);
        $db->method('createQuery')->willReturn($this->getQueryStub($db));
        $db->method('quoteName')->willReturnArgument(0);
        $db->method('quote')->willReturnArgument(0);
        $db->method('setQuery')->willReturnSelf();
        $db->method('execute')->willReturn(true);

        $this->params = new Registry(['last_snoozed_id' => 0]);

        $plugin = new Eos(['name' => 'eos', 'type' => 'quickicon', 'params' => $this->params]);
        $plugin->setApplication($app);
        $plugin->setDatabase($db);

        /*
         * Which message is current depends on how far away the end of support date is, and after the last
         * message there is nothing left to snooze. Put a snoozable message in place so that the handler
         * reaches the checks whatever the date of the test run is.
         */
        $message = new \ReflectionProperty(Eos::class, 'currentMessage');
        $message->setValue(
            $plugin,
            [
                'id'          => self::MESSAGE_ID,
                'messageText' => 'PLG_QUICKICON_EOS_MESSAGE_WARNING_SUPPORT_ENDING',
                'messageType' => 'warning',
                'messageLink' => 'https://joomla.org',
                'snoozable'   => true,
            ]
        );

        $initialized = new \ReflectionProperty(Eos::class, 'messagesInitialized');
        $initialized->setValue($plugin, true);

        return $plugin;
    }

    /**
     * @return  void
     *
     * @since   6.2.0
     */
    #[TestDox('does not snooze the notification when the request carries no CSRF token')]
    public function testSnoozeIsRejectedWithoutToken()
    {
        $plugin = $this->createPlugin([]);

        try {
            $plugin->onAjaxEos();
            $this->fail('The handler did not refuse a request without a CSRF token.');
        } catch (NotAllowed $e) {
            $this->assertSame('JINVALID_TOKEN_NOTICE', $e->getMessage());
            $this->assertSame(403, $e->getCode());
        }

        $this->assertSame(0, $this->params->get('last_snoozed_id'));
    }

    /**
     * @return  void
     *
     * @since   6.2.0
     */
    #[TestDox('does not snooze the notification when the request carries a wrong CSRF token')]
    public function testSnoozeIsRejectedWithWrongToken()
    {
        $plugin = $this->createPlugin([md5('wrong token') => 1]);

        try {
            $plugin->onAjaxEos();
            $this->fail('The handler did not refuse a request with a wrong CSRF token.');
        } catch (NotAllowed $e) {
            $this->assertSame('JINVALID_TOKEN_NOTICE', $e->getMessage());
            $this->assertSame(403, $e->getCode());
        }

        $this->assertSame(0, $this->params->get('last_snoozed_id'));
    }

    /**
     * @return  void
     *
     * @since   6.2.0
     */
    #[TestDox('snoozes the notification when the request carries a valid CSRF token')]
    public function testSnoozeIsAppliedWithToken()
    {
        $plugin = $this->createPlugin([$this->validToken() => 1]);

        $this->assertSame('', $plugin->onAjaxEos());
        $this->assertSame(self::MESSAGE_ID, $this->params->get('last_snoozed_id'));
    }

    /**
     * @return  void
     *
     * @since   6.2.0
     */
    #[TestDox('accepts the CSRF token from the request header')]
    public function testSnoozeIsAppliedWithTokenInHeader()
    {
        $backupServer                 = $_SERVER;
        $_SERVER['HTTP_X_CSRF_TOKEN'] = $this->validToken();

        try {
            $plugin = $this->createPlugin([]);

            $this->assertSame('', $plugin->onAjaxEos());
        } finally {
            $_SERVER = $backupServer;
        }

        $this->assertSame(self::MESSAGE_ID, $this->params->get('last_snoozed_id'));
    }
}
