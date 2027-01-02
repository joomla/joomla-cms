<?php

/**
 * Joomla! Content Management System
 *
 * @copyright  (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\CMS\Event\Model;

use Joomla\CMS\Event\AbstractImmutableEvent;
use Joomla\CMS\Form\Form;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Event class for adding options to the batch form of a list view.
 * Example:
 *  new BatchPrepareFormEvent('onEventName', ['subject' => $form, 'context' => 'com_example.example', 'extension' => 'com_example']);
 *
 * @since  __DEPLOY_VERSION__
 */
class BatchPrepareFormEvent extends AbstractImmutableEvent
{
    /**
     * Constructor.
     *
     * @param   string  $name       The event name.
     * @param   array   $arguments  The event arguments.
     *
     * @throws  \BadMethodCallException
     *
     * @since   __DEPLOY_VERSION__
     */
    public function __construct($name, array $arguments = [])
    {
        if (!\array_key_exists('subject', $arguments)) {
            throw new \BadMethodCallException("Argument 'subject' of event {$name} is required but has not been provided");
        }

        if (!\array_key_exists('context', $arguments)) {
            throw new \BadMethodCallException("Argument 'context' of event {$name} is required but has not been provided");
        }

        if (!\array_key_exists('extension', $arguments)) {
            throw new \BadMethodCallException("Argument 'extension' of event {$name} is required but has not been provided");
        }

        parent::__construct($name, $arguments);
    }

    /**
     * Setter for the subject argument.
     *
     * @param   Form  $value  The value to set
     *
     * @return  Form
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function onSetSubject(Form $value): Form
    {
        return $value;
    }

    /**
     * Setter for the context argument.
     *
     * @param   string  $value  The value to set
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function onSetContext(string $value): string
    {
        return $value;
    }

    /**
     * Setter for the extension argument.
     *
     * @param   string  $value  The value to set
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function onSetExtension(string $value): string
    {
        return $value;
    }

    /**
     * Getter for the batch form.
     *
     * @return  Form
     *
     * @since   __DEPLOY_VERSION__
     */
    public function getForm(): Form
    {
        return $this->arguments['subject'];
    }

    /**
     * Getter for the context of the batched items, e.g. com_content.article.
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    public function getContext(): string
    {
        return $this->arguments['context'];
    }

    /**
     * Getter for the extension the batched items belong to, e.g. com_content for articles and for article categories.
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    public function getExtension(): string
    {
        return $this->arguments['extension'];
    }
}
