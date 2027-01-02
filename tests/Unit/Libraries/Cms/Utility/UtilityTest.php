<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Utility
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Utility;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\HTML\Registry;
use Joomla\CMS\Utility\Utility;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for Utility.
 *
 * @package     Joomla.UnitTest
 * @subpackage  Utility
 * @since       __DEPLOY_VERSION__
 */
#[TestDox('The utility helper')]
class UtilityTest extends UnitTestCase
{
    /**
     * Attribute strings and the pairs they parse into.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function dataAttributes(): array
    {
        return [
            'two attributes'          => [['width' => '100', 'height' => '50'], 'width="100" height="50"'],
            'a namespaced name'       => [['xml:lang' => 'en'], 'xml:lang="en"'],
            'a data attribute'        => [['data-foo' => 'bar'], 'data-foo="bar"'],
            'an empty value'          => [['a' => ''], 'a=""'],
            'one space either side'   => [['a' => '1'], 'a = "1"'],
            'a space before the sign' => [['a' => '1'], 'a ="1"'],
            'a space after the sign'  => [['a' => '1'], 'a= "1"'],
            'the last one wins'       => [['a' => '2'], 'a="1" a="2"'],
            'nothing to parse'        => [[], 'no attributes here'],
            'an empty string'         => [[], ''],

            // Single quoted values are not recognised, and the pattern allows at most one whitespace
            // character on each side of the equals sign, so these are silently ignored
            'a single quoted value'      => [[], "a='1'"],
            'two spaces either side'     => [[], 'a  =  "1"'],
            'two spaces before the sign' => [[], 'a  ="1"'],
            'two spaces after the sign'  => [[], 'a=  "1"'],
        ];
    }

    /**
     * Tests the attribute parsing.
     *
     * @param   array   $expected  The pairs which must be parsed out
     * @param   string  $string    The attribute string
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('dataAttributes')]
    #[TestDox('parses an attribute string into pairs')]
    public function testParseAttributes(array $expected, string $string): void
    {
        $this->assertSame($expected, Utility::parseAttributes($string));
    }

    /**
     * Sets up the container and the HTML service registry the size helper resolves through.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    private function setUpHtmlHelper(): void
    {
        $this->setUpContainer([Registry::class => new Registry()]);

        // HTMLHelper::_() writes its resolutions back into these, so they have to be put back after
        $this->setStaticProperty(HTMLHelper::class, 'registry', []);
        $this->setStaticProperty(HTMLHelper::class, 'serviceRegistry', null);
    }

    /**
     * Tests that the maximum upload size is the smallest of the limits which apply.
     *
     * The php.ini values cannot be changed at runtime, so the custom limits are chosen relative to
     * the answer without a custom limit.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('reports the smallest of the limits which apply and ignores a custom limit of zero or nothing')]
    public function testMaxUploadSizeIsTheSmallestLimit(): void
    {
        $this->setUpHtmlHelper();

        $withoutCustom = (int) Utility::getMaxUploadSize();

        $this->assertGreaterThan(0, $withoutCustom);

        // A custom limit below the ini limits wins
        $this->assertSame($withoutCustom - 1, (int) Utility::getMaxUploadSize((string) ($withoutCustom - 1)));

        // A custom limit above them does not raise the answer
        $this->assertSame($withoutCustom, (int) Utility::getMaxUploadSize((string) ($withoutCustom + 1)));

        // The guard is a greater than zero comparison, so zero and nothing fall back to the ini limits
        $this->assertSame($withoutCustom, (int) Utility::getMaxUploadSize('0'));
        $this->assertSame($withoutCustom, (int) Utility::getMaxUploadSize(''));
    }
}
