<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Extension
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Plugin\System\Webauthn\Extension;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Event\Plugin\System\Webauthn\AjaxChallenge;
use Joomla\CMS\Event\Plugin\System\Webauthn\AjaxLogin;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Router\Router;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Database\QueryInterface;
use Joomla\DI\Container;
use Joomla\Event\DispatcherInterface;
use Joomla\Input\Input;
use Joomla\Plugin\System\Webauthn\Authentication;
use Joomla\Plugin\System\Webauthn\Extension\Webauthn;
use Joomla\Registry\Registry;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for the System Webauthn plugin login redirect handling.
 *
 * @since  __DEPLOY_VERSION__
 */
#[TestDox('The System Webauthn plugin')]
class WebauthnPluginTest extends UnitTestCase
{
    /**
     * @var    mixed
     * @since  __DEPLOY_VERSION__
     */
    private $backupApplication;

    /**
     * @var    mixed
     * @since  __DEPLOY_VERSION__
     */
    private $backupContainer;

    /**
     * @var    mixed
     * @since  __DEPLOY_VERSION__
     */
    private $backupLanguage;

    /**
     * @var    array
     * @since  __DEPLOY_VERSION__
     */
    private $backupServer;

    /**
     * @var    mixed
     * @since  __DEPLOY_VERSION__
     */
    private $backupPlugins;

    /**
     * @var    boolean
     * @since  __DEPLOY_VERSION__
     */
    private $backupMultilanguage;

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->backupApplication   = Factory::$application;
        $this->backupContainer     = Factory::$container;
        $this->backupLanguage      = Factory::$language;
        $this->backupServer        = $_SERVER;
        $this->backupPlugins       = (new \ReflectionProperty(PluginHelper::class, 'plugins'))->getValue();
        $this->backupMultilanguage = Multilanguage::$enabled;

        $_SERVER['HTTP_HOST']   = 'localhost';
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $_SERVER['PHP_SELF']    = '/index.php';
        $_SERVER['REQUEST_URI'] = '/index.php';
        Uri::reset();

        Factory::$container = null;
        Factory::getContainer();

        Multilanguage::$enabled = false;
        (new \ReflectionProperty(Route::class, '_router'))->setValue(null, []);
        (new \ReflectionProperty(PluginHelper::class, 'plugins'))->setValue(null, []);
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function tearDown(): void
    {
        Factory::$application = $this->backupApplication;
        Factory::$container   = $this->backupContainer;
        Factory::$language    = $this->backupLanguage;
        $_SERVER              = $this->backupServer;
        Uri::reset();

        Multilanguage::$enabled = $this->backupMultilanguage;
        (new \ReflectionProperty(Route::class, '_router'))->setValue(null, []);
        (new \ReflectionProperty(PluginHelper::class, 'plugins'))->setValue(null, $this->backupPlugins);

        parent::tearDown();
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('converts a numeric menu item return value into an Itemid URL')]
    public function testChallengeConvertsNumericItemidReturnUrl()
    {
        $session = $this->runChallenge('333');

        $this->assertSame('index.php?Itemid=333', $session->get('plg_system_webauthn.returnUrl'));
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('appends the menu item language when multilanguage is enabled')]
    public function testChallengeAppendsMenuLanguageWhenMultilanguageEnabled()
    {
        Multilanguage::$enabled = true;
        $this->mockMenuLanguage('en-GB', 333);

        $session = $this->runChallenge('333');

        $this->assertSame('index.php?Itemid=333&lang=en-GB', $session->get('plg_system_webauthn.returnUrl'));
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('omits the language suffix when the menu item language is all')]
    public function testChallengeOmitsLanguageWhenMenuLanguageIsAll()
    {
        Multilanguage::$enabled = true;
        $this->mockMenuLanguage('*', 101);

        $session = $this->runChallenge('101');

        $this->assertSame('index.php?Itemid=101', $session->get('plg_system_webauthn.returnUrl'));
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('keeps an internal return URL unchanged')]
    public function testChallengeKeepsInternalReturnUrl()
    {
        $session = $this->runChallenge('index.php?option=com_users&view=profile');

        $this->assertSame('index.php?option=com_users&view=profile', $session->get('plg_system_webauthn.returnUrl'));
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('falls back to the site root for an external return URL')]
    public function testChallengeFallsBackForExternalReturnUrl()
    {
        $session = $this->runChallenge('https://example.org/phish');

        $this->assertSame(Uri::base(), $session->get('plg_system_webauthn.returnUrl'));
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('routes the post-login redirect through the SEF router')]
    public function testLoginRedirectsThroughRoute()
    {
        $redirectUrl = null;
        $session     = $this->createSession([
            'plg_system_webauthn.returnUrl' => 'index.php?Itemid=333',
            'plg_system_webauthn.userId'    => 0,
        ]);

        $uri    = new Uri('/student-home');
        $router = $this->createStub(Router::class);
        $router->method('build')->willReturn($uri);
        (new \ReflectionProperty(Route::class, '_router'))->setValue(null, ['site' => $router]);

        $app    = $this->createApplication($session, new Input(), $redirectUrl);
        $plugin = $this->createPlugin($app);
        $plugin->onAjaxWebauthnLogin(new AjaxLogin('onAjaxWebauthnLogin'));

        $this->assertSame('/student-home', $redirectUrl);
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('leaves a non-routable return URL unchanged when redirecting')]
    public function testLoginLeavesAbsoluteReturnUrlUnchanged()
    {
        $redirectUrl = null;
        $session     = $this->createSession([
            'plg_system_webauthn.returnUrl' => 'https://localhost/dashboard',
            'plg_system_webauthn.userId'    => 0,
        ]);

        $app    = $this->createApplication($session, new Input(), $redirectUrl);
        $plugin = $this->createPlugin($app);
        $plugin->onAjaxWebauthnLogin(new AjaxLogin('onAjaxWebauthnLogin'));

        $this->assertSame('https://localhost/dashboard', $redirectUrl);
    }

