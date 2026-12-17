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
     * Tests that single quoted values are not recognised.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('does not recognise a single quoted value')]
    public function testSingleQuotesAreNotSupported(): void
    {
        $this->assertSame([], Utility::parseAttributes("a='1'"));
    }

    /**
     * Tests that more than one space around the equals sign is not recognised.
     *
     * The pattern allows at most one whitespace character on each side, so a more generously
     * spaced attribute string is silently ignored rather than parsed.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('does not recognise more than one space around the equals sign')]
    public function testOnlyOneSpaceIsAllowedAroundTheEqualsSign(): void
    {
        $this->assertSame([], Utility::parseAttributes('a  =  "1"'));
        $this->assertSame([], Utility::parseAttributes('a  ="1"'));
        $this->assertSame([], Utility::parseAttributes('a=  "1"'));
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
     * The php.ini values cannot be changed at runtime, so no absolute byte count is asserted. What
     * is asserted is the relationship between the answers.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('reports the smallest of the limits which apply')]
    public function testMaxUploadSizeIsTheSmallestLimit(): void
    {
        $this->setUpHtmlHelper();

        $withoutCustom = (int) Utility::getMaxUploadSize();

        $this->assertGreaterThan(0, $withoutCustom);

        // A custom limit below the ini limits wins
        $this->assertSame(1048576, (int) Utility::getMaxUploadSize('1M'));

        // A custom limit above them does not raise the answer
        $this->assertSame($withoutCustom, (int) Utility::getMaxUploadSize('999G'));
    }

    /**
     * Tests that a custom limit of nothing is ignored.
     *
     * The guard is a greater than zero comparison, so both an empty string and a zero fall back to
     * the ini limits rather than capping the upload at nothing.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('ignores a custom limit of zero or nothing')]
    public function testEmptyCustomLimitIsIgnored(): void
    {
        $this->setUpHtmlHelper();

        $withoutCustom = (int) Utility::getMaxUploadSize();

        $this->assertSame($withoutCustom, (int) Utility::getMaxUploadSize('0'));
        $this->assertSame($withoutCustom, (int) Utility::getMaxUploadSize(''));
    }
}
