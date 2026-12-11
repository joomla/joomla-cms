<?php

/**
 * Joomla! Content Management System
 *
 * @copyright  (C) 2019 Open Source Matters, Inc. <https://www.joomla.org>
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\CMS\Form\Field;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\Text;
use Joomla\Registry\Registry;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Form Field class for the Joomla Platform.
 * Provides a Time input.
 *
 * @since  4.0.0
 */
class TimeField extends FormField
{
    /**
     * The form field type.
     *
     * @var    string
     * @since  4.0.0
     */
    protected $type = 'Time';

    /**
     * The earliest allowed time of the field, as HH:MM or HH:MM:SS.
     *
     * @var    string|null
     * @since  4.0.0
     */
    protected $min;

    /**
     * The latest allowed time of the field, as HH:MM or HH:MM:SS.
     *
     * @var    string|null
     * @since  4.0.0
     */
    protected $max;

    /**
     * Steps between different values
     *
     * @var    integer
     * @since  4.0.0
     */
    protected $step;

    /**
     * Name of the layout being used to render the field
     *
     * @var    string
     * @since  4.0.0
     */
    protected $layout = 'joomla.form.field.time';

    /**
     * The filter.
     *
     * @var string
     *
     * @since   6.0.0
     */
    protected $filter = '';

    /**
     * Method to set certain otherwise inaccessible properties of the form field object.
     *
     * @param   string  $name   The property name for which to set the value.
     * @param   mixed   $value  The value of the property.
     *
     * @return  void
     *
     * @since   4.0.0
     */
    public function __set($name, $value)
    {
        switch ($name) {
            case 'value':
                if ($value instanceof \DateTimeInterface) {
                    $this->value = $value->format('H:i:s');
                } else {
                    $this->value = (string) $value;
                }
                break;

            case 'max':
            case 'min':
                $this->$name = $this->filterTimeLimit($value);
                break;

            case 'step':
                $this->step = (int) $value;
                break;

            case 'filter':
                $this->filter = (string) $value;
                break;

            default:
                parent::__set($name, $value);
        }
    }

    /**
     * Method to attach a Form object to the field.
     *
     * @param   \SimpleXMLElement  $element  The SimpleXMLElement object representing the `<field>` tag for the form field object.
     * @param   mixed              $value    The form field value to validate.
     * @param   string             $group    The field name group control value. This acts as an array container for the field.
     *                                       For example if the field has name="foo" and the group value is set to "bar" then the
     *                                       full field name would end up being "bar[foo]".
     *
     * @see     FormField::setup()
     * @return  boolean  True on success.
     *
     * @since   4.0.0
     */
    public function setup(\SimpleXMLElement $element, $value, $group = null)
    {
        $return = parent::setup($element, $value, $group);

        if ($return) {
            // It is better not to force any default limits if none is specified
            $this->max  = isset($this->element['max']) ? $this->filterTimeLimit($this->element['max']) : null;
            $this->min  = isset($this->element['min']) ? $this->filterTimeLimit($this->element['min']) : null;
            $this->step = isset($this->element['step']) ? (int) $this->element['step'] : null;

            if ($this->element['filter']) {
                $this->__set('filter', $element['filter']);
            }
        }

        return $return;
    }

