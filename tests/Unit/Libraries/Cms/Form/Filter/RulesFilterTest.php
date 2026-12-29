<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Form
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Form\Filter;

use Joomla\CMS\Form\Filter\RulesFilter;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for RulesFilter.
 *
 * The filter turns the permissions grid posted by the rules form field into the nested array of
 * booleans a Rules object is built from. The element, group, input registry and form are not read,
 * so they are all passed as null.
 *
 * @package     Joomla.UnitTest
 * @subpackage  Form
 * @since       __DEPLOY_VERSION__
 */
#[TestDox('The rules form filter')]
class RulesFilterTest extends UnitTestCase
{
    /**
     * Test data for the testPermissionIsCastToBoolean method.
     *
     * Note that the check is a loose `$p == '1' || $p === 'true'`, so anything which loosely equals
     * 1 is an allow and everything else which is not an empty string is a deny.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function dataPermissions(): array
    {
        return [
            'string one is allow'      => [true, '1'],
            'string true is allow'     => [true, 'true'],
            'integer one is allow'     => [true, 1],
            'boolean true is allow'    => [true, true],
            'leading zero is allow'    => [true, '01'],
            'string zero is deny'      => [false, '0'],
            'string false is deny'     => [false, 'false'],
            'arbitrary string is deny' => [false, 'nonsense'],
            'minus one is deny'        => [false, '-1'],
        ];
    }

    /**
     * Tests how a single posted permission value is cast.
     *
     * @param   boolean  $expected  The boolean the value must be cast to
     * @param   mixed    $value     The posted permission value
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('dataPermissions')]
    #[TestDox('casts a posted permission to a boolean')]
    public function testPermissionIsCastToBoolean(bool $expected, $value): void
    {
        $filter  = new RulesFilter();
        $element = new \SimpleXMLElement('<field name="unittest" type="rules" filter="rules" />');

        $result = $filter->filter($element, ['core.edit' => ['6' => $value]], null, null, null);

        $this->assertSame(['core.edit' => [6 => $expected]], $result);
    }

    /**
     * Test data for the testGridIsFiltered method.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function dataGrids(): array
    {
        return [
            // The identity is left out of the action entirely rather than being stored as false, which
            // is what makes the difference between "inherit" and "deny" in the saved rules.
            'inherited permission is dropped' => [
                ['core.edit' => [6 => true, 8 => false]],
                ['core.edit' => ['6' => '1', '7' => '', '8' => '0']],
            ],

            // The action key itself is created before the identities are walked, so it is kept even
            // when nothing is stored under it.
            'action with only inherited permissions survives empty' => [
                ['core.edit' => []],
                ['core.edit' => ['6' => '', '7' => '']],
            ],
            'every action is filtered' => [
                [
                    'core.edit'       => [6 => true],
                    'core.delete'     => [6 => false],
                    'core.edit.state' => [6 => true, 7 => false],
                ],
                [
                    'core.edit'       => ['6' => '1'],
                    'core.delete'     => ['6' => '0'],
                    'core.edit.state' => ['6' => 'true', '7' => 'false'],
                ],
            ],
            'null produces an empty array'        => [[], null],
            'empty array produces an empty array' => [[], []],

            // The value is cast to an array first, so an object is accepted too.
            'object is accepted' => [
                ['core.edit' => [6 => true]],
                (object) ['core.edit' => ['6' => '1']],
            ],
        ];
    }

    /**
     * Tests how a posted permissions grid is filtered.
     *
     * @param   array  $expected  The expected rules array
     * @param   mixed  $value     The posted permissions grid
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('dataGrids')]
    #[TestDox('filters a posted permissions grid')]
    public function testGridIsFiltered(array $expected, $value): void
    {
        $filter  = new RulesFilter();
        $element = new \SimpleXMLElement('<field name="unittest" type="rules" filter="rules" />');

        $this->assertSame($expected, $filter->filter($element, $value, null, null, null));
    }
}
