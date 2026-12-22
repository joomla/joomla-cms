<?php

/**
 * @package     Joomla.Site
 * @subpackage  com_contact
 *
 * @copyright   (C) Open Source Matters, Inc.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Component\Contact\Site\Service;

use Joomla\CMS\Component\Router\Rules\RulesInterface;

\defined('_JEXEC') or die;

/**
 * Routing rules for switching contacts from a single-contact menu item.
 *
 * @since __DEPLOY_VERSION__
 */
class ContactMenuRules implements RulesInterface
{
    /**
     * The component router.
     *
     * @var Router
     */
    protected $router;

    /**
     * Constructor.
     *
     * @param Router $router The router.
     */
    public function __construct(Router $router)
    {
        $this->router = $router;
    }

    /**
     * Preprocess the query.
     *
     * @param array &$query The query.
     *
     * @return void
     */
    public function preprocess(&$query)
    {
    }

    /**
     * Parse a contact segment following a single-contact menu item.
     *
     * @param array &$segments The URL segments.
     * @param array &$vars     The resulting variables.
     *
     * @return void
     */
    public function parse(&$segments, &$vars)
    {
        $active = $this->router->menu->getActive();

        if (
            !$active
            || $active->component !== 'com_contact'
            || ($active->query['view'] ?? null) !== 'contact'
            || \count($segments) !== 1
        ) {
            return;
        }

        $id = $this->router->getContactId($segments[0], []);

        if ($id) {
            $vars['id'] = $id;
            array_shift($segments);
        }
    }

    /**
     * Build a contact segment following a single-contact menu item.
     *
     * @param array &$query    The query.
     * @param array &$segments The URL segments.
     *
     * @return void
     */
    public function build(&$query, &$segments)
    {
        if (
            !isset($query['Itemid'], $query['view'], $query['id'])
            || $query['view'] !== 'contact'
        ) {
            return;
        }

        $item = $this->router->menu->getItem($query['Itemid']);

        if (
            !$item
            || $item->component !== 'com_contact'
            || ($item->query['view'] ?? null) !== 'contact'
            || (int) $item->query['id'] === (int) $query['id']
        ) {
            return;
        }

        $contactSegments = $this->router->getContactSegment($query['id'], $query);

        if (!$contactSegments) {
            return;
        }

        $segments[] = str_replace(':', '-', (string) reset($contactSegments));

        unset($query['id'], $query['catid'], $query['view']);
    }
}
