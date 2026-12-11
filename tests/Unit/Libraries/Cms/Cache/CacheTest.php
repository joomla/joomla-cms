<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Cache
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Cache;

use Joomla\CMS\Application\CMSWebApplicationInterface;
use Joomla\CMS\Cache\Cache;
use Joomla\CMS\Document\Document;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;
use Joomla\Tests\Unit\UnitTestCase;

/**
 * Test class for \Joomla\CMS\Cache\Cache
 *
 * @package     Joomla.UnitTest
 * @subpackage  Cache
 * @since       __DEPLOY_VERSION__
 */
class CacheTest extends UnitTestCase
{
    /**
     * Headers set on the current application through setHeader()
     *
     * @var    array
     * @since  __DEPLOY_VERSION__
     */
    private $setHeaders = [];

    /**
     * Cleans up the test environment.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function tearDown(): void
    {
        Factory::$application = null;
        Factory::$document    = null;
    }

    /**
     * Loads an application with the given CSP nonce and response headers into the factory.
     *
     * @param   ?string  $nonce    The csp_nonce of the request
     * @param   array    $headers  The response headers of the request
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    private function loadApplication(?string $nonce, array $headers = []): void
    {
        $session = $this->createStub(SessionInterface::class);
        $session->method('get')->willReturnCallback(static fn ($name, $default = null) => $name === 'user' ? new User() : $default);
        $session->method('getToken')->willReturn('token');

        $app = $this->createStub(CMSWebApplicationInterface::class);
        $app->method('get')->willReturnCallback(static fn ($name, $default = null) => $name === 'csp_nonce' ? $nonce : $default);
        $app->method('getSession')->willReturn($session);
        $app->method('getHeaders')->willReturn($headers);
        $app->method('setHeader')->willReturnCallback(function ($name, $value, $replace = false) use ($app) {
            $this->setHeaders[] = ['name' => $name, 'value' => $value];

            return $app;
        });

        Factory::$application = $app;
        Factory::$document    = $this->createStub(Document::class);
        $this->setHeaders     = [];
    }

    /**
     * Stores a page as the page cache does and returns the data restored for a later request.
     *
     * @param   ?string  $storeNonce  The csp_nonce of the request that stores the page
     * @param   ?string  $hitNonce    The csp_nonce of the request that gets the page from the cache
     *
     * @return  string  The body returned by getWorkarounds()
     *
     * @since   __DEPLOY_VERSION__
     */
    private function storeAndGet(?string $storeNonce, ?string $hitNonce): string
    {
        $csp  = $storeNonce === null ? "script-src 'self'" : "script-src 'nonce-" . $storeNonce . "' 'self'";
        $body = $storeNonce === null ? '<script>let a = 1;</script>' : '<script nonce="' . $storeNonce . '">let a = 1;</script>';

        $this->loadApplication($storeNonce, [['name' => 'content-security-policy', 'value' => $csp]]);

        $data = Cache::setWorkarounds($body, ['nopathway' => 1, 'nohead' => 1, 'nomodules' => 1, 'headers' => true]);
        $data = unserialize(serialize($data));

        $this->loadApplication($hitNonce);

        return Cache::getWorkarounds($data);
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testGetWorkaroundsReplacesTheCspNonceOfTheCachedPage()
    {
        $body = $this->storeAndGet('c3RvcmVkTm9uY2U=', 'Y3VycmVudE5vbmNl');

        $this->assertSame('<script nonce="Y3VycmVudE5vbmNl">let a = 1;</script>', $body);
        $this->assertSame([['name' => 'content-security-policy', 'value' => "script-src 'nonce-Y3VycmVudE5vbmNl' 'self'"]], $this->setHeaders);
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testGetWorkaroundsKeepsTheCachedPageWithoutCurrentNonce()
    {
        $body = $this->storeAndGet('c3RvcmVkTm9uY2U=', null);

        $this->assertSame('<script nonce="c3RvcmVkTm9uY2U=">let a = 1;</script>', $body);
        $this->assertSame([['name' => 'content-security-policy', 'value' => "script-src 'nonce-c3RvcmVkTm9uY2U=' 'self'"]], $this->setHeaders);
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testGetWorkaroundsKeepsACachedPageStoredWithoutNonce()
    {
        $body = $this->storeAndGet(null, 'Y3VycmVudE5vbmNl');

        $this->assertSame('<script>let a = 1;</script>', $body);
        $this->assertSame([['name' => 'content-security-policy', 'value' => "script-src 'self'"]], $this->setHeaders);
    }
}