    /**
     * Runs the challenge handler for a decoded return value.
     *
     * @param   string  $returnUrl  The decoded return value
     *
     * @return  object  The session used by the plugin
     *
     * @since   __DEPLOY_VERSION__
     */
    private function runChallenge(string $returnUrl): object
    {
        $session = $this->createSession([
            'plg_system_webauthn.returnUrl' => Uri::current(),
        ]);
        $input = new Input([
            'username'  => '',
            'returnUrl' => base64_encode($returnUrl),
        ]);

        $redirectUrl = null;
        $app         = $this->createApplication($session, $input, $redirectUrl);
        $plugin      = $this->createPlugin($app);

        $plugin->onAjaxWebauthnChallenge(new AjaxChallenge('onAjaxWebauthnChallenge'));

        return $session;
    }

    /**
     * Creates the plugin under test.
     *
     * @param   CMSApplication  $app  The application
     *
     * @return  Webauthn
     *
     * @since   __DEPLOY_VERSION__
     */
    private function createPlugin(CMSApplication $app): Webauthn
    {
        $plugin = new Webauthn(
            ['name' => 'webauthn', 'type' => 'system', 'params' => []],
            new Authentication()
        );
        $plugin->setApplication($app);

        return $plugin;
    }

    /**
     * Creates a CMS application double.
     *
     * @param   object       $session      The session
     * @param   Input        $input        The input
     * @param   string|null  $redirectUrl  Captured redirect URL
     *
     * @return  CMSApplication
     *
     * @since   __DEPLOY_VERSION__
     */
    private function createApplication(object $session, Input $input, ?string &$redirectUrl): CMSApplication
    {
        $language = $this->createStub(Language::class);
        $language->method('getPaths')->willReturn(['loaded' => true]);
        $language->method('_')->willReturnArgument(0);

        Factory::$language = $language;

        $dispatcher = $this->createStub(DispatcherInterface::class);

        $app = new class ($session, $input, $language, $dispatcher, $redirectUrl) extends CMSApplication {
            /**
             * @param   object               $sessionStore     The session
             * @param   Input                $inputStore       The input
             * @param   Language             $languageStore    The language
             * @param   DispatcherInterface  $dispatcherStore  The dispatcher
             * @param   string|null          $redirectUrl      Captured redirect URL
             */
            public function __construct(
                private object $sessionStore,
                private Input $inputStore,
                private Language $languageStore,
                private DispatcherInterface $dispatcherStore,
                private ?string &$redirectUrl
            ) {
            }

            public function doExecute()
            {
            }

            public function getSession()
            {
                return $this->sessionStore;
            }

            public function getInput(): Input
            {
                return $this->inputStore;
            }

            public function getLanguage()
            {
                return $this->languageStore;
            }

            public function getName()
            {
                return 'site';
            }

            public function isClient($identifier)
            {
                return $identifier === 'site';
            }

            public function getLanguageFilter()
            {
                return Multilanguage::$enabled;
            }

            public function getDispatcher()
            {
                return $this->dispatcherStore;
            }

            public function redirect($url, $status = 303)
            {
                $this->redirectUrl = $url;
            }

            public function get($key, $default = null)
            {
                return $default;
            }
        };

        Factory::$application = $app;

        return $app;
    }

    /**
     * Creates an in-memory session.
     *
     * @param   array  $data  Initial session data
     *
     * @return  object
     *
     * @since   __DEPLOY_VERSION__
     */
    private function createSession(array $data): object
    {
        return new class ($data) {
            /**
             * @var    array
             */
            private $data;

            /**
             * @param   array  $data  Initial session data
             */
            public function __construct(array $data)
            {
                $this->data = $data;
            }

            /**
             * @param   string  $key      The session key
             * @param   mixed   $default  The default value
             *
             * @return  mixed
             */
            public function get($key, $default = null)
            {
                return $this->data[$key] ?? $default;
            }

            /**
             * @param   string  $key    The session key
             * @param   mixed   $value  The value to store
             *
             * @return  mixed
             */
            public function set($key, $value)
            {
                $this->data[$key] = $value;

                return $value;
            }
        };
    }

    /**
     * Mocks the menu language lookup.
     *
     * @param   string  $language  The menu language
     * @param   int     $itemId    The menu item id
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    private function mockMenuLanguage(string $language, int $itemId): void
    {
        $query = $this->createMock(QueryInterface::class);
        $query->method('select')->willReturnSelf();
        $query->method('from')->willReturnSelf();
        $query->method('where')->willReturnSelf();
        $query->expects($this->once())
            ->method('bind')
            ->with(':id', $itemId, ParameterType::INTEGER)
            ->willReturnSelf();

        $db = $this->createStub(DatabaseInterface::class);
        $db->method('createQuery')->willReturn($query);
        $db->method('quoteName')->willReturnArgument(0);
        $db->method('setQuery')->willReturnSelf();
        $db->method('loadResult')->willReturn($language);

        $container = new Container();
        $container->share('config', new Registry(), true);
        $container->share(DatabaseInterface::class, $db, true);
        Factory::$container = $container;
    }
}