    /**
     * Method to check a min or max value of the field.
     *
     * The HTML time input only accepts a valid time string for its min and max attributes,
     * so only HH:MM and HH:MM:SS (24-hour clock) are kept.
     *
     * @param   mixed  $value  The value to check.
     *
     * @return  string|null  The time string, or null when the value is not a valid time.
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function filterTimeLimit($value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        if ($this->normaliseTime($value) === null) {
            return null;
        }

        return $value;
    }

    /**
     * Method to bring a time to the format HH:MM:SS, so that times can be compared as strings.
     *
     * @param   string  $value  A time as HH:MM or HH:MM:SS (24-hour clock).
     *
     * @return  string|null  The time as HH:MM:SS, or null when the value is not a valid time.
     *
     * @since   __DEPLOY_VERSION__
     */
    private function normaliseTime(string $value): ?string
    {
        if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $value)) {
            return null;
        }

        return \strlen($value) === 5 ? $value . ':00' : $value;
    }

    /**
     * Method to validate the field value: on top of the validation of every field,
     * the time must be between the min and max times of the field.
     *
     * When min is later than max, the range runs past midnight: min="22:00" max="06:00"
     * allows a time from 22:00 until 06:00, as in the HTML time input.
     *
     * @param   mixed      $value  The value to validate.
     * @param   string     $group  The dot-separated form group path on which to find the field.
     * @param   ?Registry  $input  An optional Registry object with the entire data set to validate
     *                             against the entire form.
     *
     * @return  boolean|\Exception  Boolean true if field value is valid, Exception on failure.
     *
     * @since   __DEPLOY_VERSION__
     */
    public function validate($value, $group = null, ?Registry $input = null)
    {
        $valid = parent::validate($value, $group, $input);

        if ($valid !== true || ($this->min === null && $this->max === null)) {
            return $valid;
        }

        $time = $this->getTimeOfDay($value);

        if ($time === null) {
            return true;
        }

        $min = $this->min === null ? null : $this->normaliseTime($this->min);
        $max = $this->max === null ? null : $this->normaliseTime($this->max);

        if ($min !== null && $max !== null && $min > $max) {
            $tooEarly = $time < $min && $time > $max;
            $tooLate  = false;
        } else {
            $tooEarly = $min !== null && $time < $min;
            $tooLate  = $max !== null && $time > $max;
        }

        if (!$tooEarly && !$tooLate) {
            return true;
        }

        if ((string) $this->element['message'] !== '') {
            return new \UnexpectedValueException(Text::_((string) $this->element['message']));
        }

        return new \UnexpectedValueException(Text::_($tooEarly ? 'JLIB_FORM_FIELD_INVALID_MIN_TIME' : 'JLIB_FORM_FIELD_INVALID_MAX_TIME'));
    }

    /**
     * Method to get the time of day of a submitted value, as the user entered it.
     *
     * With the filter SERVER_UTC or USER_UTC the value is already converted to a UTC date and time;
     * it is converted back to the time zone it was entered in.
     *
     * @param   mixed  $value  The submitted value.
     *
     * @return  string|null  The time as HH:MM:SS, or null when the value is not a time.
     *
     * @since   __DEPLOY_VERSION__
     */
    private function getTimeOfDay($value): ?string
    {
        if (!\is_string($value) || trim($value) === '') {
            return null;
        }

        $value = trim($value);

        switch (strtoupper($this->filter)) {
            case 'SERVER_UTC':
                $timezone = Factory::getApplication()->get('offset');
                break;

            case 'USER_UTC':
                $app      = Factory::getApplication();
                $timezone = $app->getIdentity()->getParam('timezone', $app->get('offset'));
                break;

            default:
                return $this->normaliseTime($value);
        }

        try {
            $date = Factory::getDate($value, 'UTC');
            $date->setTimezone(new \DateTimeZone($timezone));
        } catch (\Exception $e) {
            return null;
        }

        return $date->format('H:i:s', true, false);
    }

    /**
     * Method to get certain otherwise inaccessible properties from the form field object.
     *
     * @param   string  $name  The property name for which to get the value.
     *
     * @return  mixed  The property value or null.
     *
     * @since   4.0.0
     */
    public function __get($name)
    {
        switch ($name) {
            case 'min':
            case 'max':
            case 'step':
            case 'filter':
                return $this->$name;
        }

        return parent::__get($name);
    }

    /**
     * Method to get the field input markup.
     *
     * @return  string  The field input markup.
     *
     * @since   4.0.0
     */
    protected function getInput()
    {
        $data = $this->collectLayoutData();

        if ($this->value) {
            $app   = Factory::getApplication();
            $value = Factory::getDate($this->value, 'UTC');

            switch (strtoupper($this->filter)) {
                case 'SERVER_UTC':
                    // Convert a date to UTC based on the server timezone.
                    $value->setTimezone(new \DateTimeZone($app->get('offset')));

                    // Transform the date string.
                    $data['value'] = $value->format('H:i:s', true, false);
                    break;

                case 'USER_UTC':
                    // Convert a date to UTC based on the user timezone.
                    $value->setTimezone(new \DateTimeZone($app->getIdentity()->getParam('timezone', $app->get('offset'))));

                    // Transform the date string.
                    $data['value'] = $value->format('H:i:s', true, false);
                    break;

                default:
                    $data['value'] = $value->format('H:i:s', false, false);
            }
        }

        return $this->getRenderer($this->layout)->render($data);
    }

    /**
     * Method to get the data to be passed to the layout for rendering.
     *
     * @return  array
     *
     * @since 4.0.0
     */
    protected function getLayoutData()
    {
        $data = parent::getLayoutData();

        $extraData = [
            'min'    => $this->min,
            'max'    => $this->max,
            'step'   => $this->step,
            'filter' => $this->filter,
        ];

        return array_merge($data, $extraData);
    }

    /**
     * Method to filter a field value.
     *
     * @param   mixed      $value  The optional value to use as the default for the field.
     * @param   string     $group  The optional dot-separated form group path on which to find the field.
     * @param   ?Registry  $input  An optional Registry object with the entire data set to filter
     *                             against the entire form.
     *
     * @return  mixed   The filtered value.
     *
     * @since   6.0.0
     */
    public function filter($value, $group = null, ?Registry $input = null)
    {
        // Make sure there is a valid SimpleXMLElement.
        if (!($this->element instanceof \SimpleXMLElement)) {
            throw new \UnexpectedValueException(\sprintf('%s `element` is not an instance of SimpleXMLElement', __METHOD__));
        }

        if (!$value) {
            return '';
        }

        $app = Factory::getApplication();

        switch (strtoupper($this->filter)) {
            // Convert a date to UTC based on the server timezone offset.
            case 'SERVER_UTC':
                // Return an SQL formatted datetime string in UTC.
                $return = Factory::getDate($value, $app->get('offset'))->toSql();
                break;

                // Convert a date to UTC based on the user timezone offset.
            case 'USER_UTC':
                // Get the user timezone setting defaulting to the server timezone setting.
                $offset = $app->getIdentity()->getParam('timezone', $app->get('offset'));

                // Return an SQL formatted datetime string in UTC.
                $return = Factory::getDate($value, $offset)->toSql();
                break;

            default:
                $return = parent::filter($value, $group, $input);
        }

        return $return;
    }
}
