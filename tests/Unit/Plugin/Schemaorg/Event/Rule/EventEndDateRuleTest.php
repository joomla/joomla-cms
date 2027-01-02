<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Extension
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Plugin\Schemaorg\Event\Rule;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use Joomla\Plugin\Schemaorg\Event\Rule\EventEndDateRule;
use Joomla\Registry\Registry;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Test validation of the optional Event end date.
 *
 * @since  __DEPLOY_VERSION__
 */
class EventEndDateRuleTest extends UnitTestCase
{
    #[DataProvider('endDateCases')]
    public function testValidatesEndDate(?string $date, string $time, string $start, bool $valid): void
    {
        $app  = $this->createStub(CMSApplicationInterface::class);
        $user = $this->createStub(User::class);
        $user->method('getParam')->willReturn('Atlantic/Canary');
        $app->method('get')->willReturn('Atlantic/Canary');
        $app->method('getIdentity')->willReturn($user);

        $previousApplication  = Factory::$application;
        Factory::$application = $app;

        try {
            $input = new Registry(['endTime' => $time, 'startDate' => $start]);
            $field = new \SimpleXMLElement('<field name="endDate" />');

            $this->assertSame($valid, (new EventEndDateRule())->test($field, $date, null, $input));
        } finally {
            Factory::$application = $previousApplication;
        }
    }

    public static function endDateCases(): array
    {
        return [
            'optional empty end'    => [null, '', '', true],
            'time without a date'   => ['', '21:30', '', false],
            'invalid calendar date' => ['2027-02-29', '', '', false],
            'before start'          => ['2027-07-09', '', '2027-07-09 23:00:00', false],
            'same local day'        => ['2027-07-10', '', '2027-07-09 23:00:00', true],
            'before spring jump'    => ['2027-03-28', '00:30', '2027-03-28 00:00:00', true],
            'skipped spring hour'   => ['2027-03-28', '01:30', '2027-03-28 00:00:00', false],
            'after spring jump'     => ['2027-03-28', '02:30', '2027-03-28 00:00:00', true],
            'fall transition'       => ['2027-10-31', '02:30', '2027-10-30 23:00:00', true],
        ];
    }
}
