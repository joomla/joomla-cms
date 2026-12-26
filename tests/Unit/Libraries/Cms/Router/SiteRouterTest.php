<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Router
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Router;

use Joomla\CMS\Router\SiteRouter;
use Joomla\CMS\Uri\Uri;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Test class for SiteRouter.
 *
 * @package     Joomla.UnitTest
 * @subpackage  Router
 * @since       __DEPLOY_VERSION__
 */
#[CoversMethod(SiteRouter::class, 'parseFormat')]
class SiteRouterTest extends UnitTestCase
{
    /**
     * Provides the paths after parseInit(), with the expected path, format and tainted state.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function parseFormatProvider(): array
    {
        return [
            'suffix'                         => ['blog/welcome.html', '', 'blog/welcome', 'html', false],
            'other suffix'                   => ['blog/welcome.feed', 'type=rss', 'blog/welcome', 'feed', false],
            'no suffix'                      => ['blog/welcome', '', 'blog/welcome', null, true],
            'suffix and format parameter'    => ['blog/welcome.html', 'format=html', 'blog/welcome', 'html', true],
            'wrong suffix, format parameter' => ['blog/welcome.php', 'format=html', 'blog/welcome', 'html', true],
            'no suffix, format parameter'    => ['blog/welcome', 'format=feed&type=rss', 'blog/welcome', 'feed', true],
            'suffix text inside the path'    => ['blog/my.html-guide.html', '', 'blog/my.html-guide', 'html', false],
            'homepage'                       => ['', '', '', null, false],
            'non-SEF URL'                    => ['', 'option=com_content&view=article&id=1', '', null, false],
            'trailing slash'                 => ['blog/', '', 'blog/', null, false],
            'index.php'                      => ['blog/index.php', '', 'blog/index.php', null, false],
        ];
    }

    /**
     * Tests that parseFormat() extracts the suffix and marks URLs without the right suffix as tainted.
     *
     * @param   string   $path            The path of the URL after parseInit().
     * @param   string   $query           The query of the URL.
     * @param   string   $expectedPath    The expected path.
     * @param   ?string  $expectedFormat  The expected format variable.
     * @param   boolean  $expectedTainted Whether the URL is expected to be marked as tainted.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('parseFormatProvider')]
    public function testParseFormat(string $path, string $query, string $expectedPath, ?string $expectedFormat, bool $expectedTainted): void
    {
        // SiteApplication is final, so the router only gets the method parseFormat() needs
        $router = new class () extends SiteRouter {
            public function __construct()
            {
                $this->app = new class () {
                    public function getLanguageFilter()
                    {
                        return false;
                    }
                };
            }
        };

        $uri = new Uri('http://www.example.com/');
        $uri->setPath($path);
        $uri->setQuery($query);

        $router->parseFormat($router, $uri);

        $this->assertSame($expectedPath, $uri->getPath());
        $this->assertSame($expectedFormat, $uri->getVar('format'));
        $this->assertSame($expectedTainted, $router->isTainted());
    }
}
