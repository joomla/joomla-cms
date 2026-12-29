<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Tuf
 *
 * @copyright   (C) 2024 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Tuf;

use Joomla\CMS\Table\Tuf;
use Joomla\CMS\TUF\DatabaseStorage;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for DatabaseStorage
 *
 * @package     Joomla.UnitTest
 * @subpackage  Tuf
 * @since       5.1.0
 */
class DatabaseStorageTest extends UnitTestCase
{
    /**
     * @return void
     *
     * @since   5.1.0
     */
    #[TestDox('reads the metadata columns of the table and ignores everything else')]
    public function testConstructorLoadsTheMetadataColumns()
    {
        $table         = $this->getTableStub(['root' => 'rootfoo']);
        $table->foobar = 'aaa';

        $object = new DatabaseStorage($table);

        $this->assertSame('rootfoo', $object->read('root'));
        $this->assertNull($object->read('targets'));
        $this->assertNull($object->read('foobar'));
    }

    /**
     * @return void
     *
     * @since   5.1.0
     */
    #[TestDox('reads what was written and forgets what was deleted')]
    public function testWriteAndDeleteChangeWhatIsRead()
    {
        $object = new DatabaseStorage($this->getTableStub(['root' => 'foo']));

        $object->write('root', 'bar');
        $object->write('targets', 'baz');

        $this->assertSame('bar', $object->read('root'));
        $this->assertSame('baz', $object->read('targets'));

        $object->delete('root');

        $this->assertNull($object->read('root'));
        $this->assertSame('baz', $object->read('targets'));
    }

    /**
     * @return void
     *
     * @since   5.1.0
     */
    public function testPersistUpdatesTableObjectState()
    {
        $tableMock = $this->getTableMock(['root' => 'foo', 'targets' => 'Joomla', 'nonexistent' => 'value']);

        $tableMock
            ->expects($this->once())
            ->method('save')
            ->with(['root' => 'foo', 'targets' => 'Joomla'])
            ->willReturn(true);

        $object = new DatabaseStorage($tableMock);
        $this->assertTrue($object->persist());
    }

    /**
     * @param array $mockData
     *
     * @since   5.1.0
     *
     * @return Tuf&\PHPUnit\Framework\MockObject\MockObject
     */
    protected function getTableMock(array $mockData)
    {
        return $this->fillTable($this->createMock(Tuf::class), $mockData);
    }

    /**
     * @param array $mockData
     *
     * @since   __DEPLOY_VERSION__
     *
     * @return Tuf&\PHPUnit\Framework\MockObject\Stub
     */
    protected function getTableStub(array $mockData)
    {
        return $this->fillTable($this->createStub(Tuf::class), $mockData);
    }

    /**
     * Writes the data to the metadata columns of the table double
     *
     * @param Tuf   $table     The table double
     * @param array $mockData  The column values
     *
     * @since   __DEPLOY_VERSION__
     *
     * @return Tuf
     */
    private function fillTable(Tuf $table, array $mockData): Tuf
    {
        foreach (DatabaseStorage::METADATA_COLUMNS as $column) {
            $table->$column = (!empty($mockData[$column])) ? $mockData[$column] : null;
        }

        return $table;
    }
}
