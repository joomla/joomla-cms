<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Authentication
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Authentication;

use Joomla\CMS\Authentication\Authentication;
use Joomla\CMS\Authentication\AuthenticationResponse;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for \Joomla\CMS\Authentication\AuthenticationResponse
 *
 * @package     Joomla.UnitTest
 * @subpackage  Authentication
 * @since       __DEPLOY_VERSION__
 */
#[TestDox('An authentication response')]
class AuthenticationResponseTest extends UnitTestCase
{
    /**
     * Tests that an authentication response starts out as a failure.
     *
     * This is the assertion which matters: a response which defaulted to success would let any
     * plugin which forgot to set a status authenticate a user.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('defaults to a failure')]
    public function testDefaultsToFailure(): void
    {
        $response = new AuthenticationResponse();

        $this->assertSame(Authentication::STATUS_FAILURE, $response->status);
        $this->assertNotSame(Authentication::STATUS_SUCCESS, $response->status);
    }
}
