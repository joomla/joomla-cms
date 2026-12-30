<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Http
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Http\Transport;

use Joomla\CMS\Http\Transport\CurlTransport;
use Joomla\CMS\Http\Transport\StreamTransport;
use Joomla\CMS\Uri\Uri;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Tests that HTTP transports reject control characters in headers and User-Agent.
 *
 * @since  __DEPLOY_VERSION__
 */
class HeaderInjectionTest extends UnitTestCase
{
    /**
     * Header and User-Agent injection vectors.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function controlCharacterProvider(): array
    {
        return [
            'CRLF in header name'        => [["X-Test\r\nInjected" => 'value'], null],
            'NUL in header name'         => [["X-Test\0Bad" => 'value'], null],
            'CRLF in scalar value'       => [['X-Test' => "a\r\nX-Evil: 1"], null],
            'LF in scalar value'         => [['X-Test' => "a\nX-Evil: 1"], null],
            'CR in scalar value'         => [['X-Test' => "a\rX-Evil: 1"], null],
            'NUL in scalar value'        => [['X-Test' => "a\0b"], null],
            'CRLF in array value'        => [['X-Test' => ['ok', "bad\r\nX-Evil: 1"]], null],
            'NUL in array value'         => [['X-Test' => ["bad\0x"]], null],
            'CRLF in User-Agent'         => [[], "Agent/1.0\r\nX-Evil: 1"],
            'NUL in User-Agent'          => [[], "Agent/1.0\0Evil"],
        ];
    }

    /**
     * @param   array        $headers    Request headers.
     * @param   string|null  $userAgent  User-Agent string.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('controlCharacterProvider')]
    #[TestDox('StreamTransport rejects control characters in headers and User-Agent')]
    public function testStreamTransportRejectsControlCharacters(array $headers, ?string $userAgent): void
    {
        $transport = new StreamTransport();

        $this->expectException(\InvalidArgumentException::class);

        $transport->request('GET', new Uri('https://example.invalid/'), null, $headers, 1, $userAgent);
    }

    /**
     * @param   array        $headers    Request headers.
     * @param   string|null  $userAgent  User-Agent string.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('controlCharacterProvider')]
    #[TestDox('CurlTransport rejects control characters in headers and User-Agent')]
    public function testCurlTransportRejectsControlCharacters(array $headers, ?string $userAgent): void
    {
        if (!CurlTransport::isSupported()) {
            $this->markTestSkipped('cURL extension is not available.');
        }

        $transport = new CurlTransport();

        $this->expectException(\InvalidArgumentException::class);

        $transport->request('GET', new Uri('https://example.invalid/'), null, $headers, 1, $userAgent);
    }
}
