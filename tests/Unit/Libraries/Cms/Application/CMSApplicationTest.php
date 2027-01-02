<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Application
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Application;

use Joomla\CMS\Application\CMSApplication;
use Joomla\Registry\Registry;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for Joomla\CMS\Application\CMSApplication.
 *
 * @package     Joomla.UnitTest
 * @subpackage  Application
 * @since       __DEPLOY_VERSION__
 */
class CMSApplicationTest extends UnitTestCase
{
    /**
     * Data for the SameSite attribute of the cookies that the application writes.
     * Each case has the application, the global configuration and the expected value.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function cookieSameSiteProvider(): array
    {
        return [
            'not configured'                    => ['site', [], ''],
            'browser or PHP default'            => ['site', ['cookie_samesite' => '', 'force_ssl' => 2], ''],
            'lax'                               => ['site', ['cookie_samesite' => 'Lax'], 'Lax'],
            'strict is not supported'           => ['site', ['cookie_samesite' => 'Strict'], 'Lax'],
            'none in lower case'                => ['site', ['cookie_samesite' => 'none', 'force_ssl' => 2], 'None'],
            'invalid value'                     => ['site', ['cookie_samesite' => 'Lax; Domain=example.org'], 'Lax'],
            'none, HTTPS not forced'            => ['site', ['cookie_samesite' => 'None', 'force_ssl' => 0], 'Lax'],
            'none, HTTPS forced in the backend' => ['site', ['cookie_samesite' => 'None', 'force_ssl' => 1], 'Lax'],
            'none, HTTPS forced everywhere'     => ['site', ['cookie_samesite' => 'None', 'force_ssl' => 2], 'None'],
            'none, shared session'              => ['site', ['cookie_samesite' => 'None', 'force_ssl' => 2, 'shared_session' => true], 'Lax'],
            'backend, not configured'           => ['administrator', [], ''],
            'backend, lax'                      => ['administrator', ['cookie_samesite' => 'Lax'], 'Lax'],
            'backend, none'                     => ['administrator', ['cookie_samesite' => 'None', 'force_ssl' => 2], 'Lax'],
            'backend, none in lower case'       => ['administrator', ['cookie_samesite' => 'none', 'force_ssl' => 2], 'Lax'],
        ];
    }

    /**
     * @param   string  $client    The name of the application
     * @param   array   $config    The global configuration
     * @param   string  $expected  The expected SameSite attribute
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('The SameSite attribute for cookies follows the global configuration')]
    #[DataProvider('cookieSameSiteProvider')]
    public function testGetCookieSameSite(string $client, array $config, string $expected): void
    {
        $app = new class ($client, new Registry($config)) extends CMSApplication {
            public function __construct(string $client, Registry $config)
            {
                $this->name     = $client;
                $this->clientId = $client === 'site' ? 0 : 1;
                $this->config   = $config;
            }

            protected function doExecute()
            {
            }
        };

        $this->assertSame($expected, $app->getCookieSameSite());
    }
}
