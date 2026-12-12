<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_finder
 *
 * @copyright   (C) 2011 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Component\Finder\Administrator\Service\HTML;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Component\Finder\Administrator\Helper\LanguageHelper;
use Joomla\Component\Finder\Administrator\Indexer\Query as IndexerQuery;
use Joomla\String\StringHelper;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Query HTML behavior class for Finder.
 *
 * @since  2.5
 */
class Query
{
    /**
     * Method to get the explained (human-readable) search query.
     *
     * @param   IndexerQuery  $query  A IndexerQuery object to explain.
     *
     * @return  mixed  String if there is data to explain, null otherwise.
     *
     * @since   2.5
     */
    public static function explained(IndexerQuery $query)
    {
        $parts = [];

        // Process the required tokens.
        foreach ($query->included as $token) {
            if ($token->required && (!isset($token->derived) || !$token->derived)) {
                $parts[] = '<span class="query-required">' . Text::sprintf('COM_FINDER_QUERY_TOKEN_REQUIRED', $token->term) . '</span>';
            }
        }

        // Process the optional tokens.
        foreach ($query->included as $token) {
            if (!$token->required && (!isset($token->derived) || !$token->derived)) {
                $parts[] = '<span class="query-optional">' . Text::sprintf('COM_FINDER_QUERY_TOKEN_OPTIONAL', $token->term) . '</span>';
            }
        }

        // Process the excluded tokens.
        foreach ($query->excluded as $token) {
            if (!isset($token->derived) || $token->derived === false) {
                $parts[] = '<span class="query-excluded">' . Text::sprintf('COM_FINDER_QUERY_TOKEN_EXCLUDED', $token->term) . '</span>';
            }
        }

        // Process the start date.
        if ($query->date1) {
            $date          = Factory::getDate($query->date1)->format(Text::_('DATE_FORMAT_LC'));
            $datecondition = Text::_('COM_FINDER_QUERY_DATE_CONDITION_' . strtoupper($query->when1));
            $parts[]       = '<span class="query-start-date">' . Text::sprintf('COM_FINDER_QUERY_START_DATE', $datecondition, $date) . '</span>';
        }

        // Process the end date.
        if ($query->date2) {
            $date          = Factory::getDate($query->date2)->format(Text::_('DATE_FORMAT_LC'));
            $datecondition = Text::_('COM_FINDER_QUERY_DATE_CONDITION_' . strtoupper($query->when2));
            $parts[]       = '<span class="query-end-date">' . Text::sprintf('COM_FINDER_QUERY_END_DATE', $datecondition, $date) . '</span>';
        }

        // Process the taxonomy filters.
        if (!empty($query->filters)) {
            // Get the filters in the request.
            $t = Factory::getApplication()->getInput()->request->get('t', [], 'array');

            // Process the taxonomy branches.
            foreach ($query->filters as $branch => $nodes) {
                // Process the taxonomy nodes.
                $lang = Factory::getLanguage();

                foreach ($nodes as $id => $title) {
                    // Translate the title for Types
                    $key = LanguageHelper::branchPlural($title);

                    if ($lang->hasKey($key)) {
                        $title = Text::_($key);
                    }

                    // Don't include the node if it is not in the request.
                    if (!\in_array($id, $t)) {
                        continue;
                    }

                    // Add the node to the explanation.
                    $parts[] = '<span class="query-taxonomy">'
                        . Text::sprintf('COM_FINDER_QUERY_TAXONOMY_NODE', $title, Text::_(LanguageHelper::branchSingular($branch)))
                        . '</span>';
                }
            }
        }

        // Build the interpreted query.
        return \count($parts) ? implode(Text::_('COM_FINDER_QUERY_TOKEN_GLUE'), $parts) : null;
    }

    /**
     * Method to get the suggested search query.
     *
     * @param   IndexerQuery  $query  A IndexerQuery object.
     *
     * @return  mixed  String if there is a suggestion, false otherwise.
     *
     * @since   2.5
     */
    public static function suggested(IndexerQuery $query)
    {
        $suggested = false;

        // Check if the query input is empty.
        if (empty($query->input)) {
            return $suggested;
        }

        // Check if there were any ignored or included keywords.
        if (\count($query->ignored) || \count($query->included)) {
            $suggested = self::replaceQueryTokens($query->input, array_merge($query->ignored, $query->included));

            // Check if we made any changes.
            if ($suggested === $query->input) {
                $suggested = false;
            }
        }

        return $suggested;
    }

