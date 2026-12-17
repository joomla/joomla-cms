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
use Joomla\CMS\Authentication\Password\ChainedHandler;
use Joomla\CMS\Authentication\Password\CheckIfRehashNeededHandlerInterface;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for ChainedHandler.
 *
 * The handler asks each of its members `$handler::isSupported()`, a static call made through an
 * instance variable. A generated test double answers null to that, which is falsy, so a mocked
 * handler would be skipped without the test noticing. Every double below is therefore a small
 * hand written class with a real static isSupported().
 *
 * @package     Joomla.UnitTest
 * @subpackage  Authentication
 * @since       __DEPLOY_VERSION__
 */
#[TestDox('The chained password handler')]
class ChainedHandlerTest extends UnitTestCase
{
    /**
     * Returns a handler which answers as it is told and counts how often it was asked.
     *
     * @param   boolean  $supported  What isSupported() answers
     * @param   boolean  $validates  What validatePassword() answers
     * @param   boolean  $rehash     What checkIfRehashNeeded() answers
     *
     * @return  object
     *
     * @since   __DEPLOY_VERSION__
     */
    private function createHandler(bool $supported, bool $validates, bool $rehash = false): object
    {
        return new class ($supported, $validates, $rehash) implements HandlerInterface, CheckIfRehashNeededHandlerInterface {
            public static bool $supported = true;

            public int $validateCalls = 0;

            public int $rehashCalls = 0;

            public function __construct(bool $supported, private bool $validates, private bool $rehash)
            {
                static::$supported = $supported;
            }

            public static function isSupported()
            {
                return static::$supported;
            }

            public function hashPassword($plaintext, array $options = [])
            {
                return 'hashed';
            }

            public function validatePassword($plaintext, $hashed)
            {
                $this->validateCalls++;

                return $this->validates;
            }

            public function checkIfRehashNeeded(string $hash): bool
            {
                $this->rehashCalls++;

                return $this->rehash;
            }
        };
    }

    /**
     * Returns a handler which does not implement the rehash interface.
     *
     * @return  object
     *
     * @since   __DEPLOY_VERSION__
     */
    private function createPlainHandler(): object
    {
        return new class () implements HandlerInterface {
            public static function isSupported()
            {
                return true;
            }

            public function hashPassword($plaintext, array $options = [])
            {
                return 'hashed';
            }

            public function validatePassword($plaintext, $hashed)
            {
                return false;
            }
        };
    }

    /**
     * Tests that the chained handler always reports itself as usable.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('always reports itself as usable')]
    public function testIsSupported(): void
    {
        $this->assertTrue(ChainedHandler::isSupported());
    }

    /**
     * Tests that the handler refuses to hash.
     *
     * It exists only to try a password against several algorithms, so there is no answer to the
     * question of which one it would hash with.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('refuses to hash a password')]
    public function testHashingIsRefused(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('The chained password handler cannot be used to hash a password');

        (new ChainedHandler())->hashPassword('a secret');
    }

    /**
     * Tests that an empty chain validates nothing.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('validates nothing when it holds no handlers')]
    public function testEmptyChainValidatesNothing(): void
    {
        $this->assertFalse((new ChainedHandler())->validatePassword('a secret', 'hashed'));
        $this->assertFalse((new ChainedHandler())->checkIfRehashNeeded('hashed'));
    }

    /**
     * Tests that the first handler which accepts the password ends the search.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('stops at the first handler which accepts the password')]
    public function testSearchStopsAtTheFirstMatch(): void
    {
        $accepting = $this->createHandler(true, true);
        $second    = $this->createHandler(true, true);

        $chain = new ChainedHandler();
        $chain->addHandler($accepting);
        $chain->addHandler($second);

        $this->assertTrue($chain->validatePassword('a secret', 'hashed'));
        $this->assertSame(1, $accepting->validateCalls);
        $this->assertSame(0, $second->validateCalls, 'The second handler must not be consulted');
    }

    /**
     * Tests that the search carries on past a handler which declines.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('carries on past a handler which declines')]
    public function testSearchContinuesPastADecliningHandler(): void
    {
        $declining = $this->createHandler(true, false);
        $accepting = $this->createHandler(true, true);

        $chain = new ChainedHandler();
        $chain->addHandler($declining);
        $chain->addHandler($accepting);

        $this->assertTrue($chain->validatePassword('a secret', 'hashed'));
        $this->assertSame(1, $declining->validateCalls);
        $this->assertSame(1, $accepting->validateCalls);
    }

    /**
     * Tests that every handler declining means the password is refused.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('refuses the password when every handler declines')]
    public function testPasswordIsRefusedWhenAllDecline(): void
    {
        $chain = new ChainedHandler();
        $chain->addHandler($this->createHandler(true, false));
        $chain->addHandler($this->createHandler(true, false));

        $this->assertFalse($chain->validatePassword('a secret', 'hashed'));
    }

    /**
     * Tests that a handler which is not usable on this build is skipped.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('skips a handler which is not usable on this build')]
    public function testUnsupportedHandlerIsSkipped(): void
    {
        $unsupported = $this->createHandler(false, true);

        $chain = new ChainedHandler();
        $chain->addHandler($unsupported);

        $this->assertFalse($chain->validatePassword('a secret', 'hashed'));
        $this->assertSame(0, $unsupported->validateCalls, 'An unusable handler must not be asked');
    }

    /**
     * Tests that a rehash is asked for as soon as one handler wants one.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('asks for a rehash as soon as one handler wants one')]
    public function testRehashIsAskedForOnTheFirstYes(): void
    {
        $wantsRehash = $this->createHandler(true, false, true);
        $second      = $this->createHandler(true, false, true);

        $chain = new ChainedHandler();
        $chain->addHandler($wantsRehash);
        $chain->addHandler($second);

        $this->assertTrue($chain->checkIfRehashNeeded('hashed'));
        $this->assertSame(1, $wantsRehash->rehashCalls);
        $this->assertSame(0, $second->rehashCalls);
    }

    /**
     * Tests that a handler which cannot answer the rehash question is passed over.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('passes over a handler which cannot answer the rehash question')]
    public function testHandlerWithoutTheRehashInterfaceIsPassedOver(): void
    {
        $chain = new ChainedHandler();
        $chain->addHandler($this->createPlainHandler());

        $this->assertFalse($chain->checkIfRehashNeeded('hashed'));
    }
}
