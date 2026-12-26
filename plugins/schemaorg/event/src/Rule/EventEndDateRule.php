<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  Schemaorg.event
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Plugin\Schemaorg\Event\Rule;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Form\FormRule;
use Joomla\Registry\Registry;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Validates the optional Event end date and time together.
 *
 * @since  __DEPLOY_VERSION__
 */
class EventEndDateRule extends FormRule
{
    /**
     * Checks calendar ordering and rejects local times that do not exist.
     */
    public function test(\SimpleXMLElement $element, $value, $group = null, ?Registry $input = null, ?Form $form = null)
    {
        $time = (string) $input?->get('endTime', '');

        if ($value === null || $value === '') {
            return $time === '';
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        if (!$date || $date->format('Y-m-d') !== $value) {
            return false;
        }

        $app      = Factory::getApplication();
        $siteZone = $app->get('offset', 'UTC');
        $start    = (string) $input?->get('startDate', '');

        if ($start !== '') {
            // The start calendar's user_utc filter converted the editor's calendar date to UTC.
            $editorZone = $app->getIdentity()->getParam('timezone', $siteZone) ?: $siteZone;
            $localStart = (new \DateTimeImmutable($start, new \DateTimeZone('UTC')))
                ->setTimezone(new \DateTimeZone($editorZone))
                ->format('Y-m-d');

            if ($value < $localStart) {
                return false;
            }
        }

        if ($time === '') {
            return true;
        }

        if (\strlen($time) === 5) {
            $time .= ':00';
        }

        $localEnd = $value . ' ' . $time;
        $end      = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $localEnd, new \DateTimeZone($siteZone));

        // PHP rolls a skipped hour forward during a spring DST transition. Do not silently change it.
        return $end && $end->format('Y-m-d H:i:s') === $localEnd;
    }
}
