<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  com_finder
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Component\Finder\Site\Model;

use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Component\Finder\Site\Model\SearchModel;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\DatabaseQuery;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for \Joomla\Component\Finder\Site\Model\SearchModel
 *
 * @since  __DEPLOY_VERSION__
 */
#[CoversMethod(SearchModel::class, '_getListCount')]
class SearchModelTest extends UnitTestCase
{
    /**
     * The count must be done by the database on the grouped link ids, without
     * selecting the serialized result object of every matching row.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('counts grouped link ids in the database without selecting the result object')]
    public function testGetListCountDoesNotSelectObject(): void
    {
        $capturedQuery = null;

        $db = $this->createStub(DatabaseInterface::class);
        $db->method('quoteName')->willReturnCallback(
            static fn ($name, $as = null) => '`' . str_replace('.', '`.`', $name) . '`'
        );
        // DatabaseQuery is abstract; mock only its abstract methods so the
        // real query building and string conversion still run.
        $makeQuery = fn () => $this->getMockForAbstractClass(DatabaseQuery::class, [$db]);
        $db->method('createQuery')->willReturnCallback($makeQuery);
        $db->method('setQuery')->willReturnCallback(
            static function ($query) use (&$capturedQuery, $db) {
                $capturedQuery = $query;

                return $db;
            }
        );
        $db->method('loadResult')->willReturn('3');

        // A list query shaped like the one built by SearchModel::getListQuery().
        $listQuery = $makeQuery();
        $listQuery->select('l.link_id, l.object')
            ->select('SUM(m.weight) AS ordering')
            ->from('#__finder_links AS l')
            ->join('INNER', '`#__finder_links_terms` AS m ON m.link_id = l.link_id')
            ->whereIn($db->quoteName('l.access'), [1, 2])
            ->where('l.state = 1')
            ->where('m.term_id IN (10,11)')
            ->group('l.link_id')
            ->group('l.object')
            ->having('SUM(CASE WHEN m.term_id IN (10) THEN 1 ELSE 0 END) > 0')
            ->order('ordering DESC')
            ->setLimit(20, 0);

        $model = new class (['dbo' => $db], $this->createStub(MVCFactoryInterface::class)) extends SearchModel {
            public function _getListCount($query)
            {
                return parent::_getListCount($query);
            }
        };

        $this->assertSame(3, $model->_getListCount($listQuery));

        $countSql = (string) $capturedQuery;

        $this->assertStringContainsString('COUNT(*)', $countSql);
        $this->assertStringContainsString('`l`.`link_id`', $countSql);
        $this->assertStringContainsString('GROUP BY `l`.`link_id`', $countSql);
        $this->assertStringContainsString('HAVING SUM(CASE WHEN m.term_id IN (10) THEN 1 ELSE 0 END) > 0', $countSql);
        $this->assertStringNotContainsString('l.object', $countSql);
        $this->assertStringNotContainsString('ORDER BY', $countSql);

        // The bound view levels of the list query must be carried over.
        $this->assertSame(array_keys($listQuery->getBounded()), array_keys($capturedQuery->getBounded()));

        // The original list query must not be modified.
        $this->assertStringContainsString('l.object', (string) $listQuery);
    }
}
