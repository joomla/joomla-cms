<?php

/**
 * @package     Joomla.IntegrationTest
 * @subpackage  Table
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Integration\Libraries\Cms\Table;

use Joomla\CMS\Table\Nested;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseFactory;
use Joomla\Database\Exception\ExecutionFailureException;
use Joomla\Event\Dispatcher;
use Joomla\Tests\Integration\DBTestInterface;
use Joomla\Tests\Integration\DBTestTrait;
use Joomla\Tests\Integration\IntegrationTestCase;

/**
 * Test class for \Joomla\CMS\Table\Nested.
 *
 * @since    __DEPLOY_VERSION__
 */
class NestedTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    /**
     * The nodes of the test tree as id, parent_id, lft, rgt, level, alias, path
     *
     * @var    array
     * @since  __DEPLOY_VERSION__
     */
    private const NODES = [
        [1, 0, 0, 9, 0, 'root', ''],
        [2, 1, 1, 4, 1, 'first', 'first'],
        [3, 2, 2, 3, 2, 'child', 'first/child'],
        [4, 1, 5, 6, 1, 'second', 'second'],
        [5, 1, 7, 8, 1, 'third', 'third'],
    ];

    /**
     * A second connection, which acts like a parallel request
     *
     * @var    DatabaseDriver
     * @since  __DEPLOY_VERSION__
     */
    private $parallelDriver;

    /**
     * Sets up the fixture, for example, opens a network connection.
     * This method is called before a test is executed.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function setUp(): void
    {
        parent::setUp();

        $db = $this->getDBDriver();
        $db->truncateTable('#__testnested');

        $query = $db->createQuery()
            ->insert($db->quoteName('#__testnested'))
            ->columns($db->quoteName(['id', 'parent_id', 'lft', 'rgt', 'level', 'alias', 'path']));

        foreach (self::NODES as $node) {
            $query->values(implode(',', array_map(fn ($value) => \is_int($value) ? $value : $db->quote($value), $node)));
        }

        $db->setQuery($query)->execute();

        $engine = getenv('JTEST_DB_ENGINE') ?: JTEST_DB_ENGINE;

        $this->parallelDriver = (new DatabaseFactory())->getDriver(
            $engine,
            [
                'database' => getenv('JTEST_DB_NAME') ?: JTEST_DB_NAME,
                'host'     => getenv('JTEST_DB_HOST') ?: JTEST_DB_HOST,
                'user'     => getenv('JTEST_DB_USER') ?: JTEST_DB_USER,
                'password' => getenv('JTEST_DB_PASSWORD') ?: JTEST_DB_PASSWORD,
                'prefix'   => $db->getPrefix(),
            ]
        );

        // Do not wait longer than one second for a locked table
        $this->parallelDriver
            ->setQuery($engine === 'pgsql' ? "SET lock_timeout = '1s'" : 'SET SESSION lock_wait_timeout = 1')
            ->execute();
    }

    /**
     * This method is called after a test is executed.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function tearDown(): void
    {
        $this->parallelDriver->disconnect();

        parent::tearDown();
    }

    /**
     * Retrieve a list of schemas to load for this testcase
     *
     * @return array
     *
     * @since   __DEPLOY_VERSION__
     */
    public function getSchemasToLoad(): array
    {
        return ['testnested.sql'];
    }

    /**
     * Test that saveorder() moves the nodes and allows other requests to use the table afterwards
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testSaveorderMovesNodes()
    {
        $table = $this->createTable();

        $this->assertNotFalse($table->saveorder([2, 4, 5], [7, 5, 1]));
        $this->assertSame(
            ['1' => '0-9', '5' => '1-2', '4' => '3-4', '2' => '5-8', '3' => '6-7'],
            $this->loadTree()
        );
    }

    /**
     * Test that a parallel request can not read the tree while saveorder() is changing it
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testSaveorderLocksTheTable()
    {
        $tree  = null;
        $table = $this->createTable(function () use (&$tree) {
            try {
                $tree = $this->loadTree();
            } catch (ExecutionFailureException $e) {
                $tree = 'locked';
            }
        });

        $table->saveorder([2, 4, 5], [7, 5, 1]);

        $this->assertSame('locked', $tree);
    }

    /**
     * Test that saveorder() does not leave the table locked when it fails
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testSaveorderUnlocksTheTableOnError()
    {
        $table = $this->createTable(function () {
            throw new \RuntimeException('Rebuild failed');
        });

        try {
            $table->saveorder([2, 4, 5], [7, 5, 1]);
            $this->fail('The exception has to be thrown');
        } catch (\RuntimeException $e) {
            $this->assertSame('Rebuild failed', $e->getMessage());
        }

        $this->assertCount(5, $this->loadTree());
    }

    /**
     * Test that saveorder() does not lock the table when the arguments are invalid
     *
     * @return  void
     * @since   __DEPLOY_VERSION__
     */
    public function testSaveorderWithInvalidArguments()
    {
        $this->assertFalse($this->createTable()->saveorder([2, 4], [5]));
        $this->assertCount(5, $this->loadTree());
    }

    /**
     * Create the table object
     *
     * @param   ?\Closure  $onRebuild  Is called before the tree is rebuilt
     *
     * @return  Nested
     *
     * @since   __DEPLOY_VERSION__
     */
    private function createTable(?\Closure $onRebuild = null): Nested
    {
        $table = new class ('#__testnested', 'id', $this->getDBDriver(), new Dispatcher()) extends Nested {
            public $onRebuild;

            public function rebuild($parentId = null, $leftId = 0, $level = 0, $path = '')
            {
                if ($parentId === null && $this->onRebuild) {
                    ($this->onRebuild)();
                }

                return parent::rebuild($parentId, $leftId, $level, $path);
            }
        };

        $table->onRebuild = $onRebuild;

        return $table;
    }

    /**
     * Load the left and right values of all nodes with the second connection
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    private function loadTree(): array
    {
        $db    = $this->parallelDriver;
        $query = $db->createQuery()
            ->select($db->quoteName(['id', 'lft', 'rgt']))
            ->from($db->quoteName('#__testnested'))
            ->order($db->quoteName('lft'));

        return array_map(fn ($node) => $node->lft . '-' . $node->rgt, $db->setQuery($query)->loadObjectList('id'));
    }
}
