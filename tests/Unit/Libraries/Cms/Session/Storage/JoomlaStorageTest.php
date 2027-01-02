<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Session
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Session\Storage;

use Joomla\CMS\Session\Storage\JoomlaStorage;
use Joomla\Input\Input;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for Joomla\CMS\Session\Storage\JoomlaStorage.
 *
 * @package     Joomla.UnitTest
 * @subpackage  Session
 * @since       __DEPLOY_VERSION__
 */
class JoomlaStorageTest extends UnitTestCase
{
    /**
     * Data for the SameSite attribute of the session cookie.
     * Each case has the session options, the PHP setting session.cookie_samesite and the expected value.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function sameSiteProvider(): array
    {
        return [
            'nothing configured'               => [[], '', ''],
            'nothing configured, PHP setting'  => [[], 'Strict', 'Strict'],
            'empty option'                     => [['cookie_samesite' => ''], '', ''],
            'empty option, PHP setting'        => [['cookie_samesite' => ''], 'Lax', 'Lax'],
            'option'                           => [['cookie_samesite' => 'Lax'], '', 'Lax'],
            'option wins over the PHP setting' => [['cookie_samesite' => 'Lax'], 'None', 'Lax'],
            'none with forced HTTPS'           => [['cookie_samesite' => 'None', 'force_ssl' => true], '', 'None'],
        ];
    }

    /**
     * @param   array   $options     The session options
     * @param   string  $phpSetting  The PHP setting session.cookie_samesite
     * @param   string  $expected    The expected SameSite attribute
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('The session cookie has the SameSite attribute from the options or from the PHP configuration')]
    #[DataProvider('sameSiteProvider')]
    #[RunInSeparateProcess]
    public function testSameSiteAttributeOfSessionCookie(array $options, string $phpSetting, string $expected): void
    {
        ini_set('session.cookie_samesite', $phpSetting);

        new JoomlaStorage(
            new Input([]),
            $this->createStub(\SessionHandlerInterface::class),
            $options + ['cookie_domain' => 'example.com', 'cookie_path' => '/joomla']
        );

        $cookie = session_get_cookie_params();

        $this->assertSame($expected, $cookie['samesite']);
        $this->assertSame('example.com', $cookie['domain']);
        $this->assertSame('/joomla', $cookie['path']);
        $this->assertSame(!empty($options['force_ssl']), $cookie['secure']);
        $this->assertTrue($cookie['httponly']);
    }
}
