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
use Joomla\CMS\Encrypt\AES\OpenSSL;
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
     * Keys of different lengths. A key of exactly 32 bytes is used as given, any other is hashed first.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function dataKeys(): array
    {
        return [
            'empty'                => [''],
            'a single byte'        => ['k'],
            'the block size'       => ['16-bytes-exactly'],
            'thirty-two bytes'     => [self::KEY],
            'longer than 32 bytes' => [str_repeat('x', 100)],
            'multibyte characters' => ['äöü-key'],
        ];
    }

    /**
     * Tests that a key of any length encrypts, and that only the same key decrypts.
     *
     * @param   string  $key  The key to encrypt with
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('dataKeys')]
    #[TestDox('round trips with a key of any length')]
    public function testRoundTripWithKeyOfAnyLength(string $key): void
    {
        $aes    = new Aes($key);
        $cipher = $aes->encryptString('hello world', false);

        $this->assertStringNotContainsString('hello world', $cipher);
        $this->assertSame('hello world', rtrim($aes->decryptString($cipher, false), "\0"));
        $this->assertNotSame(
            'hello world',
            rtrim((new Aes($key . 'z'))->decryptString($cipher, false), "\0"),
            'A different key must not decrypt the ciphertext'
        );
    }

    /**
     * Pairs of keys which the OpenSSL adapter must treat as the same key.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function dataEquivalentAdapterKeys(): array
    {
        return [
            'the block size is used as is'          => ['abcdefghijklmnop', 'abcdefghijklmnop'],
            'a longer key is cut to the block size' => ['abcdefghijklmnop-and-more', 'abcdefghijklmnop'],
            'a shorter key is padded with zeros'    => ['abc', 'abc' . str_repeat("\0", 13)],
        ];
    }

    /**
     * Tests that the adapter fits the key to the block size before using it.
     *
     * @param   string  $encryptKey  The key to encrypt with
     * @param   string  $decryptKey  The key which must decrypt the result
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('dataEquivalentAdapterKeys')]
    #[TestDox('fits the key to the block size in the OpenSSL adapter')]
    public function testAdapterFitsTheKeyToTheBlockSize(string $encryptKey, string $decryptKey): void
    {
        $adapter = new OpenSSL();
        $cipher  = $adapter->encrypt('hello world', $encryptKey);

        $this->assertStringNotContainsString('hello world', $cipher);
        $this->assertSame('hello world', $adapter->decrypt($cipher, $decryptKey));
    }

    /**
     * Modes and strengths, and the mode and strength which must be able to decrypt the result.
     *
     * The ecb mode is missing on purpose: OpenSSL reports an IV length of 0 for it, which
     * encryptString() passes to random_bytes(), so it cannot encrypt at all.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function dataEncryptionModes(): array
    {
        return [
            'cbc 128'                         => ['cbc', 128, 'cbc', 128],
            'cbc 192'                         => ['cbc', 192, 'cbc', 192],
            'cbc 256'                         => ['cbc', 256, 'cbc', 256],
            'the mode is not case sensitive'  => ['CBC', 128, 'cbc', 128],
            'an unknown mode falls to cbc'    => ['nonsense', 128, 'cbc', 128],
            'an unknown strength goes to 256' => ['cbc', 999, 'cbc', 256],
        ];
    }

    /**
     * Tests the round trip in each mode and strength, and which settings are interchangeable.
     *
     * Note that an unknown strength falls back to 256 rather than to the 128 the documentation
     * recommends, which is the opposite of what the fallback for the mode does.
     *
     * @param   string   $mode             The mode to encrypt with
     * @param   integer  $strength         The key strength to encrypt with
     * @param   string   $decryptMode      The mode which must decrypt the result
     * @param   integer  $decryptStrength  The key strength which must decrypt the result
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('dataEncryptionModes')]
    #[TestDox('round trips in each mode and strength')]
    public function testEncryptionModes(string $mode, int $strength, string $decryptMode, int $decryptStrength): void
    {
        $aes    = new Aes(self::KEY, $strength, $mode);
        $cipher = $aes->encryptString('hello world', false);

        $this->assertStringNotContainsString('hello world', $cipher);
        $this->assertSame('hello world', rtrim($aes->decryptString($cipher, false), "\0"));
        $this->assertSame(
            'hello world',
            rtrim((new Aes(self::KEY, $decryptStrength, $decryptMode))->decryptString($cipher, false), "\0")
        );
    }

    /**
     * Tests that the strength selects a different cipher, so the settings are not interchangeable.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('uses a different cipher for each strength')]
    public function testStrengthSelectsTheCipher(): void
    {
        $cipher = (new Aes(self::KEY, 256))->encryptString('hello world');

        $this->assertNotSame('hello world', rtrim((new Aes(self::KEY, 128))->decryptString($cipher), "\0"));
    }
}
