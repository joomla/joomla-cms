<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Log
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Log\Logger;

use Joomla\CMS\Log\Log;
use Joomla\CMS\Log\LogEntry;
use Joomla\CMS\Log\Logger\EchoLogger;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for EchoLogger.
 *
 * Note that Logger::__construct() takes its options array by reference, so the options must always
 * be held in a variable rather than passed as a literal.
 *
 * @package     Joomla.UnitTest
 * @subpackage  Log
 * @since       __DEPLOY_VERSION__
 */
#[TestDox('The echo logger')]
class EchoLoggerTest extends UnitTestCase
{
    /**
     * The priorities and the labels the logger writes for them.
     *
     * These come from the base Logger and are the long names, unlike the abbreviations the syslog
     * logger uses.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function dataPriorities(): array
    {
        return [
            'emergency' => ['EMERGENCY', Log::EMERGENCY],
            'alert'     => ['ALERT', Log::ALERT],
            'critical'  => ['CRITICAL', Log::CRITICAL],
            'error'     => ['ERROR', Log::ERROR],
            'warning'   => ['WARNING', Log::WARNING],
            'notice'    => ['NOTICE', Log::NOTICE],
            'info'      => ['INFO', Log::INFO],
            'debug'     => ['DEBUG', Log::DEBUG],
        ];
    }

    /**
     * Tests that each priority is written with its label.
     *
     * @param   string   $label     The label the logger must write
     * @param   integer  $priority  The priority of the entry
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('dataPriorities')]
    #[TestDox('writes the label of the priority')]
    public function testPriorityLabelIsWritten(string $label, int $priority): void
    {
        $options = [];
        $logger  = new EchoLogger($options);

        $this->expectOutputString($label . ": a message\n");

        $logger->addEntry(new LogEntry('a message', $priority));
    }

    /**
     * The options, the entries handed to the logger and the output it must write for them.
     *
     * Each entry is given as the message, the priority and the category.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function dataEntries(): array
    {
        return [
            'category in brackets' => [
                [],
                [['a message', Log::WARNING, 'system']],
                "WARNING: a message [system]\n",
            ],
            'custom line separator' => [
                ['line_separator' => '<br>'],
                [['a message', Log::INFO, '']],
                'INFO: a message<br>',
            ],
            'one line per entry' => [
                [],
                [['first', Log::WARNING, 'a'], ['second', Log::ERROR, '']],
                "WARNING: first [a]\nERROR: second\n",
            ],
        ];
    }

    /**
     * Tests that the category is written in brackets after the message, that the line separator
     * can be replaced and that several entries are written one after the other.
     *
     * @param   array   $options   The options for the logger
     * @param   array   $entries   The message, priority and category of each entry
     * @param   string  $expected  The output the logger must write
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('dataEntries')]
    #[TestDox('writes the category in brackets and ends each entry with the line separator')]
    public function testEntriesAreWritten(array $options, array $entries, string $expected): void
    {
        $logger = new EchoLogger($options);

        $this->expectOutputString($expected);

        foreach ($entries as [$message, $priority, $category]) {
            $logger->addEntry(new LogEntry($message, $priority, $category));
        }
    }
}
