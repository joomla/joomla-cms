<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Menu
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Menu;

use Joomla\CMS\Menu\MenuItem;
use Joomla\Registry\Registry;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for \Joomla\CMS\Menu\MenuItem
 *
 * @package     Joomla.UnitTest
 * @subpackage  Menu
 * @since       __DEPLOY_VERSION__
 */
#[TestDox('A menu item')]
class MenuItemTest extends UnitTestCase
{
    /**
     * Provides raw parameter strings and the parameters a menu item should end up with.
     *
     * Joomla shipped a broken sample for several years, so the menu item swallows a JSON error and
     * falls back to empty parameters, where the component record refuses the same input.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function getParamsProvider(): array
    {
        return [
            'valid JSON'  => ['{"b":2}', ['b' => 2]],
            'broken JSON' => ['{broken', []],
        ];
    }

    /**
     * Tests that a menu item converts and caches its parameters, falling back to empty ones for
     * broken JSON.
     *
     * @param   string  $params    The raw parameters
     * @param   array   $expected  The expected parameters
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('converts and caches its parameters with $_dataName')]
    #[DataProvider('getParamsProvider')]
    public function testGetParams(string $params, array $expected): void
    {
        $item = new MenuItem(['params' => $params]);

        $this->assertInstanceOf(Registry::class, $item->getParams());
        $this->assertSame($expected, $item->getParams()->toArray());
        $this->assertSame($item->getParams(), $item->getParams(), 'The registry is built once and kept');
    }
}
