<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Cache
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Cache;

use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Cache\Cache;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Cache\Controller\CallbackController;
use Joomla\CMS\Cache\Controller\OutputController;
use Joomla\CMS\Extension\ComponentInterface;
use Joomla\CMS\Extension\ExtensionHelper;
use Joomla\CMS\Extension\MVCComponent;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Menu\AbstractMenu;
use Joomla\CMS\Menu\MenuFactoryInterface;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Component\Content\Site\Model\ArticlesModel;
use Joomla\Component\Finder\Administrator\Service\HTML\Filter;
use Joomla\Component\Templates\Administrator\Model\StyleModel;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\Module\ArticlesPopular\Site\Helper\ArticlesPopularHelper;
use Joomla\Registry\Registry;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A cache entry can disappear or become unreadable after contains() succeeds.
 * Isolate the application and the language helper's static caches between tests.
 *
 * @since  __DEPLOY_VERSION__
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class OutputCacheReadTest extends UnitTestCase
{
    /**
     * @since  __DEPLOY_VERSION__
     */
    private function setUpCache(mixed $value = false, bool $exists = true, array $otherCaches = []): OutputController
    {
        $cache        = $this->createPartialMock(OutputController::class, ['get', 'store']);
        $cache->cache = $this->createStub(Cache::class);
        $cache->cache->method('contains')->willReturn($exists);
        $cache->expects($exists ? $this->once() : $this->never())->method('get')->willReturn($value);

        $factory = $this->createStub(CacheControllerFactoryInterface::class);
        $factory->method('createCacheController')->willReturnCallback(
            static fn ($type, $options) => $otherCaches[$options['defaultgroup']] ?? $cache
        );

        $db = $this->createStub(DatabaseInterface::class);
        $db->method('createQuery')->willReturnCallback(fn () => $this->getQueryStub($db));
        $db->method('quoteName')->willReturnArgument(0);
        $db->method('setQuery')->willReturnSelf();

        Factory::$application = new SiteApplication(config: new Registry());
        Factory::$container   = (new Container())
            ->set(CacheControllerFactoryInterface::class, $factory)
            ->set(DatabaseInterface::class, $db);
        Factory::$database = $db;

        return $cache;
    }

    /**
     * @since  __DEPLOY_VERSION__
     */
    public static function languagesProvider(): array
    {
        return [
            'cache miss'      => [false, false],
            'read failed'     => [true, false],
            'unexpected type' => [true, new \stdClass()],
            'missing indexes' => [true, ['default' => []]],
            'invalid index'   => [true, ['default' => [], 'sef' => false, 'lang_code' => []]],
        ];
    }

    /**
     * @since  __DEPLOY_VERSION__
     */
    #[DataProvider('languagesProvider')]
    public function testRebuildsLanguageIndexes(bool $exists, mixed $value): void
    {
        $cache = $this->setUpCache($value, $exists);
        $lang  = (object) ['sef' => 'en', 'lang_code' => 'en-GB'];

        Factory::$database->method('loadObjectList')->willReturn([$lang]);
        $cache->expects($this->once())->method('store')->with(
            ['default' => [$lang], 'sef' => ['en' => $lang], 'lang_code' => ['en-GB' => $lang]],
            'languages'
        );

        $this->assertSame([$lang], LanguageHelper::getLanguages());
        $this->assertSame(['en' => $lang], LanguageHelper::getLanguages('sef'));
        $this->assertSame(['en-GB' => $lang], LanguageHelper::getLanguages('lang_code'));
    }

    /**
     * @since  __DEPLOY_VERSION__
     */
    public static function languageQueries(): array
    {
        return [
            'published' => ['getLanguages', [], 'languages'],
            'installed' => ['getInstalledLanguages', [0], 'installedlanguages'],
            'content'   => ['getContentLanguages', [[1], false], 'contentlanguages'],
        ];
    }

    /**
     * @since  __DEPLOY_VERSION__
     */
    #[DataProvider('languageQueries')]
    public function testRetriesLanguageQueryAfterException(string $method, array $args, string $key): void
    {
        $cache = $this->setUpCache(exists: false);
        $cache->expects($this->once())->method('store')->with($this->isArray(), $key);

        $attempts = 0;
        Factory::$database->method('loadObjectList')->willReturnCallback(
            static function () use (&$attempts) {
                if (++$attempts === 1) {
                    throw new \RuntimeException('Query failed');
                }

                return [];
            }
        );

        try {
            LanguageHelper::$method(...$args);
            $this->fail('The database exception should reach the caller.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Query failed', $e->getMessage());
        }

        $this->assertSame([], LanguageHelper::$method(...$args));
        $this->assertSame(2, $attempts);
    }

    /**
     * @since  __DEPLOY_VERSION__
     */
    public function testAcceptsEmptyLanguageIndexes(): void
    {
        $cache = $this->setUpCache(['default' => [], 'sef' => [], 'lang_code' => []]);
        $cache->expects($this->never())->method('store');

        $this->assertSame([], LanguageHelper::getLanguages());
    }

    /**
     * @since  __DEPLOY_VERSION__
     */
    public function testRebuildsInstalledLanguages(): void
    {
        $cache = $this->setUpCache();
        $lang  = (object) ['client_id' => 0, 'element' => 'en-GB'];
        Factory::$database->method('loadObjectList')->willReturn([$lang]);
        $cache->expects($this->once())->method('store')->with([$lang], 'installedlanguages');

        $this->assertSame(['en-GB' => $lang], LanguageHelper::getInstalledLanguages(0));
    }

    /**
     * @since  __DEPLOY_VERSION__
     */
    public function testRebuildsContentLanguages(): void
    {
        $cache = $this->setUpCache();
        $lang  = (object) ['published' => 1, 'lang_code' => 'en-GB'];
        Factory::$database->method('loadObjectList')->willReturn([$lang]);
        $cache->expects($this->once())->method('store')->with([$lang], 'contentlanguages');

        $this->assertSame(['en-GB' => $lang], LanguageHelper::getContentLanguages([1], false));
    }

    /**
     * @since  __DEPLOY_VERSION__
     */
    public function testRebuildsSiteTemplates(): void
    {
        $cache = $this->setUpCache();
        $app   = Factory::$application;
        $app->setCacheControllerFactory(Factory::getContainer()->get(CacheControllerFactoryInterface::class));

        $model = $this->createMock(StyleModel::class);
        $model->expects($this->once())->method('getSiteTemplates')->willReturn([1 => (object) ['home' => 1, 'params' => '{}']]);
        $mvc = $this->createStub(MVCFactoryInterface::class);
        $mvc->method('createModel')->willReturn($model);
        $component = $this->createStub(MVCComponent::class);
        $component->method('getMVCFactory')->willReturn($mvc);
        ExtensionHelper::$extensions[ComponentInterface::class]['templates'] = $component;
        $cache->expects($this->once())->method('store')->with($this->isArray(), 'templates0');

        $templates = (new \ReflectionMethod(SiteApplication::class, 'getTemplates'))->invoke($app);
        $this->assertInstanceOf(Registry::class, $templates[0]->params);
        $this->assertInstanceOf(Registry::class, $templates[1]->params);
    }

    /**
     * @since  __DEPLOY_VERSION__
     */
    public function testReloadsFinderBranches(): void
    {
        $this->setUpCache();
        $user = $this->createStub(User::class);
        $user->method('getAuthorisedViewLevels')->willReturn([1]);
        $session = $this->createStub(Session::class);
        $session->method('get')->willReturn($user);
        Factory::$application->setSession($session);
        Factory::$language = $this->createStub(Language::class);
        Factory::$language->method('getTag')->willReturn('en-GB');
        $db = $this->createMock(DatabaseInterface::class);
        $db->method('createQuery')->willReturn($this->getQueryStub($db));
        $db->method('quoteName')->willReturnArgument(0);
        $db->expects($this->once())->method('loadObjectList')->with('id')->willReturn([]);

        $filter = new Filter();
        $filter->setDatabase($db);
        $this->assertNull($filter->select((object) ['filter' => null], new Registry()));
    }

    /**
     * @since  __DEPLOY_VERSION__
     */
    public function testRebuildsPopularArticles(): void
    {
        // The article helper also loads component parameters and the site's language indexes.
        $callback = $this->createStub(CallbackController::class);
        $callback->method('get')->willReturn([]);

        $languages        = $this->createStub(OutputController::class);
        $languages->cache = $this->createStub(Cache::class);
        $languages->cache->method('contains')->willReturn(true);
        $languages->method('get')->willReturn(['default' => [], 'sef' => [], 'lang_code' => []]);

        $cache    = $this->setUpCache(otherCaches: ['_system' => $callback, 'com_languages' => $languages]);
        $user     = $this->createStub(User::class);
        $user->id = 0;
        $users    = $this->createStub(UserFactoryInterface::class);
        $users->method('loadUserById')->willReturn($user);
        Factory::getContainer()->set(UserFactoryInterface::class, $users);
        Factory::$database->method('loadAssocList')->willReturn([]);
        Factory::$database->method('loadColumn')->willReturn([1]);

        $model = $this->createMock(ArticlesModel::class);
        $model->expects($this->once())->method('getItems')->willReturn([]);
        $mvc = $this->createStub(MVCFactoryInterface::class);
        $mvc->method('createModel')->willReturn($model);
        $component = $this->createStub(MVCComponent::class);
        $component->method('getMVCFactory')->willReturn($mvc);
        ExtensionHelper::$extensions[ComponentInterface::class]['content'] = $component;
        Factory::$application->loadIdentity($user);
        Factory::$application->getInput()->set('option', 'com_content');
        $language = $this->createStub(Language::class);
        $language->method('getTag')->willReturn('en-GB');
        Factory::$application->loadLanguage($language);
        $menus = $this->createStub(MenuFactoryInterface::class);
        $menus->method('createMenu')->willReturn($this->createStub(AbstractMenu::class));
        Factory::$application->setMenuFactory($menus);
        $cache->expects($this->once())->method('store')->with([]);

        $helper = new ArticlesPopularHelper(['module' => (object) ['module' => 'mod_articles_popular', 'id' => 1]]);
        $this->assertSame([], $helper->getArticles(new Registry(), Factory::$application));
    }
}
