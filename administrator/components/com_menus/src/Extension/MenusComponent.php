<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_menus
 *
 * @copyright   (C) 2018 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Component\Menus\Administrator\Extension;

use Joomla\CMS\Association\AssociationServiceInterface;
use Joomla\CMS\Association\AssociationServiceTrait;
use Joomla\CMS\Autosave\AutosaveServiceInterface;
use Joomla\CMS\Extension\BootableExtensionInterface;
use Joomla\CMS\Extension\MVCComponent;
use Joomla\CMS\HTML\HTMLRegistryAwareTrait;
use Joomla\Component\Menus\Administrator\Service\HTML\Menus;
use Psr\Container\ContainerInterface;

\defined('_JEXEC') or die;

/**
 * Component class for com_menus
 *
 * @since  4.0.0
 */
class MenusComponent extends MVCComponent implements
    BootableExtensionInterface,
    AssociationServiceInterface,
    AutosaveServiceInterface
{
    use AssociationServiceTrait;
    use HTMLRegistryAwareTrait;

    /**
     * Returns the contexts whose edit forms keep drafts.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public function getAutosaveContexts(): array
    {
        return [
            'com_menus.menu' => ['scope' => ['client_id']],
            // The hidden items of a Menu Item Container are shown as saved, not from the form data. A new translation,
            // created from the associations of an item, belongs to the language that it is created for.
            'com_menus.item' => ['scope' => ['client_id', 'menutype', 'forcedLanguage'], 'exclude' => ['params.hideitems']],
        ];
    }

    /**
     * Booting the extension. This is the function to set up the environment of the extension like
     * registering new class loaders, etc.
     *
     * If required, some initial set up can be done from services of the container, eg.
     * registering HTML services.
     *
     * @param   ContainerInterface  $container  The container
     *
     * @return  void
     *
     * @since   4.0.0
     */
    public function boot(ContainerInterface $container)
    {
        $this->getRegistry()->register('menus', new Menus());
    }
}
