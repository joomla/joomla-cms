<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_modules
 *
 * @copyright   (C) 2018 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Component\Modules\Administrator\Extension;

use Joomla\CMS\Association\AssociationServiceInterface;
use Joomla\CMS\Association\AssociationServiceTrait;
use Joomla\CMS\Extension\BootableExtensionInterface;
use Joomla\CMS\Extension\MVCComponent;
use Joomla\CMS\HTML\HTMLRegistryAwareTrait;
use Joomla\Component\Modules\Administrator\Service\HTML\Modules;
use Joomla\Database\DatabaseInterface;
use Psr\Container\ContainerInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Component class for com_modules
 *
 * @since  4.0.0
 */
class ModulesComponent extends MVCComponent implements BootableExtensionInterface, AssociationServiceInterface
{
    use AssociationServiceTrait;
    use HTMLRegistryAwareTrait;

    /**
     * Module menu row assigned by the admin, which doesn't pass the module on
     *
     * @since  __DEPLOY_VERSION__
     */
    public const INHERIT_NONE = 0;

    /**
     * Module menu row assigned by the admin, which passes the module on to the direct sub-items
     *
     * @since  __DEPLOY_VERSION__
     */
    public const INHERIT_DIRECT = 1;

    /**
     * Module menu row assigned by the admin, which passes the module on to all sub-items
     *
     * @since  __DEPLOY_VERSION__
     */
    public const INHERIT_ALL = 2;

    /**
     * Module menu row added because a parent passes the module on, removed again when no parent does
     *
     * @since  __DEPLOY_VERSION__
     */
    public const INHERIT_ADDED = 3;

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
        $modules = new Modules();
        $modules->setDatabase($container->get(DatabaseInterface::class));

        $this->getRegistry()->register('modules', $modules);
    }
}
