<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Service
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Service\Provider;

use Joomla\CMS\Service\Provider\Session;
use Joomla\DI\Container;
use Joomla\Event\Dispatcher;
use Joomla\Event\DispatcherInterface;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for Joomla\CMS\Service\Provider\Session.
 *
 * @package     Joomla.UnitTest
 * @subpackage  Service
 * @since       __DEPLOY_VERSION__
 */
class SessionTest extends UnitTestCase
{
    /**
     * Data for the SameSite attribute of the session cookie.
     * Each case has the application, the global configuration, the PHP setting session.cookie_samesite and the expected value.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function sameSiteProvider(): array
    {
        $none = ['cookie_samesite' => 'None', 'force_ssl' => 2];

        return [
            'site, not configured'                       => ['site', [], '', ''],
            'site, not configured, PHP setting'          => ['site', [], 'Strict', 'Strict'],
            'site, none as PHP setting'                  => ['site', [], 'None', 'None'],
            'site, none as PHP setting, shared session'  => ['site', ['shared_session' => true], 'None', 'Lax'],
            'site, lax'                                  => ['site', ['cookie_samesite' => 'Lax'], '', 'Lax'],
            'site, none'                                 => ['site', $none, '', 'None'],
            'site, none in lower case'                   => ['site', ['cookie_samesite' => 'none'] + $none, '', 'None'],
            'site, none, HTTPS not forced'               => ['site', ['force_ssl' => 0] + $none, '', 'Lax'],
            'site, none, shared session'                 => ['site', $none + ['shared_session' => true], '', 'Lax'],
            'administrator, not configured'              => ['administrator', [], '', ''],
            'administrator, not configured, PHP setting' => ['administrator', [], 'Strict', 'Strict'],
            'administrator, none as PHP setting'         => ['administrator', ['force_ssl' => 2], 'None', 'Lax'],
            'administrator, lower case none in PHP'      => ['administrator', ['force_ssl' => 2], 'none', 'Lax'],
            'administrator, lax'                         => ['administrator', ['cookie_samesite' => 'Lax'], 'None', 'Lax'],
            'administrator, none'                        => ['administrator', $none, '', 'Lax'],
            'administrator, none in lower case'          => ['administrator', ['cookie_samesite' => 'none'] + $none, '', 'Lax'],
        ];
    }

    /**
     * @param   string  $client      The name of the application
     * @param   array   $config      The global configuration
     * @param   string  $phpSetting  The PHP setting session.cookie_samesite
     * @param   string  $expected    The expected SameSite attribute
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('The SameSite attribute of the session cookie follows the global configuration')]
    #[DataProvider('sameSiteProvider')]
    #[RunInSeparateProcess]
    public function testSameSiteAttributeOfSessionCookie(string $client, array $config, string $phpSetting, string $expected): void
    {
        ini_set('session.cookie_samesite', $phpSetting);

        $container = new Container();
        $container->set('config', new Registry($config + ['session_handler' => 'none', 'session_filesystem_path' => sys_get_temp_dir()]));
        $container->set(Input::class, new Input([]));
        $container->set(DispatcherInterface::class, new Dispatcher());
        $container->registerServiceProvider(new Session());

        $container->get('session.web.' . $client);

        $this->assertSame($expected, session_get_cookie_params()['samesite']);
    }
}
