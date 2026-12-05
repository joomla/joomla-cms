<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  Schemaorg.event
 *
 * @copyright   (C) 2023 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Plugin\Schemaorg\Event\Extension;

use Joomla\CMS\Event\Plugin\System\Schemaorg\BeforeCompileHeadEvent;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Schemaorg\SchemaorgPluginTrait;
use Joomla\CMS\Schemaorg\SchemaorgPrepareDateTrait;
use Joomla\CMS\Schemaorg\SchemaorgPrepareImageTrait;
use Joomla\Event\Priority;
use Joomla\Event\SubscriberInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Schemaorg Plugin
 *
 * @since  5.0.0
 */
final class Event extends CMSPlugin implements SubscriberInterface
{
    use SchemaorgPluginTrait;
    use SchemaorgPrepareDateTrait;
    use SchemaorgPrepareImageTrait;

    /**
     * Load the language file on instantiation.
     *
     * @var    boolean
     * @since  5.0.0
     */
    protected $autoloadLanguage = true;

    /**
     * The name of the schema form
     *
     * @var   string
     * @since 5.0.0
     */
    protected $pluginName = 'Event';

    /**
     * Returns an array of events this subscriber will listen to.
     *
     * @return  array
     *
     * @since   5.0.0
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onSchemaPrepareForm'       => 'onSchemaPrepareForm',
            'onSchemaBeforeCompileHead' => ['onSchemaBeforeCompileHead', Priority::BELOW_NORMAL],
        ];
    }

    /**
     * Cleanup all Event types
     *
     * @param   BeforeCompileHeadEvent  $event  The given event
     *
     * @return  void
     *
     * @since   5.0.0
     */
    public function onSchemaBeforeCompileHead(BeforeCompileHeadEvent $event): void
    {
        $schema = $event->getSchema();

        $graph = $schema->get('@graph');

        foreach ($graph as &$entry) {
            if (!isset($entry['@type']) || $entry['@type'] !== 'Event') {
                continue;
            }

            if (!empty($entry['startDate'])) {
                $entry['startDate'] = $this->prepareDate($entry['startDate']);
            }

            $endTime = $entry['endTime'] ?? '';
            unset($entry['endTime']);

            if (!empty($entry['endDate'])) {
                $entry['endDate'] = $this->prepareEndDate($entry['endDate'], $endTime);
            }

            foreach (['offers', 'performer'] as $property) {
                if (isset($entry[$property]) && \is_array($entry[$property])) {
                    $entry[$property] = $this->prepareRepeatingProperty($property, $entry[$property]);
                }
            }

            // Preserve generic values unless the editor set the dedicated field.
            if (!empty($entry['genericField']) && \is_array($entry['genericField'])) {
                $dedicated             = array_filter(array_intersect_key($entry, array_flip(['endDate', 'eventStatus', 'offers', 'performer'])));
                $entry['genericField'] = array_filter(
                    $entry['genericField'],
                    static fn ($field) => !isset($dedicated[$field['genericTitle'] ?? ''])
                );
            }

            if (!empty($entry['image'])) {
                $entry['image'] = $this->prepareImage($entry['image']);
            }
        }

        $schema->set('@graph', $graph);
    }

    /**
     * Preserve date-only values and publish a time with the site's UTC offset when entered.
     */
    private function prepareEndDate(string $date, string $time): string
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)) {
            return '';
        }

        $calendarDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        if (!$calendarDate || $calendarDate->format('Y-m-d') !== $date) {
            return '';
        }

        if (preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/D', $time)) {
            $timezone = new \DateTimeZone($this->getApplication()->get('offset', 'UTC'));

            return (new \DateTimeImmutable("$date $time", $timezone))->format(\DateTimeInterface::ATOM);
        }

        return $date;
    }

    /**
     * Build a JSON array from Joomla's keyed repeatable subform rows.
     */
    private function prepareRepeatingProperty(string $property, array $rows): array
    {
        $items = [];

        foreach ($rows as $row) {
            if (!\is_array($row)) {
                continue;
            }

            if ($property === 'performer') {
                $name = trim($row['name'] ?? '');

                if ($name !== '') {
                    $items[] = [
                        '@type' => ($row['@type'] ?? '') === 'PerformingGroup' ? 'PerformingGroup' : 'Person',
                        'name'  => $name,
                    ];
                }

                continue;
            }

            $offer = ['@type' => 'Offer'];

            foreach (['url', 'availability', 'validFrom'] as $field) {
                if (!empty($row[$field])) {
                    $offer[$field] = $row[$field];
                }
            }

            $currency = strtoupper(trim($row['priceCurrency'] ?? ''));

            if (preg_match('/^[A-Z]{3}$/D', $currency)) {
                $offer['priceCurrency'] = $currency;
            }

            $price = $row['price'] ?? '';

            if (is_numeric($price) && is_finite((float) $price) && (float) $price >= 0) {
                $offer['price'] = (float) $price;
            }

            if (\count($offer) > 1) {
                $items[] = $offer;
            }
        }

        return $items;
    }
}
