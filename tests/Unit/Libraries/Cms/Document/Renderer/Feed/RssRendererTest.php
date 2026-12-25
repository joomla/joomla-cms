<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Document
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Document\Renderer\Feed;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Document\Feed\FeedItem;
use Joomla\CMS\Document\FeedDocument;
use Joomla\CMS\Document\Renderer\Feed\RssRenderer;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Uri\Uri;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for RssRenderer
 *
 * @since   6.2.3
 */
#[TestDox('The RSS renderer')]
class RssRendererTest extends UnitTestCase
{
    /**
     * @var    mixed
     * @since  6.2.3
     */
    private $backupApplication;

    /**
     * @var    mixed
     * @since  6.2.3
     */
    private $backupLanguage;

    /**
     * @var    array
     * @since  6.2.3
     */
    private $backupServer;

    /**
     * @return  void
     *
     * @since   6.2.3
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->backupApplication = Factory::$application;
        $this->backupLanguage    = Factory::$language;
        $this->backupServer      = $_SERVER;

        // The renderer builds the channel link from the current request
        $_SERVER['HTTP_HOST']   = 'example.com';
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $_SERVER['REQUEST_URI'] = '/index.php?format=feed&type=rss';
        $this->resetUri();

        $language = $this->createStub(Language::class);
        $language->method('getTag')->willReturn('en-GB');
        $language->method('_')->willReturnArgument(0);

        $application = $this->createStub(CMSApplicationInterface::class);
        $application->method('get')->willReturnCallback(
            static fn ($name, $default = null) => $name === 'offset' ? 'UTC' : $default
        );

        Factory::$application = $application;
        Factory::$language    = $language;
    }

    /**
     * @return  void
     *
     * @since   6.2.3
     */
    protected function tearDown(): void
    {
        Factory::$application = $this->backupApplication;
        Factory::$language    = $this->backupLanguage;
        $_SERVER              = $this->backupServer;
        $this->resetUri();

        parent::tearDown();
    }

    /**
     * Drops the cached URI instances, so the changed server variables are used and do not leak into other tests.
     *
     * @return  void
     *
     * @since   6.2.3
     */
    private function resetUri(): void
    {
        foreach (['instances', 'root'] as $name) {
            (new \ReflectionProperty(Uri::class, $name))->setValue(null, []);
        }
    }

    /**
     * Renders a feed with the given channel description and item description.
     *
     * @param   string  $channelDescription  The description of the feed itself
     * @param   string  $itemDescription     The description of the single item of the feed
     *
     * @return  \SimpleXMLElement
     *
     * @since   6.2.3
     */
    private function render(string $channelDescription, string $itemDescription): \SimpleXMLElement
    {
        $document = new FeedDocument();
        $document->setTitle('Example feed');
        $document->setDescription($channelDescription);
        $document->setLink('/index.php');

        $item              = new FeedItem();
        $item->title       = 'Example item';
        $item->link        = 'https://example.com/index.php?id=1';
        $item->description = $itemDescription;
        $document->addItem($item);

        $xml = (new RssRenderer($document))->render();

        $feed = simplexml_load_string('<?xml version="1.0" encoding="utf-8"?>' . "\n" . $xml);

        $this->assertNotFalse($feed, 'The rendered feed is not well formed XML');

        return $feed;
    }

    /**
     * @return  void
     *
     * @since   6.2.3
     */
    #[TestDox('keeps a description that contains the CDATA terminator in its own item')]
    public function testItemDescriptionCannotEscapeTheCdataSection()
    {
        $description = 'before ]]></description></item><item><title>Injected</title>'
            . '<link>https://attacker.example/</link><description><![CDATA[after';

        $feed = $this->render('Example description', $description);

        $this->assertCount(1, $feed->channel->item);
        $this->assertSame('Example item', (string) $feed->channel->item[0]->title);
        $this->assertSame($description, (string) $feed->channel->item[0]->description);
    }

    /**
     * @return  void
     *
     * @since   6.2.3
     */
    #[TestDox('keeps a channel description that contains the CDATA terminator in the channel')]
    public function testChannelDescriptionCannotEscapeTheCdataSection()
    {
        $description = 'before ]]></description><link>https://attacker.example/</link><description><![CDATA[after';

        $feed = $this->render($description, 'Example description');

        $this->assertCount(1, $feed->channel->description);
        $this->assertSame($description, (string) $feed->channel->description);
        $this->assertSame('http://example.com/index.php', (string) $feed->channel->link);
    }

    /**
     * @return  void
     *
     * @since   6.2.3
     */
    #[TestDox('writes a description without the terminator unchanged')]
    public function testDescriptionWithoutTerminatorIsUnchanged()
    {
        $description = '<p>An <strong>intro</strong> text with &amp; and ]] and > in it</p>';

        $feed = $this->render('Example description', $description);

        $this->assertSame($description, (string) $feed->channel->item[0]->description);
    }
}
