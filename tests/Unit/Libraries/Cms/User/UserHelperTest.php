<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  User
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\User;

use Joomla\CMS\User\UserHelper;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for \Joomla\CMS\User\UserHelper
 *
 * @package     Joomla.UnitTest
 * @subpackage  User
 * @since       __DEPLOY_VERSION__
 */
class UserHelperTest extends UnitTestCase
{
    /**
     * Guests share userid 0, so destroying sessions for a non-positive
     * user id must be a no-op instead of wiping every guest session.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('destroyUserSessions() does nothing for the guest user id')]
    public function testDestroyUserSessionsForGuest()
    {
        $this->assertFalse(UserHelper::destroyUserSessions(0));
        $this->assertFalse(UserHelper::destroyUserSessions(0, false, 0));
        $this->assertFalse(UserHelper::destroyUserSessions(-1));
    }
}
