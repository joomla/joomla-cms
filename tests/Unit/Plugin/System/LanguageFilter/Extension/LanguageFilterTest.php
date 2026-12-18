<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  System.languagefilter
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Plugin\System\LanguageFilter\Extension;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Cache\CacheController;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Cache\Controller\OutputController;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\LanguageFactoryInterface;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Router\Router;
use Joomla\CMS\Uri\Uri;
use Joomla\DI\Container;
use Joomla\Input\Cookie;
use Joomla\Input\Input;
use Joomla\Plugin\System\LanguageFilter\Extension\LanguageFilter;
use Joomla\Registry\Registry;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Test class for \Joomla\Plugin\System\LanguageFilter\Extension\LanguageFilter
 *
 * @since  __DEPLOY_VERSION__
 */
#[CoversMethod(LanguageFilter::class, 'parseRule')]
#[CoversMethod(LanguageFilter::class, 'setLanguageApplicationState')]
class LanguageFilterTest extends UnitTestCase
{
    /**
     * Saved global application instance.
     *
     * @var    mixed
     * @since  __DEPLOY_VERSION__
     */
    private $savedApp;

    /**
     * Saved global DI container instance.
     *
     * @var    mixed
     * @since  __DEPLOY_VERSION__
     */
    private $savedContainer;

    /**
     * Saved HTTP_ACCEPT_LANGUAGE header.
     *
     * @var    string|null
     * @since  __DEPLOY_VERSION__
     */
    private ?string $savedAcceptLanguage = null;

