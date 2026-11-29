<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Encrypt
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Encrypt;

use Joomla\CMS\Encrypt\Aes;
use Joomla\CMS\Encrypt\Aes\Mcrypt;
use Joomla\CMS\Encrypt\Aes\OpenSSL;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for Aes and its OpenSSL adapter.
 *
 * The initialisation vector is random, so no ciphertext is ever asserted against a fixed value.
 * What is asserted is that a value survives the round trip, that two encryptions of the same
 * plaintext differ, and how the key and mode are normalised.
 *
 * @package     Joomla.UnitTest
 * @subpackage  Encrypt
 * @since       __DEPLOY_VERSION__
 */
#[TestDox('AES encryption')]
class AesTest extends UnitTestCase
{
    /**
     * A key of exactly the block size, which is used verbatim rather than being stretched.
     *
     * @var    string
     * @since  __DEPLOY_VERSION__
     */
    private const KEY = 'a-32-byte-key-exactly-32-bytes!!';

    /**
     * Tests that the OpenSSL adapter reports itself as usable.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('is supported through OpenSSL')]
    public function testIsSupported(): void
    {
        $this->assertTrue(Aes::isSupported());
    }

    /**
     * Tests that a string survives being encrypted and decrypted.
     *
     * The plaintext is zero padded to the block size, so the padding has to be trimmed back off.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('round trips a string')]
    public function testRoundTrip(): void
    {
        $aes = new Aes(self::KEY);

        foreach (['hello world', 'a', str_repeat('x', 100), 'äöü ß', '{"json":true}'] as $plain) {
            $this->assertSame($plain, rtrim($aes->decryptString($aes->encryptString($plain)), "\0"));
        }
    }

    /**
     * Tests that encrypting the same plaintext twice gives two different ciphertexts.
     *
     * A fresh initialisation vector is generated for every call, so an equal ciphertext would mean
     * the vector had stopped being random.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('produces a different ciphertext every time')]
    public function testCiphertextIsNotDeterministic(): void
    {
        $aes = new Aes(self::KEY);

        $first  = $aes->encryptString('hello world');
        $second = $aes->encryptString('hello world');

        $this->assertNotSame($first, $second);
        $this->assertSame('hello world', rtrim($aes->decryptString($first), "\0"));
        $this->assertSame('hello world', rtrim($aes->decryptString($second), "\0"));
    }

    /**
     * Tests that the encrypted value is base64 by default and raw when that is asked for.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('encodes to base64 unless raw output is asked for')]
    public function testBase64IsTheDefault(): void
    {
        $aes = new Aes(self::KEY);

        $this->assertNotFalse(base64_decode($aes->encryptString('hello world'), true));

        // The raw form carries the initialisation vector in front of at least one block
        $this->assertGreaterThanOrEqual(16, \strlen($aes->encryptString('hello world', false)));
    }

    /**
     * Tests that a plaintext ending in a null byte cannot be recovered exactly.
     *
     * The padding is zero bytes and there is no length header, so trailing nulls in the plaintext
     * are indistinguishable from padding. This is a documented limitation of the format.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('cannot round trip a plaintext which ends in a null byte')]
    public function testTrailingNullBytesAreLost(): void
    {
        $aes = new Aes(self::KEY);

        $this->assertSame('abc', rtrim($aes->decryptString($aes->encryptString("abc\0")), "\0"));
    }

    /**
     * Key sizes and what resizeKey() makes of them.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function dataResizeKey(): array
    {
        return [
            'exact length is kept'   => ['abcd', 'abcd', 4],
            'longer is truncated'    => ['abcd', 'abcdefgh', 4],
            'shorter is zero padded' => ["abc\0\0", 'abc', 5],
            'empty is null'          => [null, '', 4],
            'null is null'           => [null, null, 4],
        ];
    }

    /**
     * Tests the key resizing.
     *
     * @param   string|null  $expected  The expected key
     * @param   string|null  $key       The key to resize
     * @param   integer      $size      The size to resize it to
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('dataResizeKey')]
    #[TestDox('resizes a key to the block size')]
    public function testResizeKey(?string $expected, ?string $key, int $size): void
    {
        $adapter = new OpenSSL();
        $method  = new \ReflectionMethod($adapter, 'resizeKey');

        $this->assertSame($expected, $method->invoke($adapter, $key, $size));
    }

    /**
     * Modes and strengths, and the OpenSSL method they select.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function dataEncryptionModes(): array
    {
        return [
            'cbc 128'                      => ['aes-128-cbc', 'cbc', 128],
            'ecb 256'                      => ['aes-256-ecb', 'ecb', 256],
            'an unknown mode falls to cbc' => ['aes-128-cbc', 'nonsense', 128],
            'an unknown strength goes 256' => ['aes-256-cbc', 'cbc', 999],
        ];
    }

    /**
     * Tests which OpenSSL method a mode and strength select.
     *
     * Note that an unknown strength falls back to 256 rather than to the 128 the documentation
     * recommends, which is the opposite of what the fallback for the mode does.
     *
     * @param   string   $expected  The OpenSSL method which must be selected
     * @param   string   $mode      The mode to ask for
     * @param   integer  $strength  The key strength to ask for
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('dataEncryptionModes')]
    #[TestDox('selects the OpenSSL method from the mode and strength')]
    public function testEncryptionMode(string $expected, string $mode, int $strength): void
    {
        $adapter = new OpenSSL();
        $adapter->setEncryptionMode($mode, $strength);

        $this->assertSame($expected, (new \ReflectionProperty($adapter, 'method'))->getValue($adapter));
    }

    /**
     * Tests the block size.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('works in blocks of sixteen bytes')]
    public function testBlockSize(): void
    {
        $this->assertSame(16, (new OpenSSL())->getBlockSize());
    }

    /**
     * Tests that the mcrypt adapter cannot be built at all any more.
     *
     * Its $cipherType property defaults to the MCRYPT_RIJNDAEL_128 constant, which the mcrypt
     * extension defined and which no longer exists since the extension was removed from PHP in
     * 7.2. Instantiating the class is therefore a fatal error rather than something which reports
     * itself as unsupported, so nothing may reference the adapter, not even to ask.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     *
     * @todo    The mcrypt adapter is dead code and should be removed.
     */
    #[TestDox('cannot be built through the removed mcrypt extension (known defect)')]
    public function testMcryptCannotBeBuilt(): void
    {
        $this->assertFalse(\defined('MCRYPT_RIJNDAEL_128'), 'The mcrypt extension is gone from supported PHP versions');

        $this->expectException(\Error::class);
        $this->expectExceptionMessage('MCRYPT_RIJNDAEL_128');

        new Mcrypt();
    }
}