    /**
     * Replace Finder token terms in the raw query string in a single pass using Unicode-aware
     * case folding aligned with Language::tokenise().
     *
     * @param   string  $input   The raw query string.
     * @param   array   $tokens  The Finder token objects.
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    private static function replaceQueryTokens(string $input, array $tokens): string
    {
        // Split on non-word characters so replacement respects Unicode word boundaries and matches
        // StringHelper::strtolower() per token (handling multi-codepoint case folding such as Turkish İ).
        $inputParts = preg_split('/([^\p{L}\p{M}\p{N}]+)/u', $input, -1, PREG_SPLIT_DELIM_CAPTURE);

        if ($inputParts === false) {
            return $input;
        }

        $rules = [];

        foreach ($tokens as $token) {
            if (!isset($token->term) || $token->term === '' || trim($token->term) === '') {
                continue;
            }

            $hasSuggestion = isset($token->suggestion) && $token->suggestion !== '';

            // Preserve non-derived multi-part valid tokens (e.g. hyphenated words or phrases) intact
            // so shorter single-word suggestions do not rewrite sub-parts inside them.
            if (!$hasSuggestion && !empty($token->derived)) {
                continue;
            }

            $termParts = self::splitTermParts($token->term);

            if ($termParts === null || (!$hasSuggestion && \count($termParts) <= 1)) {
                continue;
            }

            $rules[] = [
                'parts'       => $termParts,
                'count'       => \count($termParts),
                'replacement' => $hasSuggestion ? $token->suggestion : null,
            ];
        }

        if ($rules === []) {
            return $input;
        }

        // Match longer multi-part tokens/phrases before single-word tokens.
        usort(
            $rules,
            static fn (array $a, array $b): int => $b['count'] <=> $a['count']
        );

        $inputCount = \count($inputParts);
        $result     = [];

        for ($i = 0; $i < $inputCount; $i++) {
            $matchedRule = null;

            foreach ($rules as $rule) {
                if ($i + $rule['count'] <= $inputCount && self::matchesTokenParts($inputParts, $i, $rule['parts'])) {
                    $matchedRule = $rule;
                    break;
                }
            }

            if ($matchedRule !== null) {
                $result[] = $matchedRule['replacement'] ?? implode('', \array_slice($inputParts, $i, $matchedRule['count']));
                $i += $matchedRule['count'] - 1;
                continue;
            }

            $result[] = $inputParts[$i];
        }

        return implode('', $result);
    }

    /**
     * Split a token term on non-word characters, trimming empty leading/trailing segments.
     *
     * @param   string  $term  The token term.
     *
     * @return  string[]|null
     *
     * @since   __DEPLOY_VERSION__
     */
    private static function splitTermParts(string $term): ?array
    {
        $termParts = preg_split('/([^\p{L}\p{M}\p{N}]+)/u', $term, -1, PREG_SPLIT_DELIM_CAPTURE);

        if ($termParts === false) {
            return null;
        }

        while (\count($termParts) > 1 && $termParts[0] === '') {
            array_shift($termParts);
        }

        while (\count($termParts) > 1 && end($termParts) === '') {
            array_pop($termParts);
        }

        return $termParts;
    }

    /**
     * Check whether a slice of split input parts matches the split token term parts.
     *
     * @param   string[]  $inputParts  The split input parts.
     * @param   int       $offset      The starting offset in $inputParts.
     * @param   string[]  $termParts   The split token term parts.
     *
     * @return  boolean
     *
     * @since   __DEPLOY_VERSION__
     */
    private static function matchesTokenParts(array $inputParts, int $offset, array $termParts): bool
    {
        foreach ($termParts as $j => $termPart) {
            $inputPart = $inputParts[$offset + $j];

            if ($inputPart === '' && $termPart !== '') {
                return false;
            }

            if (preg_match('/^\s+$/u', $termPart) === 1 && preg_match('/^\s+$/u', $inputPart) === 1) {
                continue;
            }

            if (StringHelper::strtolower($inputPart) !== StringHelper::strtolower($termPart)) {
                return false;
            }
        }

        return true;
    }
}
