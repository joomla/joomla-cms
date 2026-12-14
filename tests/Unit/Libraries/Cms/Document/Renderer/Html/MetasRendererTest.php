<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Document
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Document\Renderer\Html;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Document\Renderer\Html\MetasRenderer;
use Joomla\CMS\Factory;
use Joomla\CMS\WebAsset\WebAssetItem;
use Joomla\CMS\WebAsset\WebAssetManager;
use Joomla\CMS\WebAsset\WebAssetRegistry;
use Joomla\Event\Dispatcher;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for the metas renderer.
 *
 * @package     Joomla.UnitTest
 * @subpackage  Document
 *
 * @since       6.2.3
 */
#[TestDox('The metas renderer')]
class MetasRendererTest extends UnitTestCase
{
    /**
     * The application which was in the factory before a test replaced it.
     *
     * @var    CMSApplication|null
     * @since  6.2.3
     */
    private $originalApplication;

    /**
     * Puts the minimal application into the factory the renderer reaches for.
     *
     * @return  void
     *
     * @since   6.2.3
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->originalApplication = Factory::$application;

        $app = $this->createStub(CMSApplication::class);
        $app->method('getDispatcher')->willReturn(new Dispatcher());
        $app->method('isClient')->willReturn(false);
        $app->method('getTemplate')->willReturn((object) ['template' => 'cassiopeia', 'parent' => '']);

        Factory::$application = $app;
    }

    /**
     * Restores the factory.
     *
     * @return  void
     *
     * @since   6.2.3
     */
    protected function tearDown(): void
    {
        Factory::$application = $this->originalApplication;

        parent::tearDown();
    }

    /**
     * Builds a document whose asset manager is ready to be rendered.
     *
     * @return  HtmlDocument
     *
     * @since   6.2.3
     */
    private function createDocument(): HtmlDocument
    {
        $registry = new WebAssetRegistry();
        $registry->add('script', new WebAssetItem('core'));

        return new HtmlDocument(['webAssetManager' => new WebAssetManager($registry)]);
    }

    /**
     * @return  void
     *
     * @since   6.2.3
     */
    #[TestDox('escapes the name of a meta tag')]
    public function testEscapesTheNameOfAMetaTag()
    {
        $document = $this->createDocument();
        $document->setMetaData('twitter:card"><script>alert(1)</script>', 'summary');

        $buffer = (new MetasRenderer($document))->render('');

        $this->assertStringNotContainsString('<script>alert(1)</script>', $buffer);
        $this->assertStringContainsString(
            '<meta name="twitter:card&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;" content="summary">',
            $buffer
        );
    }

    /**
     * @return  void
     *
     * @since   6.2.3
     */
    #[TestDox('escapes the attributes of a head link')]
    public function testEscapesTheAttributesOfAHeadLink()
    {
        $document = $this->createDocument();
        $document->addHeadLink(
            '/index.php?option=com_finder&amp;view=search',
            'search',
            'rel',
            ['title' => 'Smith " onload=alert(1) x="', 'type' => 'application/opensearchdescription+xml']
        );

        $buffer = (new MetasRenderer($document))->render('');

        $this->assertStringNotContainsString('Smith " onload', $buffer);
        $this->assertStringContainsString('title="Smith &quot; onload=alert(1) x=&quot;"', $buffer);
    }

    /**
     * @return  void
     *
     * @since   6.2.3
     */
    #[TestDox('escapes the base element')]
    public function testEscapesTheBaseElement()
    {
        $document = $this->createDocument();
        $document->setBase('https://example.org/"><script>alert(1)</script>');

        $buffer = (new MetasRenderer($document))->render('');

        $this->assertStringNotContainsString('<script>alert(1)</script>', $buffer);
        $this->assertStringContainsString(
            '<base href="https://example.org/&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;">',
            $buffer
        );
    }

    /**
     * @return  void
     *
     * @since   6.2.3
     */
    #[TestDox('keeps an entity a caller has escaped itself')]
    public function testKeepsAnEntityACallerHasEscapedItself()
    {
        $document = $this->createDocument();
        $document->addHeadLink('/index.php?a=1&amp;b=2', 'alternate', 'rel', ['title' => 'Smith &amp; Sons']);

        $buffer = (new MetasRenderer($document))->render('');

        $this->assertStringContainsString('<link href="/index.php?a=1&amp;b=2" rel="alternate"', $buffer);
        $this->assertStringContainsString('title="Smith &amp; Sons"', $buffer);
    }
}
