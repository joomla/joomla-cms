<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Log
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Log\Logger;

use Joomla\CMS\Log\Logger\SyslogLogger;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for SyslogLogger.
 *
 * addEntry() really does write to the syslog of the machine running the tests, so it is never
 * called here. What is worth guarding is the way the constructor normalises its options.
 *
 * Two options are deliberately never set. `sys_facility` reaches an `IS_WIN` constant which the
 * unit bootstrap does not define, so a test which sets it dies with an undefined constant error.
 * `sys_use_stderr` turns on LOG_PERROR, which would write the entries into the test output.
 *
 * @package     Joomla.UnitTest
 * @subpackage  Log
 * @since       __DEPLOY_VERSION__
 */
#[TestDox('The syslog logger')]
class SyslogLoggerTest extends UnitTestCase
{
    /**
     * Tests the identity and process id options the constructor fills in.
     *
     * The options array is held by reference, so the normalised values can be read straight back
     * off the array which was handed to the constructor.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('fills in the identity and process id options')]
    public function testDefaultOptionsAreFilledIn(): void
    {
        $options = [];
        $logger  = new SyslogLogger($options);

        $this->assertSame('Joomla Platform', $options['sys_ident']);
        $this->assertTrue($options['sys_add_pid']);
        $this->assertFalse($options['sys_use_stderr']);

        // Close the syslog connection deterministically rather than at the end of the test run
        unset($logger);
    }

    /**
     * Tests that the options which were given are kept, and cast to a boolean where that applies.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('keeps the options it was given and casts the flags')]
    public function testGivenOptionsAreKept(): void
    {
        $options = ['sys_ident' => 'My Application', 'sys_add_pid' => '0'];
        $logger  = new SyslogLogger($options);

        $this->assertSame('My Application', $options['sys_ident']);
        $this->assertFalse($options['sys_add_pid']);

        unset($logger);
    }
}
