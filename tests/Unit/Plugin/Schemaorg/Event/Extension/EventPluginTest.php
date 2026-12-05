<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Extension
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Plugin\Schemaorg\Event\Extension;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Event\Plugin\System\Schemaorg\BeforeCompileHeadEvent;
use Joomla\Plugin\Schemaorg\Event\Extension\Event;
use Joomla\Registry\Registry;
use Joomla\Tests\Unit\UnitTestCase;

/**
 * Test preparation of Event structured data.
 *
 * @since  __DEPLOY_VERSION__
 */
class EventPluginTest extends UnitTestCase
{
    private function compile(array $entry): array
    {
        $app = $this->createStub(CMSApplicationInterface::class);
        $app->method('get')->willReturn('Atlantic/Canary');
        $plugin = new Event(['name' => 'event', 'type' => 'schemaorg']);
        $plugin->setApplication($app);

        $schema = new Registry();
        $schema->loadArray(['@graph' => [$entry]]);
        $plugin->onSchemaBeforeCompileHead(new BeforeCompileHeadEvent('onSchemaBeforeCompileHead', [
            'subject' => $schema,
            'context' => 'com_content.article.1',
        ]));

        return $schema->get('@graph')[0];
    }

    public function testTimedEndKeepsTheTimeAndSummerOffset(): void
    {
        $entry = $this->compile([
            '@type'       => 'Event',
            'endDate'     => '2027-07-12',
            'endTime'     => '21:30',
            'eventStatus' => 'https://schema.org/EventScheduled',
        ]);

        $this->assertSame('2027-07-12T21:30:00+01:00', $entry['endDate']);
        $this->assertSame('https://schema.org/EventScheduled', $entry['eventStatus']);
        $this->assertArrayNotHasKey('endTime', $entry);
    }

    public function testDateOnlyEndAndGenericFallback(): void
    {
        $legacy    = ['genericTitle' => 'endDate', 'genericValue' => '2027-07-13'];
        $unrelated = ['genericTitle' => 'identifier', 'genericValue' => 'example'];

        $graphEntry = ['@type' => 'Event', 'genericField' => ['row1' => $legacy, 'row2' => $unrelated]];
        $this->assertSame($graphEntry, $this->compile($graphEntry));

        $entry = $this->compile($graphEntry + ['endDate' => '2027-07-12']);
        $this->assertSame('2027-07-12', $entry['endDate']);
        $this->assertSame(['row2' => $unrelated], $entry['genericField']);
    }

    public function testRepeatableRowsBecomeListsAndKeepZeroPrice(): void
    {
        $entry = $this->compile([
            '@type'  => 'Event',
            'offers' => [
                'offers0' => ['price' => '0', 'priceCurrency' => 'eur'],
                'offers2' => ['price' => '12.50', 'priceCurrency' => 'EUR', 'url' => 'https://example.com/tickets'],
                'offers5' => ['price' => '', 'priceCurrency' => ''],
            ],
            'performer' => [
                'performer0' => ['@type' => 'Person', 'name' => 'Ana'],
                'performer2' => ['@type' => 'PerformingGroup', 'name' => 'Band'],
                'performer3' => ['@type' => 'Person', 'name' => ' '],
            ],
        ]);

        $this->assertSame([
            ['@type' => 'Offer', 'priceCurrency' => 'EUR', 'price' => 0.0],
            ['@type' => 'Offer', 'url' => 'https://example.com/tickets', 'priceCurrency' => 'EUR', 'price' => 12.5],
        ], $entry['offers']);
        $this->assertSame([
            ['@type' => 'Person', 'name' => 'Ana'],
            ['@type' => 'PerformingGroup', 'name' => 'Band'],
        ], $entry['performer']);
    }

    public function testOtherSchemaTypesAreUnchanged(): void
    {
        $entry = ['@type' => 'Article', 'name' => 'News'];
        $this->assertSame($entry, $this->compile($entry));
    }
}
