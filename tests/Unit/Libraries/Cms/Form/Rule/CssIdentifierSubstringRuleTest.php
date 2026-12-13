<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Form
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Form\Rule;

use Joomla\CMS\Form\Rule\CssIdentifierSubstringRule;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Test class for CssIdentifierSubstringRule.
 *
 * @since  __DEPLOY_VERSION__
 */
class CssIdentifierSubstringRuleTest extends UnitTestCase
{
    /**
     * Test data for the testRule method
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function dataTest(): array
    {
        $xml = new \SimpleXMLElement('<field
			name="unittest"
			type="text"
			validate="cssidentifiersubstring"
		/>');

        return [
            [true, $xml, ''],
            [true, $xml, 'header'],
            [true, $xml, '-mysuffix'],
            [true, $xml, 'user_profile'],
            [true, $xml, '@search-box'],
            [true, $xml, 'contact-form table'],
            // Unlike a full identifier a substring may start with a digit or two hyphens
            [true, $xml, '2footer'],
            [true, $xml, '--header'],
            [false, $xml, 'main-content!'],
            [false, $xml, 'a"b'],
            // preg_match() with the /u modifier cannot inspect malformed UTF-8, these must still be rejected
            [false, $xml, "a\"b\xC3\x28"],
            [false, $xml, "x<svg\xC3\x28"],
            [false, $xml, "ab\xC3\x28cd"],
        ];
    }

    /**
     * Tests the CssIdentifierSubstringRule::test method.
     *
     * @param   bool               $expected  The expected test result
     * @param   \SimpleXMLElement  $element   The SimpleXMLElement object representing the `<field>` tag for the form field object.
     * @param   string             $value     The form field value to validate.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('dataTest')]
    public function testRule(bool $expected, \SimpleXMLElement $element, string $value): void
    {
        $this->assertSame($expected, (new CssIdentifierSubstringRule())->test($element, $value));
    }
}
