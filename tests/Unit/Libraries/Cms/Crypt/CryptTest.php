<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Crypt
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Crypt;

use Joomla\CMS\Crypt\Crypt;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for Crypt.
 *
 * The class is deprecated and due to be removed in 8.0, so only the static helpers the CMS adds on
 * top of the framework class are covered, and only enough to guard their contract.
 *
 * @package     Joomla.UnitTest
 * @subpackage  Crypt
 * @since       __DEPLOY_VERSION__
 */
#[TestDox('The crypt helpers')]
class CryptTest extends UnitTestCase
{
    /**
     * Pairs of strings and whether they must compare as equal.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function dataComparisons(): array
    {
        return [
            'identical'         => [true, 'a known value', 'a known value'],
            'both empty'        => [true, '', ''],
            'one character off' => [false, 'abc', 'abx'],
            'different length'  => [false, 'abc', 'abcd'],
            'prefix'            => [false, 'abcd', 'abc'],
            'case matters'      => [false, 'abc', 'ABC'],
        ];
    }

    /**
     * Tests the constant time comparison.
     *
     * @param   boolean  $expected  Whether the two must compare as equal
     * @param   string   $known     The known string
     * @param   string   $unknown   The string to compare against it
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('dataComparisons')]
    #[TestDox('compares two strings')]
    public function testTimingSafeCompare(bool $expected, string $known, string $unknown): void
    {
        $this->assertSame($expected, Crypt::timingSafeCompare($known, $unknown));
    }

    /**
     * Tests that the length is counted in bytes rather than characters.
     *
     * That is the whole point of the helper: it is used on binary strings, where a multibyte aware
     * strlen would give the wrong answer.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('counts length in bytes, not characters')]
    public function testSafeStrlenCountsBytes(): void
    {
        $this->assertSame(2, Crypt::safeStrlen("\xC3\xA9"), 'One two byte character is two bytes long');
        $this->assertSame(0, Crypt::safeStrlen(''));
        $this->assertSame(6, Crypt::safeStrlen('abcdef'));
        $this->assertSame(4, Crypt::safeStrlen("\x00\x01\x02\x03"));
    }

    /**
     * Tests the byte wise substring.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('takes a substring by bytes')]
    public function testSafeSubstr(): void
    {
        $this->assertSame('ab', Crypt::safeSubstr('abcdef', 0, 2));
        $this->assertSame('cd', Crypt::safeSubstr('abcdef', 2, 2));
        $this->assertSame('cdef', Crypt::safeSubstr('abcdef', 2), 'Without a length it runs to the end');
        $this->assertSame('ef', Crypt::safeSubstr('abcdef', -2), 'A negative start counts from the end');
    }

    /**
     * Tests that random bytes come back at the requested length.
     *
     * The method is inherited from the framework class, so this only guards that the inheritance is
     * intact rather than duplicating the framework's own tests.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('generates random bytes of the requested length')]
    public function testGenRandomBytes(): void
    {
        $this->assertSame(16, \strlen(Crypt::genRandomBytes()));
        $this->assertSame(8, \strlen(Crypt::genRandomBytes(8)));
        $this->assertNotSame(Crypt::genRandomBytes(), Crypt::genRandomBytes());
    }
}
