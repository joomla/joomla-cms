<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Component
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Component;

use Joomla\CMS\Component\ComponentRecord;
use Joomla\Registry\Registry;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for \Joomla\CMS\Component\ComponentRecord
 *
 * @package     Joomla.UnitTest
 * @subpackage  Component
 * @since       __DEPLOY_VERSION__
 */
#[TestDox('A component record')]
class ComponentRecordTest extends UnitTestCase
{
    /**
     * Tests that a component record converts and caches its parameters.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('converts and caches its parameters')]
    public function testGetParamsConvertsAndCaches(): void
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
    #[TestDox('refuses parameters which are not valid JSON')]
    public function testGetParamsRefusesBrokenJson(): void
    {
        $this->expectException(\RuntimeException::class);

        (new ComponentRecord(['params' => '{broken']))->getParams();
    }
}
