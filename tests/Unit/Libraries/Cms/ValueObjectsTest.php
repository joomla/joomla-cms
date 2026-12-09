<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Base
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms;

use Joomla\CMS\Authentication\Authentication;
use Joomla\CMS\Authentication\AuthenticationResponse;
use Joomla\CMS\Component\ComponentRecord;
use Joomla\CMS\Document\Feed\FeedEnclosure;
use Joomla\CMS\Document\Feed\FeedImage;
use Joomla\CMS\Document\Feed\FeedItem;
use Joomla\CMS\Document\Opensearch\OpensearchImage;
use Joomla\CMS\Document\Opensearch\OpensearchUrl;
use Joomla\CMS\Menu\MenuItem;
use Joomla\CMS\MVC\View\CanDo;
use Joomla\CMS\Pagination\PaginationObject;
use Joomla\CMS\Updater\DownloadSource;
use Joomla\Registry\Registry;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for the pure value objects.
 *
 * None of these carry logic beyond their defaults and a little conversion, but plugins and template
 * overrides read their properties directly, so the shape is worth locking down.
 *
 * @package     Joomla.UnitTest
 * @subpackage  Base
 * @since       __DEPLOY_VERSION__
 */
#[TestDox('The value objects')]
class ValueObjectsTest extends UnitTestCase
{
    /**
     * Tests the pagination object.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('assign the pagination object properties in order')]
    public function testPaginationObject(): void
    {
        $object = new PaginationObject('The text', 'prefix', 'the base', 'the link', true);

        $this->assertSame('The text', $object->text);
        $this->assertSame('prefix', $object->prefix);
        $this->assertSame('the base', $object->base);
        $this->assertSame('the link', $object->link);
        $this->assertTrue($object->active);
    }

    /**
     * Tests the pagination object defaults.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('default the pagination object to an inactive link')]
    public function testPaginationObjectDefaults(): void
    {
        $object = new PaginationObject('The text');

        $this->assertSame('The text', $object->text);
        $this->assertSame('', $object->prefix);
        $this->assertNull($object->base);
        $this->assertNull($object->link);
        $this->assertFalse($object->active);
    }

    /**
     * Tests that the active flag is stored as it was given rather than cast.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('store the pagination active flag as it was given')]
    public function testPaginationObjectDoesNotCastActive(): void
    {
        $this->assertSame('1', (new PaginationObject('T', '', null, null, '1'))->active);
    }

    /**
     * Tests that a component record converts and caches its parameters.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('convert and cache the parameters of a component record')]
    public function testComponentRecordParams(): void
    {
        $record = new ComponentRecord(['option' => 'com_test', 'params' => '{"a":1}']);

        $this->assertInstanceOf(Registry::class, $record->getParams());
        $this->assertSame(1, $record->getParams()->get('a'));
        $this->assertSame($record->getParams(), $record->getParams(), 'The registry is built once and kept');
    }

    /**
     * Tests that a component record refuses parameters which are not valid JSON.
     *
     * This is the deliberate difference from a menu item, which swallows the same error.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('refuse component parameters which are not valid JSON')]
    public function testComponentRecordRefusesBrokenParams(): void
    {
        $this->expectException(\RuntimeException::class);

        (new ComponentRecord(['params' => '{broken']))->getParams();
    }

    /**
     * Tests that a menu item falls back to empty parameters when the JSON is broken.
     *
     * Joomla shipped a broken sample for several years, so the menu item swallows the error where
     * the component record does not.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('fall back to empty parameters when a menu item holds broken JSON')]
    public function testMenuItemSwallowsBrokenParams(): void
    {
        $this->assertSame([], (new MenuItem(['params' => '{broken']))->getParams()->toArray());
    }

    /**
     * Tests that a menu item assigns what it is given, and caches its parameters.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('assign and cache the properties of a menu item')]
    public function testMenuItem(): void
    {
        $item = new MenuItem(['id' => 42, 'title' => 'A title', 'params' => '{"b":2}']);

        $this->assertSame(42, $item->id);
        $this->assertSame('A title', $item->title);
        $this->assertSame(2, $item->getParams()->get('b'));
        $this->assertSame($item->getParams(), $item->getParams());
        $this->assertSame('', (new MenuItem())->link, 'The link defaults to an empty string');
    }

    /**
     * Tests the download source defaults and constants.
     *
     * These describe the shape of an update server response, so a change here is a change to a
     * published format.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('default a download source to a full zip')]
    public function testDownloadSource(): void
    {
        $source = new DownloadSource();

        $this->assertNull($source->url);
        $this->assertSame(DownloadSource::TYPE_FULL, $source->type);
        $this->assertSame(DownloadSource::FORMAT_ZIP, $source->format);

        $this->assertSame('full', DownloadSource::TYPE_FULL);
        $this->assertSame('upgrade', DownloadSource::TYPE_UPGRADE);
        $this->assertSame('patch', DownloadSource::TYPE_PATCH);
        $this->assertSame('zip', DownloadSource::FORMAT_ZIP);
        $this->assertSame('gz', DownloadSource::FORMAT_TAR_GZ);
        $this->assertSame('bz2', DownloadSource::FORMAT_TAR_BZIP);
    }

    /**
     * Tests that an authentication response starts out as a failure.
     *
     * This is the assertion which matters: a response which defaulted to success would let any
     * plugin which forgot to set a status authenticate a user.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('default an authentication response to a failure')]
    public function testAuthenticationResponseDefaultsToFailure(): void
    {
        $response = new AuthenticationResponse();

        $this->assertSame(Authentication::STATUS_FAILURE, $response->status);
        $this->assertNotSame(Authentication::STATUS_SUCCESS, $response->status);
    }

    /**
     * Tests that the rest of an authentication response starts out empty.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('start the rest of an authentication response empty')]
    public function testAuthenticationResponseIsOtherwiseEmpty(): void
    {
        $response = new AuthenticationResponse();

        foreach (['type', 'username', 'password', 'email', 'fullname', 'error_message'] as $property) {
            $this->assertSame('', $response->$property, $property . ' must start out empty');
        }
    }

    /**
     * Tests that a can do object treats a dotted key as a literal name.
     *
     * The separator is cleared, so "core.edit" is one key rather than a path into a nested value.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('treat a dotted key of a can do object as one literal name')]
    public function testCanDoTreatsDottedKeysAsLiteral(): void
    {
        $this->assertSame(1, (new CanDo(['core.edit' => 1]))->get('core.edit'));
    }

    /**
     * Tests that a can do object hands back a stored empty value rather than the default.
     *
     * That override is the entire reason the class exists: a stored false means "not allowed" and
     * has to win over whatever default the caller passed.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('prefer a stored empty value of a can do object over the default')]
    public function testCanDoPrefersAStoredEmptyValue(): void
    {
        $canDo = new CanDo(['zero' => 0, 'empty' => '', 'no' => false]);

        $this->assertSame(0, $canDo->get('zero', 'the default'));
        $this->assertSame('', $canDo->get('empty', 'the default'));
        $this->assertFalse($canDo->get('no', 'the default'));

        $this->assertSame('the default', $canDo->get('absent', 'the default'), 'An absent key still takes the default');
    }

    /**
     * Tests the feed value objects.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('start the feed value objects empty')]
    public function testFeedValueObjects(): void
    {
        $item = new FeedItem();

        $this->assertNull($item->title);
        $this->assertNull($item->link);
        $this->assertNull($item->enclosure);

        $enclosure = new FeedEnclosure();

        $this->assertSame('', $enclosure->url);
        $this->assertSame('', $enclosure->length);
        $this->assertSame('', $enclosure->type);

        $image = new FeedImage();

        $this->assertSame('', $image->title);
        $this->assertSame('', $image->url);
        $this->assertSame('', $image->link);
        $this->assertNull($image->width);
        $this->assertNull($image->height);
        $this->assertNull($image->description);
    }

    /**
     * Tests that a feed item only accepts an enclosure of the right type.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('accept only a real enclosure on a feed item')]
    public function testFeedItemEnclosureIsTyped(): void
    {
        $item      = new FeedItem();
        $enclosure = new FeedEnclosure();

        $item->setEnclosure($enclosure);

        $this->assertSame($enclosure, $item->enclosure);

        $this->expectException(\TypeError::class);

        $item->setEnclosure('not an enclosure');
    }

    /**
     * Tests the opensearch value objects.
     *
     * The two non empty defaults on the url are what a description document emits when a template
     * does not override them, so they are part of the published output.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('default an opensearch url to an html results link')]
    public function testOpensearchValueObjects(): void
    {
        $url = new OpensearchUrl();

        $this->assertSame('text/html', $url->type);
        $this->assertSame('results', $url->rel);
        $this->assertNull($url->template);

        $image = new OpensearchImage();

        $this->assertSame('', $image->data);
        $this->assertSame('', $image->type);
        $this->assertNull($image->width);
        $this->assertNull($image->height);
    }
}
