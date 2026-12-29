<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Form
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Form\Filter;

use Joomla\CMS\Form\Filter\TelFilter;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for TelFilter.
 *
 * @since  __DEPLOY_VERSION__
 */
class TelFilterTest extends UnitTestCase
{
    /**
     * Test data for the testItuNumbers method
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function dataItuNumbers(): array
    {
        return [
            'country code separated by a space' => ['+44 2079460000', '44.2079460000'],
            'grouped with several spaces'       => ['+44 20 7946 0000', '44.2079460000'],
            'without a space'                   => ['+442079460000', '.442079460000'],
        ];
    }

    /**
     * @param   string  $value     The phone number
     * @param   string  $expected  The filtered value
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('dataItuNumbers')]
    #[TestDox('keeps the digits of the ITU-T number "$value"')]
    public function testItuNumbers(string $value, string $expected): void
    {
        $element = new \SimpleXMLElement('<field name="phone" type="tel" filter="tel" />');

        $this->assertSame($expected, (new TelFilter())->filter($element, $value));
    }
}
