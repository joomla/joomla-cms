<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  System.autosave
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Plugin\System\Autosave\Exception;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * A draft request that cannot be completed.
 *
 * The error code tells the autosave script what happened, e.g. draft_expired. The message never contains values of
 * the form or of the item.
 *
 * @since  __DEPLOY_VERSION__
 */
final class AutosaveException extends \RuntimeException
{
    /**
     * Constructor.
     *
     * @param   string  $errorCode  The error code, e.g. draft_expired.
     * @param   string  $message    The error message.
     *
     * @since   __DEPLOY_VERSION__
     */
    public function __construct(
        private readonly string $errorCode,
        string $message
    ) {
        parent::__construct($message);
    }

    /**
     * Get the error code.
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    public function getErrorCode(): string
    {
        return $this->errorCode;
    }
}
