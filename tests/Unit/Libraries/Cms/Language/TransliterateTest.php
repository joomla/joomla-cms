<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Language
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Language;

use Joomla\CMS\Language\Transliterate;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for Transliterate.
 *
 * The class carries a large literal lookup table. These tests take a representative sample across
 * Latin-1 and Latin Extended rather than trying to cover every mapping, and concentrate on the one
 * piece of real logic: which of the two tables the case argument applies.
 *
 * @package     Joomla.UnitTest
 * @subpackage  Language
 * @since       __DEPLOY_VERSION__
 */
#[TestDox('The transliterator')]
class TransliterateTest extends UnitTestCase
{
    /**
     * Accented characters and the ASCII they become when both tables are applied.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function dataBothCases(): array
    {
        return [
            'lower case vowels'  => ['aeioue', 'àéîõü'],
            'upper case vowels'  => ['AEIOUe', 'ÀÉÎÕÜ'],
            'n and c with marks' => ['nNcC', 'ñÑçÇ'],
            'sharp s expands'    => ['ss', 'ß'],
            'ae ligature'        => ['ae', 'æ'],
            'AE ligature'        => ['Ae', 'Æ'],
            'oe ligature'        => ['oe', 'œ'],
            'OE ligature'        => ['Oe', 'Œ'],
            'thorn'              => ['th', 'þ'],
            'upper case thorn'   => ['Th', 'Þ'],
            'a whole phrase'     => ['Ueber Groesse', 'Über Größe'],
            'plain ascii'        => ['plain ascii', 'plain ascii'],
            'empty string'       => ['', ''],
            'japanese passes'    => ['日本語', '日本語'],
            'cyrillic passes'    => ['привет', 'привет'],
        ];
    }

    /**
     * Tests the default, which applies both the lower and the upper case tables.
     *
     * Several of the mappings expand one character into two, which is the part a naive one to one
     * implementation would get wrong.
     *
     * @param   string  $expected  The ASCII the string must become
     * @param   string  $string    The string to transliterate
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('dataBothCases')]
    #[TestDox('replaces accented characters with ASCII')]
    public function testBothTablesAreAppliedByDefault(string $expected, string $string): void
    {
        $this->assertSame($expected, (new Transliterate())->utf8_latin_to_ascii($string));
    }

    /**
     * Tests that a negative case argument only applies the lower case table.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('touches only lower case characters when the case is negative')]
    public function testNegativeCaseOnlyTouchesLowerCase(): void
    {
        $transliterate = new Transliterate();

        $this->assertSame('aeioue', $transliterate->utf8_latin_to_ascii('àéîõü', -1));
        $this->assertSame('ÀÉÎÕÜ', $transliterate->utf8_latin_to_ascii('ÀÉÎÕÜ', -1));
    }

    /**
     * Tests that a positive case argument only applies the upper case table.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('touches only upper case characters when the case is positive')]
    public function testPositiveCaseOnlyTouchesUpperCase(): void
    {
        $transliterate = new Transliterate();

        $this->assertSame('AEIOUe', $transliterate->utf8_latin_to_ascii('ÀÉÎÕÜ', 1));
        $this->assertSame('àéîõü', $transliterate->utf8_latin_to_ascii('àéîõü', 1));
    }

    /**
     * Tests that a mixed case string is only half converted when the case argument is not zero.
     *
     * This asymmetry is the only real branch in the method, and the reason the default is zero.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('converts only one half of a mixed case string when the case is not zero')]
    public function testMixedCaseIsOnlyHalfConverted(): void
    {
        $transliterate = new Transliterate();

        // Only the lower case accents move: the capital U with diaeresis is left alone
        $this->assertSame('Über Groesse', $transliterate->utf8_latin_to_ascii('Über Größe', -1));

        // And the other way round: only the capital moves
        $this->assertSame('Ueber Größe', $transliterate->utf8_latin_to_ascii('Über Größe', 1));
        $this->assertSame('Ueber Groesse', $transliterate->utf8_latin_to_ascii('Über Größe', 0));
    }
}
