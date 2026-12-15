<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_fields
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Component\Fields\Administrator\Traits;

use Joomla\Component\Fields\Administrator\Helper\FieldsHelper;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Prepares the values of custom fields in the data an API controller saves.
 *
 * @since  __DEPLOY_VERSION__
 */
trait ApiCustomFieldsTrait
{
    /**
     * Moves the values of custom fields a request names next to the fields of the record into the group the
     * record is saved with. For a partial update, the stored values of the fields the request does not name are
     * added, so the record is validated as it will be stored.
     *
     * @param   array   $data     The data of the request
     * @param   string  $context  The context of the custom fields, such as com_content.article
     *
     * @return  array  The data with the values of the custom fields in com_fields
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function prepareCustomFieldValues(array $data, string $context): array
    {
        $values = isset($data['com_fields']) && \is_array($data['com_fields']) ? $data['com_fields'] : [];

        foreach (FieldsHelper::getFields($context) as $field) {
            if (isset($data[$field->name])) {
                $values[$field->name] = $data[$field->name];
                unset($data[$field->name]);
            }
        }

        if ($this->input->getMethod() === 'PATCH' && !empty($data['id'])) {
            foreach (FieldsHelper::getFields($context, (object) $data) as $field) {
                if (!\array_key_exists($field->name, $values)) {
                    $values[$field->name] = $field->rawvalue;
                }
            }
        }

        if ($values !== []) {
            $data['com_fields'] = $values;
        }

        return $data;
    }
}
