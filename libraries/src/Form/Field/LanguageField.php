<?php

/**
 * Joomla! Content Management System
 *
 * @copyright  (C) 2009 Open Source Matters, Inc. <https://www.joomla.org>
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\CMS\Form\Field;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageHelper;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Form Field class for the Joomla Platform.
 * Supports a list of installed application languages
 *
 * @see    \Joomla\CMS\Form\Field\ContentlanguageField for a select list of content languages.
 * @since  1.7.0
 */
class LanguageField extends ListField
{
    /**
     * The form field type.
     *
     * @var    string
     * @since  1.7.0
     */
    protected $type = 'Language';

    /**
     * Method to attach a Form object to the field.
     *
     * @param   \SimpleXMLElement  $element  The SimpleXMLElement object representing the `<field>` tag for the form field object.
     * @param   mixed              $value    The form field value to validate.
     * @param   string             $group    The field name group control value. This acts as an array container for the field.
     *
     * @return  boolean  True on success.
     *
     * @see     ListField::setup()
     * @since   __DEPLOY_VERSION__
     */
    public function setup(\SimpleXMLElement $element, $value, $group = null)
    {
        $return = parent::setup($element, $value, $group);

        if ($return) {
            // Resolve symbolic language defaults before layout data is collected.
            $this->value = match ((string) $this->value) {
                'site', 'frontend', '0'                  => ComponentHelper::getParams('com_languages')->get('site', 'en-GB'),
                'admin', 'administrator', 'backend', '1' => ComponentHelper::getParams('com_languages')->get('administrator', 'en-GB'),
                'active', 'auto'                         => Factory::getApplication()->getLanguage()->getTag(),
                default                                  => $this->value,
            };
        }

        return $return;
    }

    /**
     * Method to get the field options.
     *
     * @return  object[]  The field option objects.
     *
     * @since   1.7.0
     */
    protected function getOptions()
    {
        // Initialize some field attributes.
        $client = (string) $this->element['client'];

        if ($client !== 'site' && $client !== 'administrator') {
            $client = 'site';
        }

        // Make sure the languages are sorted base on locale instead of random sorting
        $languages = LanguageHelper::createLanguageList($this->value, \constant('JPATH_' . strtoupper($client)), true, true);

        if (\count($languages) > 1) {
            usort(
                $languages,
                function ($a, $b) {
                    return strcmp($a['value'], $b['value']);
                }
            );
        }

        // Merge any additional options in the XML definition.
        return array_merge(
            parent::getOptions(),
            $languages
        );
    }
}
