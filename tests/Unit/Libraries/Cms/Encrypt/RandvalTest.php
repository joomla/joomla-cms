<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Encrypt
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Encrypt;

use Joomla\CMS\Encrypt\Randval;
use Joomla\CMS\Encrypt\RandValInterface;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for Randval.
 *
 * Only the shape of the output is asserted. There are deliberately no entropy or distribution
 * assertions: over a handful of bytes those are statistically certain to fail sooner or later, and
 * the randomness comes from random_bytes() rather than from this class.
 *
 * @package     Joomla.UnitTest
 * @subpackage  Encrypt
 * @since       __DEPLOY_VERSION__
 */
#[TestDox('The random value generator')]
class RandvalTest extends UnitTestCase
{
    /**
     * Lengths to ask for.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function dataLengths(): array
    {
        return [
            'one byte'         => [1],
            'eight bytes'      => [8],
            'the default'      => [32],
            'sixty four bytes' => [64],
        ];
    }

    /**
     * Tests that the requested number of bytes comes back.
     *
     * @param   integer  $length  The number of bytes to ask for
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('dataLengths')]
    #[TestDox('returns the number of bytes it was asked for')]
    public function testRequestedLengthIsReturned(int $length): void
    {
        $this->assertSame($length, \strlen((new Randval())->generate($length)));
    }

    /**
     * Tests the default length.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('returns thirty two bytes by default')]
    public function testDefaultLength(): void
    {
        $this->assertSame(32, \strlen((new Randval())->generate()));
    }

    /**
     * Tests that two values differ.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('returns a different value every time')]
    public function testValuesDiffer(): void
    {
        $randval = new Randval();

        $this->assertNotSame($randval->generate(), $randval->generate());
    }

    /**
     * Tests that the class satisfies the interface the rest of the CMS depends on.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('satisfies the random value interface')]
    public function testInterfaceIsSatisfied(): void
    {
        $this->assertInstanceOf(RandValInterface::class, new Randval());
    }
}
