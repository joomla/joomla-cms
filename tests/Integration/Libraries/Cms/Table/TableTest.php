<?php

/**
 * @package     Joomla.IntegrationTest
 * @subpackage  Table
 *
 * @copyright   (C) 2019 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Integration\Libraries\Cms\Table;

use Joomla\CMS\Access\Rules;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Table\Table;
use Joomla\Database\DatabaseInterface;
use Joomla\Event\Dispatcher;
use Joomla\Event\DispatcherInterface;
use Joomla\Event\EventInterface;
use Joomla\Tests\Integration\DBTestInterface;
use Joomla\Tests\Integration\DBTestTrait;
use Joomla\Tests\Integration\IntegrationTestCase;

/**
 * Test class for \Joomla\CMS\Table\Table.
 *
 * @since    4.0.0
 */
class TableTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    /**
     * @var    Table
     * @since  4.0.0
     */
    protected $object;

    /**
     * The application configuration the Factory application mock answers with
     *
     * @var    array
     * @since  __DEPLOY_VERSION__
     */
    private $appConfig = [];

    /**
     * The Factory statics before the test
     *
     * @var    array
     * @since  __DEPLOY_VERSION__
     */
    private $factoryBackup = [];

    /**
     * Sets up the fixture, for example, opens a network connection.
     * This method is called before a test is executed.
     *
     * @return  void
     *
     * @since   4.0.0
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->cleanDatabase();
        $this->setUpFactory();

        $dispatcher   = new Dispatcher();
        $this->object = $this->createTable($dispatcher);
    }

    /**
     * Restores the Factory and cleans up the database after a test.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function tearDown(): void
    {
        Factory::$application = $this->factoryBackup['application'];
        Factory::$database    = $this->factoryBackup['database'];
        Factory::$language    = $this->factoryBackup['language'];

        $this->cleanDatabase();

        parent::tearDown();
    }

    /**
     * Retrieve a list of schemas to load for this testcase
     *
     * @return array
     *
     * @since   4.0.0
     */
    public function getSchemasToLoad(): array
    {
        return ['framework.sql', 'testtable.sql', 'session.sql'];
    }

    /**
     * Test that the object has attributes equal to the columns of the table
     *
     * @return  void
     * @since   4.0.0
     */
    public function testObjectHasAttributesFromTable()
    {
        $fields = [
            'id',
            'title',
            'asset_id',
            'hits',
            'checked_out',
            'checked_out_time',
            'published',
            'publish_up',
            'publish_down',
            'ordering',
            'params',
        ];

        $this->assertSame(
            $fields,
            array_keys($this->object->getFields())
        );
    }

    /**
     * Test that bind() will take both arrays and objects
     *
     * @return  void
     * @since   4.0.0
     */
    public function testBindWorksWithArraysAndObjects()
    {
        $data = [
            'title'     => 'Test Title',
            'hits'      => 42,
            'published' => 1,
            'ordering'  => 23,
        ];

        $this->object->bind($data);

        $this->assertSame('Test Title', $this->object->title);
        $this->assertSame(42, $this->object->hits);
        $this->assertSame(1, $this->object->published);
        $this->assertSame(23, $this->object->ordering);

        $this->object->reset();

        $this->object->bind((object) $data);

        $this->assertSame('Test Title', $this->object->title);
        $this->assertSame(42, $this->object->hits);
        $this->assertSame(1, $this->object->published);
        $this->assertSame(23, $this->object->ordering);
    }

    /**
     * Test that bind() does not bind data that doesn't correspond with a column
     *
     * @return  void
     * @since   4.0.0
     */
    public function testBindOnlyBindsTableFields()
    {
        $data = [
            'title'      => 'Test Title',
            'hits'       => 42,
            'fakefield'  => 'Not present!',
            'published'  => 1,
            'ordering'   => 23,
            'fakefield2' => 'Not present either!',
        ];

        $this->object->bind($data);

        $this->assertSame('Test Title', $this->object->title);
        $this->assertSame(42, $this->object->hits);
        $this->assertSame(1, $this->object->published);
        $this->assertSame(23, $this->object->ordering);
        $this->assertNotTrue(isset($this->object->fakefield));
        $this->assertNotTrue(isset($this->object->fakefield2));
    }

    /**
     * Test that bind() properly ignores a list of fields
     *
     * @return  void
     * @since   4.0.0
     */
    public function testBindIgnoresFields()
    {
        $data = [
            'title'     => 'Test Title',
            'hits'      => 42,
            'published' => 1,
            'ordering'  => 23,
        ];
        $ignore = [
            'hits',
            'ordering',
        ];

        // Check for ignore fields as array
        $this->object->bind($data, $ignore);

        $this->assertSame('Test Title', $this->object->title);
        $this->assertSame(null, $this->object->hits);
        $this->assertSame(1, $this->object->published);
        $this->assertSame(null, $this->object->ordering);

        // Check for ignore fields as string
        $this->object->bind($data, 'hits ordering');

        $this->assertSame('Test Title', $this->object->title);
        $this->assertSame(null, $this->object->hits);
        $this->assertSame(1, $this->object->published);
        $this->assertSame(null, $this->object->ordering);
    }

    /**
     * Test that bind() properly JSON-encodes given fields
     *
     * @return  void
     * @since   4.0.0
     */
    public function testBindJSONEncodesFields()
    {
        $data = [
            'title'     => 'Test Title',
            'hits'      => 42,
            'published' => 1,
            'ordering'  => 23,
            'params'    => [
                'key'    => 'value',
                'nested' => [
                    'more' => 'values',
                    'even' => 'more',
                ],
                'object' => (object) [
                    'attribute1' => 'value1',
                    'attribute2' => 'value2',
                ],
            ],
        ];

        $this->object->set('_jsonEncode', ['params']);

        $this->object->bind($data);

        $this->assertSame(json_encode($data['params']), $this->object->params);
    }

    /**
     * Test that bind() requires either an array or an object
     *
     * @return  void
     * @since   4.0.0
     */
    public function testBindRequiresArrayOrObject()
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->object->bind(2);
    }

    /**
     * Test that bind() fires 2 events
     *
     * @return  void
     * @since   4.0.0
     */
    public function testBindFiresEvents()
    {
        $data = [
            'title'     => 'Test Title',
            'hits'      => 42,
            'published' => 1,
            'ordering'  => 23,
        ];

        $matcher        = $this->exactly(2);
        $dispatcherMock = $this->createMock(DispatcherInterface::class);
        $dispatcherMock->expects($matcher)
            ->method('dispatch')
            ->willReturnCallback(function (...$parameters) use ($matcher) {
                if ($matcher->numberOfInvocations() === 1) {
                    $this->assertSame('onTableBeforeBind', $parameters[0]);
                    $this->assertInstanceOf(EventInterface::class, $parameters[1]);
                } elseif ($matcher->numberOfInvocations() === 2) {
                    $this->assertSame('onTableAfterBind', $parameters[0]);
                    $this->assertInstanceOf(EventInterface::class, $parameters[1]);
                }

                return $parameters[1];
            });

        $this->object->setDispatcher($dispatcherMock);

        $this->object->bind($data);
    }

    /**
     * Test that reset() resets the table object properly
     *
     * @return  void
     * @since   4.0.0
     */
    public function testReset()
    {
        $this->object->id         = 25;
        $this->object->title      = 'My Title';
        $this->object->hits       = 42;
        $this->object->publish_up = '2005-09-22 12:00:00';
        $this->object->params     = '{"test":5}';
        $this->object->setError('Generic error');

        $matcher        = $this->exactly(2);
        $dispatcherMock = $this->createMock(DispatcherInterface::class);
        $dispatcherMock->expects($matcher)
            ->method('dispatch')
            ->willReturnCallback(function (...$parameters) use ($matcher) {
                if ($matcher->numberOfInvocations() === 1) {
                    $this->assertSame('onTableBeforeReset', $parameters[0]);
                    $this->assertInstanceOf(EventInterface::class, $parameters[1]);
                } elseif ($matcher->numberOfInvocations() === 2) {
                    $this->assertSame('onTableAfterReset', $parameters[0]);
                    $this->assertInstanceOf(EventInterface::class, $parameters[1]);
                }

                return $parameters[1];
            });

        $this->object->setDispatcher($dispatcherMock);

        $this->object->reset();

        // The primary keys should be left alone.
        $this->assertSame(
            25,
            $this->object->id
        );

        // The regular fields should get reset
        $this->assertSame(
            '',
            $this->object->title
        );

        $this->assertSame(
            '0',
            $this->object->hits
        );

        $this->assertSame(
            null,
            $this->object->publish_up
        );

        $this->assertSame(
            null,
            $this->object->params
        );

        $this->assertSame(
            [],
            $this->object->getErrors()
        );
    }

    /**
     * Test that store() inserts a new row and creates an asset for it below the root asset
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testStoreInsertsRowAndCreatesAsset()
    {
        $this->object->bind(['title' => 'New row', 'hits' => 3, 'params' => '{}']);

        $this->assertTrue($this->object->store());
        $this->assertGreaterThan(0, (int) $this->object->id);

        $row = $this->loadRow($this->object->id);

        $this->assertSame('New row', $row['title']);
        $this->assertEquals(3, $row['hits']);
        $this->assertEquals($this->object->asset_id, $row['asset_id']);

        $assets = $this->loadAssets();

        $this->assertCount(1, $assets);
        $this->assertEquals($this->object->asset_id, $assets[0]['id']);
        $this->assertSame('#__testtable.' . $this->object->id, $assets[0]['name']);
        $this->assertSame('#__testtable.' . $this->object->id, $assets[0]['title']);
        $this->assertEquals(1, $assets[0]['parent_id']);
        $this->assertEquals(1, $assets[0]['level']);
        $this->assertEquals(1, $assets[0]['lft']);
        $this->assertEquals(2, $assets[0]['rgt']);
        $this->assertEquals(3, $this->loadRootAsset()['rgt']);
    }

    /**
     * Test that store() updates an existing row and keeps its asset
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testStoreUpdatesRowAndKeepsAsset()
    {
        $this->object->bind(['title' => 'Original', 'params' => '{}']);
        $this->object->store();

        $id      = $this->object->id;
        $assetId = $this->object->asset_id;

        $this->object->title = 'Changed';

        $this->assertTrue($this->object->store());
        $this->assertSame($id, $this->object->id);
        $this->assertEquals($assetId, $this->object->asset_id);
        $this->assertSame('Changed', $this->loadRow($id)['title']);
        $this->assertSame(1, $this->countRows('#__testtable'));
        $this->assertCount(1, $this->loadAssets());
    }

    /**
     * Test that store() only writes null values when $updateNulls is set
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testStoreOnlyWritesNullsWhenRequested()
    {
        $id = $this->insertRow(['title' => 'Row', 'publish_up' => '2020-01-01 10:00:00']);

        $this->object->load($id);
        $this->object->publish_up = null;

        $this->assertTrue($this->object->store());
        $this->assertSame('2020-01-01 10:00:00', $this->loadRow($id)['publish_up']);

        $this->object->publish_up = null;

        $this->assertTrue($this->object->store(true));
        $this->assertNull($this->loadRow($id)['publish_up']);
    }

    /**
     * Test that store() writes the rules of the table into the asset
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testStoreWritesRulesToAsset()
    {
        $this->object->bind(['title' => 'With rules', 'params' => '{}']);
        $this->object->setRules(new Rules(['core.edit' => [3 => 1], 'core.delete' => [3 => 0]]));

        $this->assertTrue($this->object->store());

        $this->assertSame(
            ['core.edit' => [3 => 1], 'core.delete' => [3 => 0]],
            json_decode($this->loadAssets()[0]['rules'], true)
        );
    }

    /**
     * Test that store() repairs an asset_id which does not point to the asset of the row
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testStoreRepairsWrongAssetId()
    {
        $this->object->bind(['title' => 'Row', 'params' => '{}']);
        $this->object->store();

        $id      = $this->object->id;
        $assetId = (int) $this->object->asset_id;
        $db      = $this->getDBDriver();

        $db->setQuery(
            $db->createQuery()
                ->update($db->quoteName('#__testtable'))
                ->set($db->quoteName('asset_id') . ' = 999')
                ->where($db->quoteName('id') . ' = ' . (int) $id)
        )->execute();

        $this->object->load($id);
        $this->assertEquals(999, $this->object->asset_id);

        $this->assertTrue($this->object->store());
        $this->assertSame($assetId, (int) $this->object->asset_id);
        $this->assertEquals($assetId, $this->loadRow($id)['asset_id']);
        $this->assertCount(1, $this->loadAssets());
    }

    /**
     * Test that store() returns false and creates no asset when the database rejects a new row
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testStoreFailureOfInsertCreatesNoAsset()
    {
        $this->object->bind(['title' => str_repeat('x', 150), 'params' => '{}']);

        $this->assertFalse($this->object->store());
        $this->assertNotEmpty($this->object->getError());
        $this->assertSame(0, $this->countRows('#__testtable'));
        $this->assertCount(0, $this->loadAssets());
        $this->assertEquals(1, $this->loadRootAsset()['rgt']);
        $this->assertNull($this->object->asset_id);
    }

    /**
     * Test that store() returns false and leaves the row and its asset alone when the database rejects an update
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testStoreFailureOfUpdateKeepsRowAndAsset()
    {
        $this->object->bind(['title' => 'Row', 'params' => '{}']);
        $this->object->store();

        $id      = $this->object->id;
        $assetId = $this->object->asset_id;

        $this->object->title = str_repeat('x', 150);

        $this->assertFalse($this->object->store());
        $this->assertNotEmpty($this->object->getError());
        $this->assertSame($assetId, $this->object->asset_id);
        $this->assertSame('Row', $this->loadRow($id)['title']);

        $assets = $this->loadAssets();

        $this->assertCount(1, $assets);
        $this->assertEquals($assetId, $assets[0]['id']);
        $this->assertSame('#__testtable.' . $id, $assets[0]['name']);
    }

    /**
     * Test that load() loads a row by its primary key value
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testLoadByPrimaryKey()
    {
        $this->insertRow(['title' => 'First']);
        $id = $this->insertRow(['title' => 'Second', 'hits' => 7, 'params' => '{"a":1}']);

        $this->assertTrue($this->object->load($id));
        $this->assertEquals($id, $this->object->id);
        $this->assertSame('Second', $this->object->title);
        $this->assertEquals(7, $this->object->hits);
        $this->assertSame('{"a":1}', $this->object->params);
    }

    /**
     * Test that load() loads a row by an array of field values
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testLoadByFieldValues()
    {
        $this->insertRow(['title' => 'First', 'hits' => 1]);
        $id = $this->insertRow(['title' => 'Second', 'hits' => 2]);

        $this->assertTrue($this->object->load(['title' => 'Second', 'hits' => 2]));
        $this->assertEquals($id, $this->object->id);
    }

    /**
     * Test that load() without keys uses the current primary key value
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testLoadWithoutKeysUsesCurrentPrimaryKey()
    {
        $id = $this->insertRow(['title' => 'Row']);

        $this->object->id = $id;

        $this->assertTrue($this->object->load());
        $this->assertSame('Row', $this->object->title);
    }

    /**
     * Test that load() without keys and without a primary key value returns true without loading anything
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testLoadWithoutKeysAndPrimaryKeyValueDoesNothing()
    {
        $this->insertRow(['title' => 'Row']);

        $this->object->title = 'Unchanged';

        $this->assertTrue($this->object->load());
        $this->assertNull($this->object->id);
        $this->assertSame('Unchanged', $this->object->title);
    }

    /**
     * Test that load() returns false and resets the table when no row is found
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testLoadReturnsFalseForMissingRow()
    {
        $id = $this->insertRow(['title' => 'Row']);

        $this->object->load($id);

        $this->assertFalse($this->object->load($id + 100));
        $this->assertSame('', $this->object->title);
    }

    /**
     * Test that load() refuses fields which are not in the table
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testLoadThrowsForUnknownField()
    {
        $this->expectException(\UnexpectedValueException::class);

        $this->object->load(['nofield' => 1]);
    }

    /**
     * Test that delete() removes the row of the table instance and its asset
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testDeleteRemovesRowAndAsset()
    {
        $this->object->bind(['title' => 'Row', 'params' => '{}']);
        $this->object->store();

        $other = $this->insertRow(['title' => 'Other']);

        $this->assertTrue($this->object->delete());
        $this->assertSame(1, $this->countRows('#__testtable'));
        $this->assertNotEmpty($this->loadRow($other));
        $this->assertCount(0, $this->loadAssets());
        $this->assertEquals(1, $this->loadRootAsset()['rgt']);
    }

    /**
     * Test that delete() removes the row with the given primary key value
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testDeleteByPrimaryKeyValue()
    {
        $id    = $this->insertRow(['title' => 'Row']);
        $other = $this->insertRow(['title' => 'Other']);

        $this->assertTrue($this->object->delete($id));
        $this->assertEquals($id, $this->object->id);
        $this->assertEmpty($this->loadRow($id));
        $this->assertNotEmpty($this->loadRow($other));
    }

    /**
     * Test that delete() refuses to run without a primary key value
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testDeleteThrowsWithoutPrimaryKey()
    {
        $this->insertRow(['title' => 'Row']);

        try {
            $this->object->delete();
            $this->fail('delete() without a primary key value has to throw an exception');
        } catch (\UnexpectedValueException $e) {
            $this->assertSame(1, $this->countRows('#__testtable'));
        }
    }

    /**
     * Test that checkOut() writes the user and the time into the row
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testCheckOutWritesUserAndTime()
    {
        $id = $this->insertRow(['title' => 'Row']);

        $this->object->load($id);

        $this->assertTrue($this->object->checkOut(42));
        $this->assertSame(42, $this->object->checked_out);
        $this->assertNotEmpty($this->object->checked_out_time);

        $row = $this->loadRow($id);

        $this->assertEquals(42, $row['checked_out']);
        $this->assertSame($this->object->checked_out_time, $row['checked_out_time']);
    }

    /**
     * Test that checkOut() only changes the row with the given primary key value
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testCheckOutByPrimaryKeyValue()
    {
        $id    = $this->insertRow(['title' => 'Row']);
        $other = $this->insertRow(['title' => 'Other']);

        $this->assertTrue($this->object->checkOut(42, $id));
        $this->assertEquals(42, $this->loadRow($id)['checked_out']);
        $this->assertNull($this->loadRow($other)['checked_out']);
    }

    /**
     * Test that checkOut() refuses to run without a primary key value
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testCheckOutThrowsWithoutPrimaryKey()
    {
        $this->expectException(\UnexpectedValueException::class);

        $this->object->checkOut(42);
    }

    /**
     * Test that checkIn() resets the row to 0 and the null date when the table doesn't support null values
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testCheckInWithoutNullSupportWritesNullDate()
    {
        $id = $this->insertRow(['title' => 'Row', 'checked_out' => 42, 'checked_out_time' => '2020-01-01 10:00:00']);

        $this->object->load($id);

        $this->assertTrue($this->object->checkIn());
        $this->assertSame(0, $this->object->checked_out);
        $this->assertSame('', $this->object->checked_out_time);

        $row = $this->loadRow($id);

        $this->assertEquals(0, $row['checked_out']);
        $this->assertSame($this->getDBDriver()->getNullDate(), $row['checked_out_time']);
    }

    /**
     * Test that checkIn() resets the row to NULL when the table supports null values
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testCheckInWithNullSupportWritesNull()
    {
        $id    = $this->insertRow(['title' => 'Row', 'checked_out' => 42, 'checked_out_time' => '2020-01-01 10:00:00']);
        $other = $this->insertRow(['title' => 'Other', 'checked_out' => 42, 'checked_out_time' => '2020-01-01 10:00:00']);

        $this->object->set('_supportNullValue', true);

        $this->assertTrue($this->object->checkIn($id));
        $this->assertNull($this->object->checked_out);
        $this->assertNull($this->object->checked_out_time);

        $row = $this->loadRow($id);

        $this->assertNull($row['checked_out']);
        $this->assertNull($row['checked_out_time']);
        $this->assertEquals(42, $this->loadRow($other)['checked_out']);
    }

    /**
     * Test that checkIn() fires the global onAfterCheckin event with the table name
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testCheckInFiresGlobalAfterCheckinEvent()
    {
        $id       = $this->insertRow(['title' => 'Row', 'checked_out' => 42]);
        $subjects = [];

        $dispatcher = new Dispatcher();
        $dispatcher->addListener('onAfterCheckin', function (EventInterface $event) use (&$subjects) {
            $subjects[] = $event->getArgument('subject');
        });

        $this->object->setDispatcher($dispatcher);
        $this->object->checkIn($id);

        $this->assertSame(['#__testtable'], $subjects);
    }

    /**
     * Test that hasPrimaryKey() reports whether the auto increment key is set
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testHasPrimaryKey()
    {
        $this->assertFalse($this->object->hasPrimaryKey());

        $this->object->id = $this->insertRow(['title' => 'Row']);

        $this->assertTrue($this->object->hasPrimaryKey());
    }

    /**
     * Test that hit() increments the hits of the row
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testHitIncrementsHits()
    {
        $id    = $this->insertRow(['title' => 'Row', 'hits' => 5]);
        $other = $this->insertRow(['title' => 'Other', 'hits' => 5]);

        $this->object->load($id);

        $this->assertTrue($this->object->hit());
        $this->assertTrue($this->object->hit());
        $this->assertEquals(7, $this->object->hits);
        $this->assertEquals(7, $this->loadRow($id)['hits']);
        $this->assertEquals(5, $this->loadRow($other)['hits']);

        $this->assertTrue($this->object->hit($other));
        $this->assertEquals(6, $this->loadRow($other)['hits']);
    }

    /**
     * Test that isCheckedOut() ignores rows which are not checked out or checked out by the same user
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testIsCheckedOutIgnoresFreeRowsAndSameUser()
    {
        $this->assertFalse($this->object->isCheckedOut(5, 0));
        $this->assertFalse($this->object->isCheckedOut(5, 5));

        $this->object->checked_out = 5;

        $this->assertFalse($this->object->isCheckedOut(5));
    }

    /**
     * Test that isCheckedOut() treats a row as checked out when session metadata is not tracked
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testIsCheckedOutWithoutSessionMetadata()
    {
        $this->appConfig['session_metadata'] = false;

        $this->object->checked_out = 7;

        $this->assertTrue($this->object->isCheckedOut(5));
    }

    /**
     * Test that isCheckedOut() only treats a row as checked out when the user has a session
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testIsCheckedOutChecksSessionOfUser()
    {
        $this->appConfig['session_metadata'] = true;

        $this->object->checked_out = 7;

        $this->assertFalse($this->object->isCheckedOut(5));

        $session = (object) [
            'session_id' => 'session-of-user-7',
            'client_id'  => 0,
            'guest'      => 0,
            'time'       => time(),
            'userid'     => 7,
            'username'   => 'user7',
        ];
        $this->getDBDriver()->insertObject('#__session', $session);

        $this->assertTrue($this->object->isCheckedOut(5));
        $this->assertTrue($this->object->isCheckedOut(5, 7));
    }

    /**
     * Test that getNextOrder() returns the next ordering value
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testGetNextOrder()
    {
        $this->assertSame(1, $this->object->getNextOrder());

        $this->insertRow(['title' => 'A', 'ordering' => 1, 'published' => 1]);
        $this->insertRow(['title' => 'B', 'ordering' => 5, 'published' => 1]);
        $this->insertRow(['title' => 'C', 'ordering' => 9, 'published' => 0]);

        $this->assertSame(10, $this->object->getNextOrder());
        $this->assertSame(6, $this->object->getNextOrder($this->getDBDriver()->quoteName('published') . ' = 1'));
    }

    /**
     * Test that reorder() compacts the ordering values and leaves negative values alone
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testReorderCompactsOrdering()
    {
        $a = $this->insertRow(['title' => 'A', 'ordering' => 7]);
        $b = $this->insertRow(['title' => 'B', 'ordering' => 3]);
        $c = $this->insertRow(['title' => 'C', 'ordering' => 12]);
        $d = $this->insertRow(['title' => 'D', 'ordering' => -2]);

        $this->assertTrue($this->object->reorder());

        $this->assertSame([$a => 2, $b => 1, $c => 3, $d => -2], $this->loadOrdering());
    }

    /**
     * Test that reorder() only compacts the rows matching the WHERE clause
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testReorderWithWhereClause()
    {
        $a = $this->insertRow(['title' => 'A', 'ordering' => 4, 'published' => 1]);
        $b = $this->insertRow(['title' => 'B', 'ordering' => 8, 'published' => 0]);
        $c = $this->insertRow(['title' => 'C', 'ordering' => 6, 'published' => 1]);

        $this->assertTrue($this->object->reorder($this->getDBDriver()->quoteName('published') . ' = 1'));

        $this->assertSame([$a => 1, $b => 8, $c => 2], $this->loadOrdering());
    }

    /**
     * Test that move() swaps the ordering with the next row in the given direction
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testMoveSwapsOrdering()
    {
        $a = $this->insertRow(['title' => 'A', 'ordering' => 1]);
        $b = $this->insertRow(['title' => 'B', 'ordering' => 2]);
        $c = $this->insertRow(['title' => 'C', 'ordering' => 3]);

        $this->object->load($b);

        $this->assertTrue($this->object->move(1));
        $this->assertEquals(3, $this->object->ordering);
        $this->assertSame([$a => 1, $b => 3, $c => 2], $this->loadOrdering());

        $this->assertTrue($this->object->move(-1));
        $this->assertEquals(2, $this->object->ordering);
        $this->assertSame([$a => 1, $b => 2, $c => 3], $this->loadOrdering());

        $this->assertTrue($this->object->move(0));
        $this->assertSame([$a => 1, $b => 2, $c => 3], $this->loadOrdering());
    }

    /**
     * Test that move() keeps the ordering when there is no row in the given direction
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testMoveAtTheEnd()
    {
        $a = $this->insertRow(['title' => 'A', 'ordering' => 1]);
        $b = $this->insertRow(['title' => 'B', 'ordering' => 2]);

        $this->object->load($b);

        $this->assertTrue($this->object->move(1));
        $this->assertEquals(2, $this->object->ordering);
        $this->assertSame([$a => 1, $b => 2], $this->loadOrdering());
    }

    /**
     * Test that move() only considers the rows matching the WHERE clause
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testMoveWithWhereClause()
    {
        $a = $this->insertRow(['title' => 'A', 'ordering' => 1, 'published' => 1]);
        $b = $this->insertRow(['title' => 'B', 'ordering' => 2, 'published' => 0]);
        $c = $this->insertRow(['title' => 'C', 'ordering' => 3, 'published' => 1]);

        $this->object->load($a);

        $this->assertTrue($this->object->move(1, $this->getDBDriver()->quoteName('published') . ' = 1'));
        $this->assertSame([$a => 3, $b => 2, $c => 1], $this->loadOrdering());
    }

    /**
     * Test that publish() without arguments changes the state of the loaded row
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testPublishLoadedRow()
    {
        $id    = $this->insertRow(['title' => 'Row']);
        $other = $this->insertRow(['title' => 'Other']);

        $this->object->load($id);

        $this->assertTrue($this->object->publish());
        $this->assertEquals(1, $this->object->published);

        $row = $this->loadRow($id);

        $this->assertEquals(1, $row['published']);
        $this->assertNotNull($row['publish_up']);
        $this->assertEquals(0, $this->loadRow($other)['published']);

        $this->assertTrue($this->object->publish(null, 0));
        $this->assertEquals(0, $this->object->published);
        $this->assertEquals(0, $this->loadRow($id)['published']);
    }

    /**
     * Test that publish() returns false when there is no row to change
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testPublishWithoutPrimaryKeyReturnsFalse()
    {
        $this->assertFalse($this->object->publish());
        $this->assertSame('JLIB_DATABASE_ERROR_NO_ROWS_SELECTED', $this->object->getError());
    }

    /**
     * Test that publish() skips rows which are checked out by another user
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testPublishSkipsRowsCheckedOutByOtherUsers()
    {
        $free    = $this->insertRow(['title' => 'Free', 'checked_out' => 0]);
        $nulled  = $this->insertRow(['title' => 'Null']);
        $own     = $this->insertRow(['title' => 'Own', 'checked_out' => 5]);
        $foreign = $this->insertRow(['title' => 'Foreign', 'checked_out' => 7]);

        $this->assertTrue($this->object->publish([$free, $nulled, $own, $foreign], 1, 5));

        $this->assertEquals(1, $this->loadRow($free)['published']);
        $this->assertEquals(1, $this->loadRow($nulled)['published']);
        $this->assertEquals(1, $this->loadRow($own)['published']);
        $this->assertEquals(0, $this->loadRow($foreign)['published']);
        $this->assertEquals(7, $this->loadRow($foreign)['checked_out']);
    }

    /**
     * Test that publish() checks a single row in after changing its state
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testPublishChecksInSingleRow()
    {
        $id = $this->insertRow(['title' => 'Row', 'checked_out' => 5, 'checked_out_time' => '2020-01-01 10:00:00']);

        $this->assertTrue($this->object->publish($id, 1, 5));

        $row = $this->loadRow($id);

        $this->assertEquals(1, $row['published']);
        $this->assertEquals(0, $row['checked_out']);
    }

    /**
     * Test that publish() with several rows changes their state, but does not check them in
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     *
     * @todo    publish() only checks a row in when the number of changed rows equals the number of all given
     *          primary keys, but compares it with the result of the update of a single row. So with more than one
     *          primary key no row is checked in. This test documents the current behaviour.
     */
    public function testPublishDoesNotCheckInSeveralRows()
    {
        $a = $this->insertRow(['title' => 'A', 'checked_out' => 5]);
        $b = $this->insertRow(['title' => 'B', 'checked_out' => 5]);

        $this->assertTrue($this->object->publish([$a, $b], 1, 5));

        foreach ([$a, $b] as $id) {
            $row = $this->loadRow($id);

            $this->assertEquals(1, $row['published']);
            $this->assertEquals(5, $row['checked_out']);
        }
    }

    /**
     * Test that publish() decides about setting publish_up by the table instance, not by the changed rows
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     *
     * @todo    The check "if not previously set" looks at publish_up of the table instance. When publish() is called
     *          with primary keys on an empty instance, publish_up of every given row is overwritten with the current
     *          date. This test documents the current behaviour.
     */
    public function testPublishOverwritesPublishUpOfGivenRows()
    {
        $id = $this->insertRow(['title' => 'Row', 'publish_up' => '2020-01-01 10:00:00']);

        $this->assertTrue($this->object->publish($id));
        $this->assertNotSame('2020-01-01 10:00:00', $this->loadRow($id)['publish_up']);

        $this->object->load($id);
        $publishUp = $this->object->publish_up;

        $this->assertTrue($this->object->publish(null, 0));
        $this->assertTrue($this->object->publish());
        $this->assertSame($publishUp, $this->loadRow($id)['publish_up']);
    }

    /**
     * Test that save() binds, stores, checks in and reorders the row
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testSave()
    {
        $existing = $this->insertRow(['title' => 'Existing', 'ordering' => 4, 'published' => 1]);
        $other    = $this->insertRow(['title' => 'Other group', 'ordering' => 9, 'published' => 0]);

        $data = [
            'title'       => 'Saved',
            'params'      => '{}',
            'ordering'    => 8,
            'published'   => 1,
            'checked_out' => 5,
            'nofield'     => 'ignored',
        ];

        $this->assertTrue($this->object->save($data, 'published'));

        $row = $this->loadRow($this->object->id);

        $this->assertSame('Saved', $row['title']);
        $this->assertEquals(0, $row['checked_out']);
        $this->assertSame([$existing => 1, $other => 9, (int) $this->object->id => 2], $this->loadOrdering());
        $this->assertCount(1, $this->loadAssets());
    }

    /**
     * Test that a table with a composite primary key reports all its keys
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testCompositeKeyNames()
    {
        $table = $this->createCompositeTable();

        $this->assertSame('type_id', $table->getKeyName());
        $this->assertSame(['type_id', 'item_id'], $table->getKeyName(true));

        $table->type_id = 1;
        $table->item_id = 2;

        $this->assertSame(['type_id' => 1, 'item_id' => 2], $table->getPrimaryKey());
        $this->assertSame(['item_id' => 9, 'type_id' => 1], $table->getPrimaryKey(['item_id' => 9]));
    }

    /**
     * Test that store() inserts a row with a composite primary key and updates it afterwards
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testCompositeKeyStoreInsertsAndUpdates()
    {
        $this->insertInto('#__testtable_composite', ['type_id' => 1, 'item_id' => 3, 'title' => 'Other']);

        $table = $this->createCompositeTable();
        $table->bind(['type_id' => 1, 'item_id' => 2, 'title' => 'New row']);

        // Without auto increment the key only counts when the row exists in the database
        $this->assertFalse($table->hasPrimaryKey());
        $this->assertTrue($table->store());
        $this->assertTrue($table->hasPrimaryKey());

        $row = $this->loadFrom('#__testtable_composite', ['type_id' => 1, 'item_id' => 2]);

        $this->assertSame('New row', $row['title']);
        $this->assertEquals($table->asset_id, $row['asset_id']);

        $assets = $this->loadAssets();

        $this->assertCount(1, $assets);
        $this->assertSame('#__testtable_composite.1.2', $assets[0]['name']);

        $table->title = 'Changed';

        $this->assertTrue($table->store());
        $this->assertSame(2, $this->countRows('#__testtable_composite'));
        $this->assertSame('Changed', $this->loadFrom('#__testtable_composite', ['type_id' => 1, 'item_id' => 2])['title']);
        $this->assertSame('Other', $this->loadFrom('#__testtable_composite', ['type_id' => 1, 'item_id' => 3])['title']);
        $this->assertCount(1, $this->loadAssets());
    }

    /**
     * Test that load() needs all values of a composite primary key
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testCompositeKeyLoad()
    {
        $this->insertInto('#__testtable_composite', ['type_id' => 1, 'item_id' => 2, 'title' => 'A']);
        $this->insertInto('#__testtable_composite', ['type_id' => 2, 'item_id' => 2, 'title' => 'B']);

        $table = $this->createCompositeTable();

        $this->assertTrue($table->load(['type_id' => 2, 'item_id' => 2]));
        $this->assertSame('B', $table->title);

        $this->expectException(\InvalidArgumentException::class);

        $table->load(2);
    }

    /**
     * Test that delete() removes the row with the composite primary key and its asset
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testCompositeKeyDelete()
    {
        $table = $this->createCompositeTable();
        $table->bind(['type_id' => 1, 'item_id' => 2, 'title' => 'A']);
        $table->store();

        $this->insertInto('#__testtable_composite', ['type_id' => 1, 'item_id' => 3, 'title' => 'B']);
        $this->insertInto('#__testtable_composite', ['type_id' => 2, 'item_id' => 2, 'title' => 'C']);

        $this->assertTrue($table->delete());
        $this->assertNull($this->loadFrom('#__testtable_composite', ['type_id' => 1, 'item_id' => 2]));
        $this->assertCount(0, $this->loadAssets());

        $this->assertTrue($table->delete(['type_id' => 2, 'item_id' => 2]));
        $this->assertSame(1, $this->countRows('#__testtable_composite'));
        $this->assertNotNull($this->loadFrom('#__testtable_composite', ['type_id' => 1, 'item_id' => 3]));
    }

    /**
     * Test checkOut(), checkIn() and hit() with a composite primary key
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testCompositeKeyCheckOutCheckInAndHit()
    {
        $this->insertInto('#__testtable_composite', ['type_id' => 1, 'item_id' => 2, 'hits' => 4]);
        $this->insertInto('#__testtable_composite', ['type_id' => 1, 'item_id' => 3, 'hits' => 4]);

        $table = $this->createCompositeTable();
        $key   = ['type_id' => 1, 'item_id' => 2];

        $this->assertTrue($table->checkOut(42, $key));
        $this->assertEquals(42, $this->loadFrom('#__testtable_composite', $key)['checked_out']);
        $this->assertNull($this->loadFrom('#__testtable_composite', ['type_id' => 1, 'item_id' => 3])['checked_out']);

        $table->load($key);

        $this->assertTrue($table->checkIn());
        $this->assertEquals(0, $this->loadFrom('#__testtable_composite', $key)['checked_out']);

        $this->assertTrue($table->hit());
        $this->assertEquals(5, $this->loadFrom('#__testtable_composite', $key)['hits']);
        $this->assertEquals(4, $this->loadFrom('#__testtable_composite', ['type_id' => 1, 'item_id' => 3])['hits']);
    }

    /**
     * Test that publish() takes a list of composite primary keys
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testCompositeKeyPublish()
    {
        $this->insertInto('#__testtable_composite', ['type_id' => 1, 'item_id' => 2]);
        $this->insertInto('#__testtable_composite', ['type_id' => 1, 'item_id' => 3]);
        $this->insertInto('#__testtable_composite', ['type_id' => 2, 'item_id' => 2]);

        $table = $this->createCompositeTable();

        $this->assertTrue($table->publish([['type_id' => 1, 'item_id' => 2], ['type_id' => 2, 'item_id' => 2]]));

        $this->assertEquals(1, $this->loadFrom('#__testtable_composite', ['type_id' => 1, 'item_id' => 2])['published']);
        $this->assertEquals(0, $this->loadFrom('#__testtable_composite', ['type_id' => 1, 'item_id' => 3])['published']);
        $this->assertEquals(1, $this->loadFrom('#__testtable_composite', ['type_id' => 2, 'item_id' => 2])['published']);
    }

    /**
     * Test reorder() and move() with a composite primary key
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testCompositeKeyReorderAndMove()
    {
        $this->insertInto('#__testtable_composite', ['type_id' => 1, 'item_id' => 1, 'ordering' => 5]);
        $this->insertInto('#__testtable_composite', ['type_id' => 1, 'item_id' => 2, 'ordering' => 9]);
        $this->insertInto('#__testtable_composite', ['type_id' => 2, 'item_id' => 1, 'ordering' => 7]);

        $table = $this->createCompositeTable();
        $where = $this->getDBDriver()->quoteName('type_id') . ' = 1';

        $this->assertTrue($table->reorder($where));
        $this->assertSame(['1.1' => 1, '1.2' => 2, '2.1' => 7], $this->loadCompositeOrdering());

        $table->load(['type_id' => 1, 'item_id' => 1]);

        $this->assertTrue($table->move(1, $where));
        $this->assertSame(['1.1' => 2, '1.2' => 1, '2.1' => 7], $this->loadCompositeOrdering());
    }

    /**
     * Test that column aliases are registered lower case and sanitised
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testColumnAliasRegistration()
    {
        $this->assertSame('published', $this->object->getColumnAlias('published'));

        $this->object->setColumnAlias('Published', 'state');
        $this->object->setColumnAlias('ordering', 'sort` = 1; --');

        $this->assertSame('state', $this->object->getColumnAlias('published'));
        $this->assertSame('sort1', $this->object->getColumnAlias('ordering'));
        $this->assertSame('hits', $this->object->getColumnAlias('hits'));

        $table = $this->createAliasTable();

        $this->assertTrue($table->hasField('published'));
        $this->assertTrue($table->hasField('checked_out'));
        $this->assertFalse($table->hasField('publish_up'));
    }

    /**
     * Test that checkOut(), checkIn() and isCheckedOut() use the column aliases
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testColumnAliasCheckOutAndCheckIn()
    {
        $id    = $this->insertInto('#__testtable_alias', ['title' => 'Row'], 'id');
        $table = $this->createAliasTable();

        $table->load($id);

        $this->assertTrue($table->checkOut(42));
        $this->assertSame(42, $table->locked_by);

        $row = $this->loadFrom('#__testtable_alias', ['id' => $id]);

        $this->assertEquals(42, $row['locked_by']);
        $this->assertSame($table->locked_time, $row['locked_time']);

        $this->appConfig['session_metadata'] = false;

        $this->assertTrue($table->isCheckedOut(5));
        $this->assertFalse($table->isCheckedOut(42));

        $this->assertTrue($table->checkIn());
        $this->assertSame(0, $table->locked_by);
        $this->assertEquals(0, $this->loadFrom('#__testtable_alias', ['id' => $id])['locked_by']);
    }

    /**
     * Test that publish() uses the column aliases for the state and the check out
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testColumnAliasPublish()
    {
        $own     = $this->insertInto('#__testtable_alias', ['title' => 'Own', 'locked_by' => 5], 'id');
        $foreign = $this->insertInto('#__testtable_alias', ['title' => 'Foreign', 'locked_by' => 7], 'id');
        $table   = $this->createAliasTable();

        $this->assertTrue($table->publish($own, 1, 5));
        $this->assertTrue($table->publish($foreign, 1, 5));

        $this->assertEquals(1, $this->loadFrom('#__testtable_alias', ['id' => $own])['state']);
        $this->assertEquals(0, $this->loadFrom('#__testtable_alias', ['id' => $own])['locked_by']);
        $this->assertEquals(0, $this->loadFrom('#__testtable_alias', ['id' => $foreign])['state']);

        $table->load($own);

        $this->assertTrue($table->publish(null, 0));
        $this->assertSame(0, $table->state);
        $this->assertEquals(0, $this->loadFrom('#__testtable_alias', ['id' => $own])['state']);
    }

    /**
     * Test that getNextOrder(), reorder() and move() use the column alias for the ordering
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testColumnAliasOrdering()
    {
        $a     = $this->insertInto('#__testtable_alias', ['title' => 'A', 'sort' => 10], 'id');
        $b     = $this->insertInto('#__testtable_alias', ['title' => 'B', 'sort' => 30], 'id');
        $c     = $this->insertInto('#__testtable_alias', ['title' => 'C', 'sort' => 20], 'id');
        $table = $this->createAliasTable();

        $this->assertSame(31, $table->getNextOrder());

        $this->assertTrue($table->reorder());
        $this->assertEquals(1, $this->loadFrom('#__testtable_alias', ['id' => $a])['sort']);
        $this->assertEquals(3, $this->loadFrom('#__testtable_alias', ['id' => $b])['sort']);
        $this->assertEquals(2, $this->loadFrom('#__testtable_alias', ['id' => $c])['sort']);

        $table->load($a);

        $this->assertTrue($table->move(1));
        $this->assertEquals(2, $table->sort);
        $this->assertEquals(2, $this->loadFrom('#__testtable_alias', ['id' => $a])['sort']);
        $this->assertEquals(1, $this->loadFrom('#__testtable_alias', ['id' => $c])['sort']);
    }

    /**
     * Test that hit() uses the column alias in the database
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     *
     * @todo    hit() increments $this->hits instead of the aliased property, which raises an "Undefined property"
     *          warning and leaves $this->views unchanged. This test documents the current behaviour.
     */
    public function testColumnAliasHit()
    {
        $id    = $this->insertInto('#__testtable_alias', ['title' => 'Row', 'views' => 5], 'id');
        $table = $this->createAliasTable();

        $table->load($id);

        $warnings = [];

        set_error_handler(
            function (int $errno, string $errstr) use (&$warnings) {
                $warnings[] = $errstr;

                return true;
            },
            E_WARNING
        );

        try {
            $this->assertTrue($table->hit());
        } finally {
            restore_error_handler();
        }

        $this->assertEquals(6, $this->loadFrom('#__testtable_alias', ['id' => $id])['views']);
        $this->assertEquals(5, $table->views);
        $this->assertSame(1, $table->hits);
        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('Undefined property', $warnings[0]);
    }

    /**
     * Creates a table object for #__testtable.
     *
     * @param   DispatcherInterface  $dispatcher  The dispatcher
     *
     * @return  Table
     *
     * @since   __DEPLOY_VERSION__
     */
    private function createTable(DispatcherInterface $dispatcher): Table
    {
        return new class ('#__testtable', 'id', $this->getDBDriver(), $dispatcher) extends Table {
        };
    }

    /**
     * Creates a table object for #__testtable_composite, which has the primary key (type_id, item_id).
     *
     * @return  Table
     *
     * @since   __DEPLOY_VERSION__
     */
    private function createCompositeTable(): Table
    {
        return new class ('#__testtable_composite', ['type_id', 'item_id'], $this->getDBDriver(), new Dispatcher()) extends Table {
        };
    }

    /**
     * Creates a table object for #__testtable_alias, which uses column aliases for its special columns.
     *
     * @return  Table
     *
     * @since   __DEPLOY_VERSION__
     */
    private function createAliasTable(): Table
    {
        return new class ($this->getDBDriver(), new Dispatcher()) extends Table {
            public function __construct(DatabaseInterface $db, DispatcherInterface $dispatcher)
            {
                parent::__construct('#__testtable_alias', 'id', $db, $dispatcher);

                $this->setColumnAlias('published', 'state');
                $this->setColumnAlias('hits', 'views');
                $this->setColumnAlias('checked_out', 'locked_by');
                $this->setColumnAlias('checked_out_time', 'locked_time');
                $this->setColumnAlias('ordering', 'sort');
            }
        };
    }

    /**
     * Inserts a row into a table without using the Table class.
     *
     * @param   string   $table  The table
     * @param   array    $data   The column values
     * @param   ?string  $key    The auto increment column
     *
     * @return  integer  The value of the auto increment column, 0 without one
     *
     * @since   __DEPLOY_VERSION__
     */
    private function insertInto(string $table, array $data, ?string $key = null): int
    {
        $row = (object) $data;

        $this->getDBDriver()->insertObject($table, $row, $key);

        return $key ? (int) $row->$key : 0;
    }

    /**
     * Loads a row of a table by the given column values.
     *
     * @param   string  $table  The table
     * @param   array   $where  The column values
     *
     * @return  array|null
     *
     * @since   __DEPLOY_VERSION__
     */
    private function loadFrom(string $table, array $where): ?array
    {
        $db    = $this->getDBDriver();
        $query = $db->createQuery()
            ->select('*')
            ->from($db->quoteName($table));

        foreach ($where as $column => $value) {
            $query->where($db->quoteName($column) . ' = ' . (int) $value);
        }

        return $db->setQuery($query)->loadAssoc();
    }

    /**
     * Loads the ordering values of all rows of #__testtable_composite.
     *
     * @return  array  The ordering values, indexed by "type_id.item_id"
     *
     * @since   __DEPLOY_VERSION__
     */
    private function loadCompositeOrdering(): array
    {
        $db   = $this->getDBDriver();
        $rows = $db->setQuery(
            $db->createQuery()
                ->select($db->quoteName(['type_id', 'item_id', 'ordering']))
                ->from($db->quoteName('#__testtable_composite'))
                ->order($db->quoteName(['type_id', 'item_id']))
        )->loadAssocList();

        $ordering = [];

        foreach ($rows as $row) {
            $ordering[$row['type_id'] . '.' . $row['item_id']] = (int) $row['ordering'];
        }

        return $ordering;
    }

    /**
     * Puts the test database driver, an application and a language into the Factory.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    private function setUpFactory(): void
    {
        $this->factoryBackup = [
            'application' => Factory::$application,
            'database'    => Factory::$database,
            'language'    => Factory::$language,
        ];

        $this->appConfig = ['session_metadata' => true];

        $app = $this->createStub(CMSApplicationInterface::class);
        $app->method('get')
            ->willReturnCallback(fn ($name, $default = null) => $this->appConfig[$name] ?? $default);

        $language = $this->createStub(Language::class);
        $language->method('getTag')
            ->willReturn('en-GB');
        $language->method('_')
            ->willReturnArgument(0);

        Factory::$application = $app;
        Factory::$database    = $this->getDBDriver();
        Factory::$language    = $language;
    }

    /**
     * Removes all rows the tests create and resets the asset tree to the root asset.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    private function cleanDatabase(): void
    {
        $db = $this->getDBDriver();

        foreach (['#__testtable', '#__testtable_composite', '#__testtable_alias', '#__session'] as $table) {
            $db->setQuery($db->createQuery()->delete($db->quoteName($table)))->execute();
        }

        $db->setQuery(
            $db->createQuery()
                ->delete($db->quoteName('#__assets'))
                ->where($db->quoteName('id') . ' > 1')
        )->execute();
        $db->setQuery(
            $db->createQuery()
                ->update($db->quoteName('#__assets'))
                ->set($db->quoteName('lft') . ' = 0')
                ->set($db->quoteName('rgt') . ' = 1')
                ->where($db->quoteName('id') . ' = 1')
        )->execute();
    }

    /**
     * Inserts a row into #__testtable without using the Table class.
     *
     * @param   array  $data  The column values
     *
     * @return  integer  The id of the new row
     *
     * @since   __DEPLOY_VERSION__
     */
    private function insertRow(array $data): int
    {
        $row = (object) array_merge(['params' => ''], $data);

        $this->getDBDriver()->insertObject('#__testtable', $row, 'id');

        return (int) $row->id;
    }

    /**
     * Loads a row of #__testtable.
     *
     * @param   integer  $id  The id of the row
     *
     * @return  array|null
     *
     * @since   __DEPLOY_VERSION__
     */
    private function loadRow($id): ?array
    {
        $db = $this->getDBDriver();

        return $db->setQuery(
            $db->createQuery()
                ->select('*')
                ->from($db->quoteName('#__testtable'))
                ->where($db->quoteName('id') . ' = ' . (int) $id)
        )->loadAssoc();
    }

    /**
     * Loads the ordering values of all rows of #__testtable.
     *
     * @return  array  The ordering values, indexed by id
     *
     * @since   __DEPLOY_VERSION__
     */
    private function loadOrdering(): array
    {
        $db   = $this->getDBDriver();
        $rows = $db->setQuery(
            $db->createQuery()
                ->select($db->quoteName(['id', 'ordering']))
                ->from($db->quoteName('#__testtable'))
                ->order($db->quoteName('id'))
        )->loadAssocList();

        $ordering = [];

        foreach ($rows as $row) {
            $ordering[(int) $row['id']] = (int) $row['ordering'];
        }

        return $ordering;
    }

    /**
     * Counts the rows of a table.
     *
     * @param   string  $table  The table
     *
     * @return  integer
     *
     * @since   __DEPLOY_VERSION__
     */
    private function countRows(string $table): int
    {
        $db = $this->getDBDriver();

        return (int) $db->setQuery(
            $db->createQuery()
                ->select('COUNT(*)')
                ->from($db->quoteName($table))
        )->loadResult();
    }

    /**
     * Loads all assets except the root asset, ordered by their position in the tree.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    private function loadAssets(): array
    {
        $db = $this->getDBDriver();

        return $db->setQuery(
            $db->createQuery()
                ->select('*')
                ->from($db->quoteName('#__assets'))
                ->where($db->quoteName('id') . ' > 1')
                ->order($db->quoteName('lft'))
        )->loadAssocList();
    }

    /**
     * Loads the root asset.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    private function loadRootAsset(): array
    {
        $db = $this->getDBDriver();

        return $db->setQuery(
            $db->createQuery()
                ->select('*')
                ->from($db->quoteName('#__assets'))
                ->where($db->quoteName('id') . ' = 1')
        )->loadAssoc();
    }
}
