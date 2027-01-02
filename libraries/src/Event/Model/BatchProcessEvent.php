<?php

/**
 * Joomla! Content Management System
 *
 * @copyright  (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\CMS\Event\Model;

use Joomla\CMS\Event\AbstractImmutableEvent;
use Joomla\CMS\Event\Result\ResultAware;
use Joomla\CMS\Event\Result\ResultAwareInterface;
use Joomla\CMS\Event\Result\ResultTypeBooleanAware;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Event class for processing the batch options added by plugins.
 * A listener adds the result true when it processed one of its options and throws a \RuntimeException when it failed.
 * The commands only hold the filtered values of the fields in the batch form. The permissions for the selected
 * items are not checked before the event: a listener has to check what its option needs.
 * Example:
 *  new BatchProcessEvent('onEventName', ['context' => 'com_example.example', 'extension' => 'com_example', 'subject' => $model, 'pks' => $pks, 'commands' => $commands, 'contexts' => $contexts]);
 *
 * @since  __DEPLOY_VERSION__
 */
class BatchProcessEvent extends AbstractImmutableEvent implements ResultAwareInterface
{
    use ResultAware;
    use ResultTypeBooleanAware;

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
        foreach (['context', 'extension', 'subject', 'pks', 'commands', 'contexts'] as $argument) {
            if (!\array_key_exists($argument, $arguments)) {
                throw new \BadMethodCallException("Argument '{$argument}' of event {$name} is required but has not been provided");
            }
        }

        parent::__construct($name, $arguments);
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
     * Setter for the subject argument.
     *
     * @param   object  $value  The value to set
     *
     * @return  object
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function onSetSubject(object $value): object
    {
        return $value;
    }

    /**
     * Setter for the pks argument.
     *
     * @param   array  $value  The value to set
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function onSetPks(array $value): array
    {
        return $value;
    }

    /**
     * Setter for the commands argument.
     *
     * @param   array  $value  The value to set
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function onSetCommands(array $value): array
    {
        return $value;
    }

    /**
     * Setter for the contexts argument.
     *
     * @param   array  $value  The value to set
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function onSetContexts(array $value): array
    {
        return $value;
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

    /**
     * Getter for the model that runs the batch.
     *
     * @return  object
     *
     * @since   __DEPLOY_VERSION__
     */
    public function getModel(): object
    {
        return $this->arguments['subject'];
    }

    /**
     * Getter for the ids of the selected items.
     *
     * @return  integer[]
     *
     * @since   __DEPLOY_VERSION__
     */
    public function getPks(): array
    {
        return $this->arguments['pks'];
    }

    /**
     * Getter for the filtered values of the fields in the batch form.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public function getCommands(): array
    {
        return $this->arguments['commands'];
    }

    /**
     * Getter for the asset names of the selected items, keyed by id.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public function getContexts(): array
    {
        return $this->arguments['contexts'];
    }
}
