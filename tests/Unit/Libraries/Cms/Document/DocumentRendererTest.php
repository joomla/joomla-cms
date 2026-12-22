<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Document
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Document;

use Joomla\CMS\Document\Document;
use Joomla\CMS\Document\DocumentRenderer;
use Joomla\CMS\Uri\Uri;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Test class for DocumentRenderer.
 *
 * @since   __DEPLOY_VERSION__
 */
#[CoversMethod(DocumentRenderer::class, '_relToAbs')]
class DocumentRendererTest extends UnitTestCase
{
    /**
     * Resets the cached base URL after each test.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function tearDown(): void
    {
        $this->setBase([]);

        parent::tearDown();
    }

    /**
     * Provides the data to test the conversion of relative links.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function dataRelToAbs(): array
    {
        return [
            'relative in root' => [
                '',
                '<img src="images/joomla.png">',
                '<img src="https://example.com/images/joomla.png">',
            ],
            'root-relative in root' => [
                '',
                '<img src="/images/joomla.png">',
                '<img src="https://example.com/images/joomla.png">',
            ],
            'relative in subfolder' => [
                '/subfolder',
                '<img src="images/joomla.png">',
                '<img src="https://example.com/subfolder/images/joomla.png">',
            ],
            'root-relative in subfolder' => [
                '/subfolder',
                '<img src="/subfolder/images/joomla.png">',
                '<img src="https://example.com/subfolder/images/joomla.png">',
            ],
            'link relative in subfolder' => [
                '/subfolder',
                '<a href="index.php/article">Article</a>',
                '<a href="https://example.com/subfolder/index.php/article">Article</a>',
            ],
            'link root-relative in subfolder' => [
                '/subfolder',
                '<a href="/subfolder/index.php/article">Article</a>',
                '<a href="https://example.com/subfolder/index.php/article">Article</a>',
            ],
            'absolute' => [
                '/subfolder',
                '<img src="https://cdn.example.org/joomla.png">',
                '<img src="https://cdn.example.org/joomla.png">',
            ],
            'protocol-relative' => [
                '/subfolder',
                '<img src="//cdn.example.org/joomla.png">',
                '<img src="//cdn.example.org/joomla.png">',
            ],
            'mailto' => [
                '/subfolder',
                '<a href="mailto:info@example.com">Mail</a>',
                '<a href="mailto:info@example.com">Mail</a>',
            ],
            'data' => [
                '/subfolder',
                '<img src="data:image/png;base64,AAAA">',
                '<img src="data:image/png;base64,AAAA">',
            ],
            'mixed' => [
                '/subfolder',
                '<p><img src="/subfolder/images/a.png"> <img src="images/b.png"></p>',
                '<p><img src="https://example.com/subfolder/images/a.png"> <img src="https://example.com/subfolder/images/b.png"></p>',
            ],
        ];
    }

    /**
     * Tests the conversion of relative links to absolute links.
     *
     * @param   string  $path      The path of the site
     * @param   string  $text      The text to convert
     * @param   string  $expected  The expected result
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('dataRelToAbs')]
    public function testRelToAbs(string $path, string $text, string $expected): void
    {
        $this->setBase(['prefix' => 'https://example.com', 'path' => $path]);

        $renderer = new class ($this->createStub(Document::class)) extends DocumentRenderer {
            public function render($name, $params = null, $content = null)
            {
                return '';
            }

            public function relToAbs($text)
            {
                return $this->_relToAbs($text);
            }
        };

        $this->assertSame($expected, $renderer->relToAbs($text));
    }

    /**
     * Sets the cached base URL of the Uri class.
     *
     * @param   array  $base  The base URL parts
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    private function setBase(array $base): void
    {
        (new \ReflectionProperty(Uri::class, 'base'))->setValue(null, $base);
    }
}