    /**
     * Setup test environment.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->savedApp            = Factory::$application;
        $this->savedContainer      = Factory::$container;
        $this->savedAcceptLanguage = $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? null;

        $languages = self::buildLanguageMap();

        $cacheController = new class ($languages) extends OutputController {
            private array $data;

            public function __construct(array $data)
            {
                $this->data = $data;
            }

            public function contains($id, $group = null)
            {
                return $id === 'languages';
            }

            public function get($id, $group = null)
            {
                return $this->data;
            }
        };

        $cacheFactory = new class ($cacheController) implements CacheControllerFactoryInterface {
            private CacheController $controller;

            public function __construct(CacheController $controller)
            {
                $this->controller = $controller;
            }

            public function createCacheController($type = 'output', $options = []): CacheController
            {
                return $this->controller;
            }
        };

        $container = new Container();
        $container->set(CacheControllerFactoryInterface::class, $cacheFactory);
        Factory::$container = $container;
    }

    /**
     * Restore global state.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function tearDown(): void
    {
        Factory::$application = $this->savedApp;
        Factory::$container   = $this->savedContainer;

        if ($this->savedAcceptLanguage === null) {
            unset($_SERVER['HTTP_ACCEPT_LANGUAGE']);
        } else {
            $_SERVER['HTTP_ACCEPT_LANGUAGE'] = $this->savedAcceptLanguage;
        }

        parent::tearDown();
    }

    /**
     * Matrix data provider: remove_default_prefix x Accept-Language x cookie at "/".
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function getHomepageMatrixData(): array
    {
        $acceptMap = [
            'cs'   => 'cs-CZ',
            'de'   => 'de-DE',
            'en'   => 'en-GB',
            'pl'   => 'pl-PL',
            'none' => null,
        ];

        $cookieMap = [
            'none' => null,
            'cs'   => 'cs-CZ',
            'de'   => 'de-DE',
        ];

        $cases = [];

        foreach ([true, false] as $removeDefaultPrefix) {
            foreach ($acceptMap as $acceptKey => $acceptHeader) {
                foreach ($cookieMap as $cookieKey => $cookieLang) {
                    $prefixLabel = $removeDefaultPrefix ? 'yes' : 'no';
                    $caseName    = "remove_default_prefix=$prefixLabel, Accept-Language=$acceptKey, cookie=$cookieKey";

                    if ($removeDefaultPrefix) {
                        if ($cookieLang !== null) {
                            // Stored preference keeps bare "/" on default language (#43228).
                            $expectedStatus   = 200;
                            $expectedLocation = null;
                            $expectedLang     = 'cs-CZ';
                            $expectedCookie   = 'cs-CZ';
                            $expectedVary     = false;
                        } elseif ($acceptKey !== 'none' && $acceptKey !== 'cs') {
                            // First-time visitor preferring non-default published language redirects 302 to /xx/.
                            $expectedStatus   = 302;
                            $expectedLocation = 'http://localhost/' . $acceptKey . '/';
                            $expectedLang     = null;
                            $expectedCookie   = null;
                            $expectedVary     = true;
                        } else {
                            // First-time visitor preferring default language or unsupported/none stays on "/".
                            $expectedStatus   = 200;
                            $expectedLocation = null;
                            $expectedLang     = 'cs-CZ';
                            $expectedCookie   = 'cs-CZ';
                            $expectedVary     = true;
                        }
                    } else {
                        if ($cookieLang !== null) {
                            $targetSef        = $cookieKey === 'cs' ? 'cz' : $cookieKey;
                            $expectedStatus   = 301;
                            $expectedLocation = 'http://localhost/' . $targetSef . '/';
                            $expectedLang     = null;
                            $expectedCookie   = null;
                            $expectedVary     = false;
                        } elseif ($acceptKey !== 'none') {
                            $targetSef        = $acceptKey === 'cs' ? 'cz' : $acceptKey;
                            $expectedStatus   = 302;
                            $expectedLocation = 'http://localhost/' . $targetSef . '/';
                            $expectedLang     = null;
                            $expectedCookie   = null;
                            $expectedVary     = true;
                        } else {
                            $expectedStatus   = 301;
                            $expectedLocation = 'http://localhost/cz/';
                            $expectedLang     = null;
                            $expectedCookie   = null;
                            $expectedVary     = true;
                        }
                    }

                    $cases[$caseName] = [
                        $removeDefaultPrefix,
                        $acceptHeader,
                        $cookieLang,
                        $expectedStatus,
                        $expectedLocation,
                        $expectedLang,
                        $expectedCookie,
                        $expectedVary,
                    ];
                }
            }
        }

        return $cases;
    }

    /**
     * Tests the full homepage "/" matrix across remove_default_prefix, Accept-Language, and stored cookie.
     *
     * @param   bool         $removeDefaultPrefix  Whether Remove URL Language Code is enabled.
     * @param   string|null  $acceptLanguage       Accept-Language header value.
     * @param   string|null  $cookieLanguage       Stored language preference.
     * @param   int          $expectedStatus       Expected HTTP status (200, 301, or 302).
     * @param   string|null  $expectedLocation     Expected Location header on redirect.
     * @param   string|null  $expectedLang         Expected resolved language on 200.
     * @param   string|null  $expectedCookie       Expected Set-Cookie / session language stored on 200.
     * @param   bool         $expectedVary         Whether Vary: Accept-Language must be present.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('getHomepageMatrixData')]
    public function testHomepageLanguageResolutionMatrix(
        bool $removeDefaultPrefix,
        ?string $acceptLanguage,
        ?string $cookieLanguage,
        int $expectedStatus,
        ?string $expectedLocation,
        ?string $expectedLang,
        ?string $expectedCookie,
        bool $expectedVary
    ): void {
        $result = $this->runRouterParse(
            'http://localhost/',
            '',
            [
                'remove_default_prefix' => $removeDefaultPrefix ? 1 : 0,
                'detect_browser'        => 1,
                'lang_cookie'           => 1,
            ],
            $acceptLanguage,
            $cookieLanguage
        );

        $this->assertSame($expectedStatus, $result['status']);
        $this->assertSame($expectedLocation, $result['location']);
        $this->assertSame($expectedLang, $result['resolvedLang']);
        $this->assertSame($expectedCookie, $result['setCookieLang']);
        $this->assertSame($expectedVary, \in_array('Accept-Language', $result['headers']['Vary'] ?? [], true));
    }

    /**
     * Tests that prefixless deep URLs (e.g. /some-article) never redirect and always use default language.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testPrefixlessDeepUrlNeverRedirects(): void
    {
        foreach ([null, 'cs-CZ', 'de-DE'] as $cookie) {
            $result = $this->runRouterParse(
                'http://localhost/some-article',
                'some-article',
                [
                    'remove_default_prefix' => 1,
                    'detect_browser'        => 1,
                    'lang_cookie'           => 1,
                ],
                'de-DE',
                $cookie
            );

            $this->assertSame(200, $result['status']);
            $this->assertNull($result['location']);
            $this->assertSame('cs-CZ', $result['resolvedLang']);
            $this->assertSame('cs-CZ', $result['setCookieLang']);
            $this->assertArrayNotHasKey('Vary', $result['headers']);
        }
    }

    /**
     * Tests that prefixed URLs (e.g. /en/ or /en/some-article) never redirect and persist the language cookie.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testPrefixedUrlsNeverRedirectAndSetCookie(): void
    {
        foreach (['en/', 'en/some-article'] as $path) {
            $result = $this->runRouterParse(
                'http://localhost/' . $path,
                $path,
                [
                    'remove_default_prefix' => 1,
                    'detect_browser'        => 1,
                    'lang_cookie'           => 1,
                ],
                'de-DE',
                null
            );

            $this->assertSame(200, $result['status']);
            $this->assertNull($result['location']);
            $this->assertSame('en-GB', $result['resolvedLang']);
            $this->assertSame('en-GB', $result['setCookieLang']);
        }
    }

    /**
     * Tests that clicking the default-language switcher ("/") from /de/ (de-DE cookie) stays on "/"
     * without looping and updates the stored preference to cs-CZ (both cookie and session modes).
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testDefaultLanguageSwitcherFromPrefixedPageDoesNotLoop(): void
    {
        foreach ([0, 1] as $langCookieMode) {
            $result = $this->runRouterParse(
                'http://localhost/',
                '',
                [
                    'remove_default_prefix' => 1,
                    'detect_browser'        => 1,
                    'lang_cookie'           => $langCookieMode,
                ],
                'de-DE',
                'de-DE'
            );

            $this->assertSame(200, $result['status']);
            $this->assertNull($result['location']);
            $this->assertSame('cs-CZ', $result['resolvedLang']);

            if ($langCookieMode === 1) {
                $this->assertSame('cs-CZ', $result['setCookieLang']);
            } else {
                $this->assertSame('cs-CZ', $result['sessionLang']);
            }
        }
    }

    /**
     * Tests SEF without URL rewriting (sef_rewrite=0) and subfolder installs.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testSefWithoutRewriteAndSubfolderRedirect(): void
    {
        $resultNoRewrite = $this->runRouterParse(
            'http://localhost/index.php',
            '',
            [
                'remove_default_prefix' => 1,
                'detect_browser'        => 1,
                'lang_cookie'           => 0,
            ],
            'de-DE',
            null,
            0
        );

        $this->assertSame(302, $resultNoRewrite['status']);
        $this->assertSame('http://localhost/index.php/de/', $resultNoRewrite['location']);
        $this->assertContains('Accept-Language', $resultNoRewrite['headers']['Vary'] ?? []);

        $resultSubfolder = $this->runRouterParse(
            'http://localhost/sub/',
            '',
            [
                'remove_default_prefix' => 1,
                'detect_browser'        => 1,
                'lang_cookie'           => 0,
            ],
            'de-DE',
            null,
            1,
            'http://localhost/sub/'
        );

        $this->assertSame(302, $resultSubfolder['status']);
        $this->assertSame('http://localhost/sub/de/', $resultSubfolder['location']);
    }

    /**
     * Tests that a site with only one published content language never redirects or sends Vary.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testSinglePublishedLanguageNeverRedirects(): void
    {
        $singleLang = [
            'cs-CZ' => (object) ['lang_code' => 'cs-CZ', 'sef' => 'cz', 'access' => 1, 'sitename' => ''],
        ];
        $singleSef = [
            'cz' => $singleLang['cs-CZ'],
        ];

        $result = $this->runRouterParse(
            'http://localhost/',
            '',
            [
                'remove_default_prefix' => 1,
                'detect_browser'        => 1,
                'lang_cookie'           => 0,
            ],
            'de-DE',
            null,
            1,
            'http://localhost/',
            $singleLang,
            $singleSef
        );

        $this->assertSame(200, $result['status']);
        $this->assertNull($result['location']);
        $this->assertSame('cs-CZ', $result['resolvedLang']);
        $this->assertArrayNotHasKey('Vary', $result['headers']);
    }

    /**
     * Runs LanguageFilter::parseRule() + LanguageFilter::setLanguageApplicationState() against a mock app.
     *
     * @return  array{status: int, location: ?string, resolvedLang: ?string, setCookieLang: ?string, sessionLang: ?string, headers: array}
     *
     * @since   __DEPLOY_VERSION__
     */
    private function runRouterParse(
        string $requestUrl,
        string $trimmedPath,
        array $pluginParams,
        ?string $acceptLanguage,
        ?string $storedLanguage,
        int $sefRewrite = 1,
        string $baseUrl = 'http://localhost/',
        ?array $overrideLangs = null,
        ?array $overrideSefs = null
    ): array {
        if ($acceptLanguage === null) {
            unset($_SERVER['HTTP_ACCEPT_LANGUAGE']);
        } else {
            $_SERVER['HTTP_ACCEPT_LANGUAGE'] = $acceptLanguage;
        }

        $cookieKey = md5('testsecretlanguage');
        $langMode  = (int) ($pluginParams['lang_cookie'] ?? 0);

        $cookieData = [];
        if ($langMode === 1 && $storedLanguage !== null) {
            $cookieData[$cookieKey] = $storedLanguage;
        }

        $cookie = new class ($cookieData) extends Cookie {
            public array $written = [];

            public function set($name, $value, $options = [])
            {
                $this->written[$name] = $value;
                $this->data[$name]    = $value;
            }
        };

        $input = new class ($cookie) extends Input {
            public function __construct(Cookie $cookie)
            {
                parent::__construct([]);
                $this->inputs['cookie'] = $cookie;
                $this->inputs['server'] = new Input(['REQUEST_METHOD' => 'GET']);
            }
        };
        $sessionStorage  = $langMode === 0 && $storedLanguage !== null
            ? ['plg_system_languagefilter.language' => $storedLanguage]
            : [];

        $session = new class ($sessionStorage) {
            public array $data;

            public function __construct(array $data)
            {
                $this->data = $data;
            }

            public function get(string $name, $default = null)
            {
                return $this->data[$name] ?? $default;
            }

            public function set(string $name, $value): void
            {
                $this->data[$name] = $value;
            }
        };

        $langFactory = new class () implements LanguageFactoryInterface {
            public function createLanguage($lang, $debug = false): Language
            {
                return new class ($lang) extends Language {
                    private string $tag;

                    public function __construct(string $tag)
                    {
                        $this->tag = $tag;
                    }

                    public function getTag(): string
                    {
                        return $this->tag;
                    }

                    public function getPaths($extension = null): array
                    {
                        return [];
                    }

                    public function load($extension = 'joomla', $basePath = JPATH_BASE, $lang = null, $reload = false, $default = true): bool
                    {
                        return true;
                    }
                };
            }
        };

        $initialLanguage = $langFactory->createLanguage('cs-CZ');

        $app = new class ($input, $session, $initialLanguage, $sefRewrite) extends CMSApplication {
            public array $capturedHeaders = [];
            public ?array $redirected     = null;
            private Input $mockInput;
            private object $mockSession;
            private Language $mockLanguage;
            private int $sefRewrite;

            public function __construct(Input $input, object $session, Language $language, int $sefRewrite)
            {
                $this->mockInput    = $input;
                $this->mockSession  = $session;
                $this->mockLanguage = $language;
                $this->sefRewrite   = $sefRewrite;
                $this->config       = new Registry([
                    'sef_rewrite'   => $sefRewrite,
                    'secret'        => 'testsecret',
                    'cookie_path'   => '/',
                    'cookie_domain' => '',
                    'debug_lang'    => false,
                ]);
            }

            public function isClient($identifier): bool
            {
                return $identifier === 'site';
            }

            public function get($varname, $default = null)
            {
                return match ($varname) {
                    'sef_rewrite'   => $this->sefRewrite,
                    'secret'        => 'testsecret',
                    'cookie_path'   => '/',
                    'cookie_domain' => '',
                    'debug_lang'    => false,
                    default         => $default,
                };
            }

            public function getInput(): Input
            {
                return $this->mockInput;
            }

            public function getSession()
            {
                return $this->mockSession;
            }

            public function getLanguage()
            {
                return $this->mockLanguage;
            }

            public function loadLanguage(?Language $language = null): void
            {
                if ($language !== null) {
                    $this->mockLanguage = $language;
                }
            }

            public function isHttpsForced($clientId = null): bool
            {
                return false;
            }

            public function setHeader($name, $value, $replace = false)
            {
                if ($replace || !isset($this->capturedHeaders[$name])) {
                    $this->capturedHeaders[$name] = [];
                }

                $this->capturedHeaders[$name][] = (string) $value;

                return $this;
            }

            public function sendHeaders()
            {
                return $this;
            }

            public function redirect($url, $status = 303)
            {
                $this->redirected = [(int) $status, (string) $url];

                throw new \RuntimeException('REDIRECT');
            }

            protected function doExecute(): void
            {
            }

            public function getName(): string
            {
                return 'site';
            }
        };

        Factory::$application = $app;

        $maps  = self::buildLanguageMap();
        $langs = $overrideLangs ?? $maps['lang_code'];
        $sefs  = $overrideSefs ?? $maps['sef'];

        $lfRef = new \ReflectionClass(LanguageFilter::class);
        $lf    = $lfRef->newInstanceWithoutConstructor();

        $props = [
            'mode_sef'        => 1,
            'sefs'            => $sefs,
            'lang_codes'      => $langs,
            'default_lang'    => 'cs-CZ',
            'languageFactory' => $langFactory,
            'params'          => new Registry($pluginParams),
        ];

        foreach ($props as $prop => $val) {
            $p = $lfRef->getProperty($prop);
            $p->setValue($lf, $val);
        }

        $lf->setApplication($app);

        $router = new Router();
        $router->attachParseRule([$lf, 'parseRule'], Router::PROCESS_BEFORE);
        $router->attachParseRule([$lf, 'setLanguageApplicationState'], Router::PROCESS_BEFORE);
        $router->attachParseRule(
            static function (&$r, &$u): void {
                $u->setPath('');
            },
            Router::PROCESS_DURING
        );

        $uri = new class ($requestUrl, $baseUrl) extends Uri {
            private static string $mockBase;

            public function __construct(string $url, string $base)
            {
                self::$mockBase = $base;
                parent::__construct($url);
            }

            public static function base($pathonly = false): string
            {
                return $pathonly ? (parse_url(self::$mockBase, PHP_URL_PATH) ?: '') : self::$mockBase;
            }
        };

        $uri->setPath($trimmedPath);

        try {
            $router->parse($uri);

            return [
                'status'        => 200,
                'location'      => null,
                'resolvedLang'  => $app->getInput()->get('language'),
                'setCookieLang' => $cookie->written[$cookieKey] ?? null,
                'sessionLang'   => $session->data['plg_system_languagefilter.language'] ?? null,
                'headers'       => $app->capturedHeaders,
            ];
        } catch (\RuntimeException $e) {
            if ($e->getMessage() !== 'REDIRECT') {
                throw $e;
            }

            return [
                'status'        => $app->redirected[0],
                'location'      => $app->redirected[1],
                'resolvedLang'  => null,
                'setCookieLang' => $cookie->written[$cookieKey] ?? null,
                'sessionLang'   => $session->data['plg_system_languagefilter.language'] ?? null,
                'headers'       => $app->capturedHeaders,
            ];
        }
    }

    /**
     * Builds LanguageHelper-compatible language arrays for cs-CZ, en-GB, de-DE, and pl-PL.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    private static function buildLanguageMap(): array
    {
        $defs = [
            ['cs-CZ', 'cz'],
            ['en-GB', 'en'],
            ['de-DE', 'de'],
            ['pl-PL', 'pl'],
        ];

        $default   = [];
        $langCodes = [];
        $sefs      = [];

        foreach ($defs as [$tag, $sef]) {
            $obj = (object) [
                'lang_code' => $tag,
                'sef'       => $sef,
                'access'    => 1,
                'sitename'  => '',
            ];

            $default[]       = $obj;
            $langCodes[$tag] = $obj;
            $sefs[$sef]      = $obj;
        }

        return [
            'default'   => $default,
            'lang_code' => $langCodes,
            'sef'       => $sefs,
        ];
    }
}
