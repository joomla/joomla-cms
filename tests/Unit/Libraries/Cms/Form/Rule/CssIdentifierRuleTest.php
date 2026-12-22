<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Form
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Form\Rule;

use Joomla\CMS\Form\Rule\CssIdentifierRule;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Test class for CssIdentifierRule.
 *
 * @since  5.4.3
 */
class CssIdentifierRuleTest extends UnitTestCase
{
    /**
     * Test data for the testRule method
     *
     * @return  array
     *
     * @since   5.4.3
     */
    public static function dataTest(): array
    {
        $xml = new \SimpleXMLElement('<field
			name="unittest"
			type="text"
			validate="cssidentifier"
		/>');

        return [
            [true, $xml, ''],
            [true, $xml, 'header'],
            [true, $xml, 'main-content'],
            [true, $xml, 'footer'],
            [true, $xml, '-sidebar'],
            [true, $xml, 'navigation'],
            [true, $xml, 'hero-section'],
            [true, $xml, 'login-form2'],
            [true, $xml, 'user_profile'],
            [true, $xml, '@search-box'],
            [true, $xml, 'contact-form table'],
            [true, $xml, ' header '],
            [true, $xml, '\26 123'],
            [true, $xml, '\000026123'],
            [true, $xml, '\000026 123'],
            [true, $xml, '\&123'],
            [true, $xml, '\32 footer'],
            [true, $xml, '-\35 navigation'],
            [true, $xml, '\-5navigation'],
            [true, $xml, '-\-header'],
            [true, $xml, 'w-1\/2 bg-\[\#fff\]'],
            [true, $xml, 'foo\ bar'],
            [true, $xml, 'foo\\\\bar'],
            [true, $xml, 'foo\\\\ bar'],
            [true, $xml, 'header \26 123 footer'],
            [true, $xml, '\22 \27 \3c \3e'],
            [false, $xml, '0'],
            [false, $xml, '2footer'],
            [false, $xml, '-5navigation'],
            [false, $xml, '--header'],
            [false, $xml, 'main-content!'],
            [false, $xml, "header\n"],
            [false, $xml, '\26  123'],
            [false, $xml, 'foo\\\\ 2bar'],
            [false, $xml, 'foo\\'],
            [false, $xml, 'foo\\\\\\'],
            [false, $xml, "foo\\\nbar"],
            [false, $xml, "foo\\\rbar"],
            [false, $xml, "foo\\\fbar"],
            [false, $xml, "foo\\\0bar"],
            [false, $xml, "foo\\\tbar"],
            [false, $xml, "foo\\\x7fbar"],
            [false, $xml, 'foo\"bar'],
            [false, $xml, "foo\\'bar"],
            [false, $xml, 'foo\<bar'],
            [false, $xml, 'foo\>bar'],
        ];
    }

    /**
     * Tests the CssIdentifierRule::test method.
     *
     * @param   bool               $expected  The expected test result
     * @param   \SimpleXMLElement  $element   The SimpleXMLElement object representing the `<field>` tag for the form field object.
     * @param   string             $value     The form field value to validate.
     *
     * @return  void
     *
     * @since   5.4.3
     */
    #[DataProvider('dataTest')]
    public function testRule(bool $expected, \SimpleXMLElement $element, string $value): void
    {
        $this->assertSame($expected, (new CssIdentifierRule())->test($element, $value));
    }
}
