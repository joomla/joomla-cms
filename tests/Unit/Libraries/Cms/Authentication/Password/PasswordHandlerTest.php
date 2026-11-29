<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Authentication
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Authentication\Password;

use Joomla\Authentication\Password\HandlerInterface;
use Joomla\CMS\Authentication\Password\Argon2idHandler;
use Joomla\CMS\Authentication\Password\Argon2iHandler;
use Joomla\CMS\Authentication\Password\BCryptHandler;
use Joomla\CMS\Authentication\Password\CheckIfRehashNeededHandlerInterface;
use Joomla\CMS\Authentication\Password\MD5Handler;
use Joomla\CMS\Authentication\Password\PHPassHandler;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for the password handlers.
 *
 * The four handlers which wrap a PHP password algorithm are thin subclasses of the framework
 * classes and add only checkIfRehashNeeded(), so that is what is covered here. The hashing itself
 * belongs to the framework package and is not duplicated.
 *
 * @package     Joomla.UnitTest
 * @subpackage  Authentication
 * @since       __DEPLOY_VERSION__
 */
#[TestDox('The password handlers')]
class PasswordHandlerTest extends UnitTestCase
{
    /**
     * The handlers which every supported PHP build provides.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function dataAlwaysAvailableHandlers(): array
    {
        return [
            'bcrypt' => [BCryptHandler::class],
            'md5'    => [MD5Handler::class],
        ];
    }

    /**
     * Tests that the handlers satisfy the interfaces the user model depends on.
     *
     * @param   string  $class  The handler class
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('dataAlwaysAvailableHandlers')]
    #[TestDox('satisfies the handler interfaces')]
    public function testInterfacesAreSatisfied(string $class): void
    {
        $handler = new $class();

        $this->assertInstanceOf(HandlerInterface::class, $handler);
        $this->assertInstanceOf(CheckIfRehashNeededHandlerInterface::class, $handler);
        $this->assertTrue($class::isSupported());
    }

    /**
     * Tests that a bcrypt hash made with the current defaults does not need rehashing.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('does not ask for a rehash of a current bcrypt hash')]
    public function testCurrentBcryptHashNeedsNoRehash(): void
    {
        $handler = new BCryptHandler();

        $this->assertFalse($handler->checkIfRehashNeeded($handler->hashPassword('a secret')));
    }

    /**
     * Tests that a bcrypt hash made with a weaker cost is flagged for rehashing.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('asks for a rehash of a bcrypt hash made with a weaker cost')]
    public function testWeakBcryptHashNeedsRehash(): void
    {
        $weak = password_hash('a secret', PASSWORD_BCRYPT, ['cost' => 5]);

        $this->assertTrue((new BCryptHandler())->checkIfRehashNeeded($weak));
    }

    /**
     * Tests that a hash made by another algorithm is flagged for rehashing.
     *
     * This is the case which matters in production, because it is what migrates a site off an old
     * algorithm as its users log in.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('asks for a rehash of a hash from another algorithm')]
    public function testForeignHashNeedsRehash(): void
    {
        if (!\defined('PASSWORD_ARGON2I')) {
            $this->markTestSkipped('PASSWORD_ARGON2I is not available on this PHP build.');
        }

        $bcryptHash = password_hash('a secret', PASSWORD_BCRYPT);

        $this->assertTrue((new Argon2iHandler())->checkIfRehashNeeded($bcryptHash));
    }

    /**
     * Tests the argon2i handler against a hash of its own algorithm.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('does not ask for a rehash of a current argon2i hash')]
    public function testCurrentArgon2iHashNeedsNoRehash(): void
    {
        if (!\defined('PASSWORD_ARGON2I')) {
            $this->markTestSkipped('PASSWORD_ARGON2I is not available on this PHP build.');
        }

        $handler = new Argon2iHandler();

        $this->assertTrue($handler::isSupported());
        $this->assertFalse($handler->checkIfRehashNeeded(password_hash('a secret', PASSWORD_ARGON2I)));
    }

    /**
     * Tests the argon2id handler against a hash of its own algorithm.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('does not ask for a rehash of a current argon2id hash')]
    public function testCurrentArgon2idHashNeedsNoRehash(): void
    {
        if (!\defined('PASSWORD_ARGON2ID')) {
            $this->markTestSkipped('PASSWORD_ARGON2ID is not available on this PHP build.');
        }

        $handler = new Argon2idHandler();

        $this->assertTrue($handler::isSupported());
        $this->assertFalse($handler->checkIfRehashNeeded(password_hash('a secret', PASSWORD_ARGON2ID)));
    }

    /**
     * Tests that the md5 handler always asks for a rehash.
     *
     * The algorithm is unfit for passwords, so every hash it recognises is one which ought to be
     * replaced the moment the user logs in.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('always asks for a rehash of an md5 hash')]
    public function testMd5AlwaysNeedsRehash(): void
    {
        $handler = new MD5Handler();

        $this->assertTrue($handler->checkIfRehashNeeded($handler->hashPassword('a secret')));
        $this->assertTrue($handler->checkIfRehashNeeded('anything at all'));
    }

    /**
     * Tests the shape of an md5 hash and that it validates.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('produces a salted md5 hash which validates')]
    public function testMd5HashRoundTrips(): void
    {
        $handler = new MD5Handler();
        $hashed  = $handler->hashPassword('a secret');

        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}:[0-9a-zA-Z]{32}$/', $hashed);
        $this->assertTrue($handler->validatePassword('a secret', $hashed));
        $this->assertFalse($handler->validatePassword('the wrong secret', $hashed));
    }

    /**
     * The legacy shapes an md5 hash can have on a site old enough to still hold them.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function dataLegacyMd5Hashes(): array
    {
        return [
            'salted'                => [md5('a secret' . 'somesalt') . ':somesalt'],
            'unsalted, no colon'    => [md5('a secret')],
            'empty salt with colon' => [md5('a secret') . ':'],
        ];
    }

    /**
     * Tests that every legacy md5 shape still validates.
     *
     * @param   string  $hashed  The stored hash
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('dataLegacyMd5Hashes')]
    #[TestDox('validates a legacy md5 hash')]
    public function testLegacyMd5ShapesValidate(string $hashed): void
    {
        $this->assertTrue((new MD5Handler())->validatePassword('a secret', $hashed));
    }

    /**
     * Tests the phpass handler.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('round trips a phpass hash and always asks for a rehash')]
    public function testPhpassRoundTrips(): void
    {
        if (!PHPassHandler::isSupported()) {
            $this->markTestSkipped('The bundled phpass library is not available.');
        }

        $handler = new PHPassHandler();

        // Hashing at the configured cost is slow, so one hash is reused for every assertion
        $hashed = $handler->hashPassword('a secret');

        $this->assertTrue($handler->validatePassword('a secret', $hashed));
        $this->assertFalse($handler->validatePassword('the wrong secret', $hashed));
        $this->assertTrue($handler->checkIfRehashNeeded($hashed));
    }
}
