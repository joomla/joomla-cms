<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Log
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Log;

use Joomla\CMS\Log\LogEntry;
use Joomla\CMS\Log\Logger;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for the abstract Logger.
 *
 * The class is abstract, so it is exercised through a small anonymous subclass which records the
 * entries it is given.
 *
 * @package     Joomla.UnitTest
 * @subpackage  Log
 * @since       __DEPLOY_VERSION__
 */
#[TestDox('The abstract logger')]
class LoggerTest extends UnitTestCase
{
    /**
     * Returns a logger which records what it is given, built with the options handed in.
     *
     * @param   array  $options  The options array, taken by reference by the constructor
     *
     * @return  Logger
     *
     * @since   __DEPLOY_VERSION__
     */
    private function createLogger(array &$options): Logger
    {
        return new class ($options) extends Logger {
            /**
             * @var  LogEntry[]
             */
            public array $entries = [];

            public function addEntry(LogEntry $entry)
            {
                $this->entries[] = $entry;
            }

            public function readOptions(): array
            {
                return $this->options;
            }
        };
    }

    /**
     * Tests that the options array is held by reference rather than copied.
     *
     * This is the trap the whole package shares: the constructor signature is
     * `__construct(array &$options)`, so an options array cannot be passed as a literal, and a
     * subclass which fills in its defaults writes them back into the caller's array.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('holds the options by reference')]
    public function testOptionsAreHeldByReference(): void
    {
        $options = ['group' => 'first'];
        $logger  = $this->createLogger($options);

        $this->assertSame(['group' => 'first'], $logger->readOptions());

        // Changing the caller's array must be visible inside the logger
        $options['group'] = 'second';

        $this->assertSame(['group' => 'second'], $logger->readOptions());
    }
}
