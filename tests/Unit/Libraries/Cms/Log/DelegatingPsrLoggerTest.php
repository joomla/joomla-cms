<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Log
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Log;

use Joomla\CMS\Log\DelegatingPsrLogger;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Log\LogEntry;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for DelegatingPsrLogger
 *
 * @since  __DEPLOY_VERSION__
 */
class DelegatingPsrLoggerTest extends UnitTestCase
{
    /**
     * Resets the Log singleton changed by the tests
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function tearDown(): void
    {
        Log::setInstance(null);

        parent::tearDown();
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('passes messages to the wrapped Log instance, not to the current singleton')]
    public function testMessagesGoToTheWrappedInstance(): void
    {
        $wrappedEntries   = [];
        $singletonEntries = [];

        $wrapped = $this->createLog($wrappedEntries);
        Log::setInstance($this->createLog($singletonEntries));

        (new DelegatingPsrLogger($wrapped))->error('Something failed', ['category' => 'test']);

        $this->assertCount(1, $wrappedEntries);
        $this->assertSame('Something failed', $wrappedEntries[0]->message);
        $this->assertSame(Log::ERROR, $wrappedEntries[0]->priority);
        $this->assertSame('test', $wrappedEntries[0]->category);
        $this->assertSame([], $singletonEntries);
    }

    /**
     * Creates a Log instance with a callback logger which collects all entries
     *
     * @param   array  $entries  Receives the logged entries
     *
     * @return  Log
     *
     * @since   __DEPLOY_VERSION__
     */
    private function createLog(array &$entries): Log
    {
        $log = new class () extends Log {
            public function __construct()
            {
                parent::__construct();
            }

            public function addCallbackLogger(callable $callback): void
            {
                $this->addLoggerInternal(['logger' => 'callback', 'callback' => $callback]);
            }
        };

        $log->addCallbackLogger(function (LogEntry $entry) use (&$entries) {
            $entries[] = $entry;
        });

        return $log;
    }
}
