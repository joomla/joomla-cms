<?php

/**
 * @package     Joomla.Site
 * @subpackage  com_finder
 *
 * @copyright   (C) 2018 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Component\Finder\Site\Helper;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\Component\Finder\Administrator\Indexer\Query;
use Joomla\Database\ParameterType;
use Joomla\String\StringHelper;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Helper class for Joomla! Finder components
 *
 * @since  4.0.0
 */
class FinderHelper
{
    /**
     * Find the first positive indexed match in a result description.
     *
     * @param   string  $description  The text used to display the result.
     * @param   Query   $query        The parsed search query.
     *
     * @return  array{int, int}|null  The character offset and length, or null if no term is visible.
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function findSnippetMatch(string $description, Query $query): ?array
    {
        $terms = [];

        foreach ($query->included as $token) {
            $terms += $token->matches;
        }

        $offset = null;
        $length = 0;

        foreach (array_keys($terms) as $term) {
            if ($term === '') {
                continue;
            }

            // Preserve a phrase as one match, allowing different whitespace in the description.
            $phrase = preg_split('/\s+/u', (string) $term, -1, PREG_SPLIT_NO_EMPTY);

            if (!$phrase) {
                continue;
            }

            $phrase = implode('\s+', array_map(
                static fn ($word) => str_replace("'", '[\x{27}\x{2018}\x{2019}]', preg_quote($word, '~')),
                $phrase
            ));

            // Finder keeps internal hyphens and apostrophes, and separators next to digits.
            // Match a whole indexed term first; otherwise skip the compound instead of matching inside it.
            $word    = '[\p{L}\p{M}\p{N}]';
            $join    = '(?:[\x{27}\x{2018}\x{2019}-]++|(?<=\p{N})[.,+]++|[.,+]++(?=\p{N}))';
            $pattern = '~</?[a-z][^>]*>(*SKIP)(*F)|(?<!' . $word . ')' . $phrase
                . '(?!' . $word . '|' . $join . $word . ')|(?<!' . $word . ')'
                . $word . '++(?:' . $join . $word . '++)++(*SKIP)(*F)~iu';

            if (preg_match($pattern, $description, $match, PREG_OFFSET_CAPTURE) !== 1) {
                continue;
            }

            [$text, $position] = $match[0];

            if ($offset === null || $position < $offset || ($position === $offset && \strlen($text) > $length)) {
                $offset = $position;
                $length = \strlen($text);
            }
        }

        return $offset === null ? null : [
            StringHelper::strlen(substr($description, 0, $offset)),
            StringHelper::strlen(substr($description, $offset, $length)),
        ];
    }

    /**
     * Method to log searches to the database
     *
     * @param   Query    $searchquery  The search query
     * @param   integer  $resultCount  The number of results for this search
     *
     * @return  void
     *
     * @since   4.0.0
     */
    public static function logSearch(Query $searchquery, $resultCount = 0)
    {
        if (!ComponentHelper::getParams('com_finder')->get('gather_search_statistics', 0)) {
            return;
        }

        if (trim($searchquery->input) == '' && !$searchquery->empty) {
            return;
        }

        // Initialise our variables
        $db    = Factory::getDbo();
        $query = $db->createQuery();

        // Sanitise the term for the database
        $temp              = new \stdClass();
        $temp->input       = trim(strtolower((string) $searchquery->input));
        $entry             = new \stdClass();
        $entry->searchterm = mb_substr(trim($temp->input), 0, 255);
        $entry->query      = serialize($temp);
        $entry->md5sum     = md5($entry->query);
        $entry->hits       = 1;
        $entry->results    = $resultCount;

        // Query the table to determine if the term has been searched previously
        $query->select($db->quoteName('hits'))
            ->from($db->quoteName('#__finder_logging'))
            ->where($db->quoteName('md5sum') . ' = ' . $db->quote($entry->md5sum));
        $db->setQuery($query);
        $hits = (int) $db->loadResult();

        // Reset the $query object
        $query->clear();

        // Update the table based on the results
        if ($hits) {
            $query->update($db->quoteName('#__finder_logging'))
                ->set('hits = (hits + 1)')
                ->where($db->quoteName('md5sum') . ' = ' . $db->quote($entry->md5sum));
            $db->setQuery($query);
            $db->execute();
        } else {
            $query->insert($db->quoteName('#__finder_logging'))
                ->columns(
                    [
                        $db->quoteName('searchterm'),
                        $db->quoteName('query'),
                        $db->quoteName('md5sum'),
                        $db->quoteName('hits'),
                        $db->quoteName('results'),
                    ]
                )
                ->values('?, ?, ?, ?, ?')
                ->bind(1, $entry->searchterm)
                ->bind(2, $entry->query, ParameterType::LARGE_OBJECT)
                ->bind(3, $entry->md5sum)
                ->bind(4, $entry->hits, ParameterType::INTEGER)
                ->bind(5, $entry->results, ParameterType::INTEGER);
            $db->setQuery($query);
            $db->execute();
        }
    }
}
