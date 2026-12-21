<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Actionlog
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Component\Actionlogs\Administrator\Helper;

use Joomla\Component\Actionlogs\Administrator\Helper\ActionlogsHelper;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for ActionlogsHelper
 *
 * @package     Joomla.UnitTest
 * @subpackage  Actionlog
 * @since       __DEPLOY_VERSION__
 */
#[TestDox('The ActionlogsHelper')]
class ActionlogsHelperTest extends UnitTestCase
{
    /**
     * Values a spreadsheet reads as a formula.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function formulaProvider(): array
    {
        return [
            'equals sign'     => ['=1+1'],
            'plus sign'       => ['+1+1'],
            'minus sign'      => ['-1+1'],
            'at sign'         => ['@SUM(A1)'],
            'tab'             => ["\t=1+1"],
            'carriage return' => ["\r=1+1"],
        ];
    }

    /**
     * Values a spreadsheet reads as text.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function plainValueProvider(): array
    {
        return [
            'empty'         => [''],
            'name'          => ['John Doe'],
            'ip address'    => ['127.0.0.1'],
            'inner equals'  => ['a=1+1'],
            'inner tab'     => ["a\t=1+1"],
            'leading space' => [' =1+1'],
        ];
    }

    /**
     * @param   string  $value  The value to escape
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('formulaProvider')]
    #[TestDox('prefixes a space to the CSV value $value')]
    public function testEscapesFormulaValues(string $value)
    {
        $this->assertSame(' ' . $value, $this->escapeCsvFormula($value));
    }

    /**
     * @param   string  $value  The value to escape
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('plainValueProvider')]
    #[TestDox('keeps the CSV value $value unchanged')]
    public function testKeepsPlainValues(string $value)
    {
        $this->assertSame($value, $this->escapeCsvFormula($value));
    }

    /**
     * Calls the protected escapeCsvFormula() of the helper.
     *
     * @param   string  $value  The value to escape
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    private function escapeCsvFormula(string $value): string
    {
        $helper = new class () extends ActionlogsHelper {
            public static function escape(string $value): string
            {
                return self::escapeCsvFormula($value);
            }
        };

        return $helper::escape($value);
    }
}
