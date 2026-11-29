<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Encrypt
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Encrypt;

use Joomla\CMS\Encrypt\Base32;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for Base32.
 *
 * The expected values below were produced by running this implementation, not copied from RFC 4648.
 * It emits no padding, so where the RFC test vectors read "MY======" this class returns "MY".
 *
 * @package     Joomla.UnitTest
 * @subpackage  Encrypt
 * @since       __DEPLOY_VERSION__
 */
#[TestDox('Base32')]
class Base32Test extends UnitTestCase
{
    /**
     * The RFC 4648 sample strings and what this implementation makes of them.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function dataVectors(): array
    {
        return [
            'f'      => ['MY', 'f'],
            'ab'     => ['MFRA', 'ab'],
            'foo'    => ['MZXW6', 'foo'],
            'foob'   => ['MZXW6YQ', 'foob'],
            'fooba'  => ['MZXW6YTB', 'fooba'],
            'foobar' => ['MZXW6YTBOI', 'foobar'],
        ];
    }

    /**
     * Tests the encoding against the sample strings.
     *
     * @param   string  $expected  The expected encoding
     * @param   string  $plain     The string to encode
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('dataVectors')]
    #[TestDox('encodes without padding')]
    public function testEncode(string $expected, string $plain): void
    {
        $this->assertSame($expected, (new Base32())->encode($plain));
    }

    /**
     * Tests the decoding against the sample strings.
     *
     * @param   string  $encoded  The encoded string
     * @param   string  $expected  The string it must decode back to
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('dataVectors')]
    #[TestDox('decodes back to the original')]
    public function testDecode(string $encoded, string $expected): void
    {
        $this->assertSame($expected, (new Base32())->decode($encoded));
    }

    /**
     * Tests that anything encoded can be decoded again.
     *
     * This is the assertion which survives a change of alphabet or padding, so it is the one worth
     * keeping if the vectors above ever have to be regenerated.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('round trips whatever it is given')]
    public function testRoundTrip(): void
    {
        $base32 = new Base32();

        foreach (['a', 'ascii text', "\x00\x01\xfe\xff", 'äöü', str_repeat('x', 100)] as $plain) {
            $this->assertSame($plain, $base32->decode($base32->encode($plain)));
        }
    }

    /**
     * Tests that the decoding is not case sensitive.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('decodes lower case as well as upper case')]
    public function testDecodingIsCaseInsensitive(): void
    {
        $base32 = new Base32();

        $this->assertSame('foobar', $base32->decode(strtolower($base32->encode('foobar'))));
    }

    /**
     * Tests that an empty string cannot be encoded.
     *
     * The conversion runs through a bit string, and an empty input produces an empty bit string
     * which the converter refuses. This pins the current behaviour rather than endorsing it.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     *
     * @todo    Encoding an empty string should return an empty string rather than throwing.
     */
    #[TestDox('refuses to encode an empty string (known defect)')]
    public function testEmptyStringCannotBeEncoded(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage("Only 0's and 1's are permitted");

        (new Base32())->encode('');
    }

    /**
     * Tests that a string outside the alphabet is refused.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('refuses a string outside its alphabet')]
    public function testInvalidCharactersAreRefused(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Must match character set');

        (new Base32())->decode('!!!');
    }

    /**
     * Tests that a string of the wrong length is refused.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('refuses an encoding of the wrong length')]
    public function testTruncatedInputIsRefused(): void
    {
        $this->expectException(\Exception::class);

        (new Base32())->decode('A');
    }
}
