<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  System.autosave
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Plugin\System\Autosave;

use Joomla\CMS\Form\Field\EditorField;
use Joomla\CMS\Form\Field\FileField;
use Joomla\CMS\Form\Field\PasswordField;
use Joomla\CMS\Form\Field\RulesField;
use Joomla\CMS\Form\Field\SubformField;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Form\FormHelper;
use Joomla\Plugin\System\Autosave\Exception\AutosaveException;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The values of an edit form, as the name and value pairs the browser submits.
 *
 * A draft stores the fields that the user changed, with their values. A field is changed as a whole: a field that
 * submits several values, e.g. a list of checkboxes, with all of them, and a subform with all of its rows, whose
 * order the user can change without changing their names. A changed field without values, e.g. a checkbox that is
 * unchecked, is named in the draft without values.
 *
 * @since  __DEPLOY_VERSION__
 */
final class DraftPayload
{
    /**
     * Maximum length of a submitted field name.
     *
     * @var    integer
     * @since  __DEPLOY_VERSION__
     */
    private const MAX_NAME_LENGTH = 1024;

    /**
     * Get the names of the form fields whose values are never stored in a draft, also in subforms. In a name, []
     * stands for any row of a repeatable subform.
     *
     * - Password and file fields.
     * - The permissions, which Joomla shows and saves from the rules of the asset.
     * - Fields with the attribute autosave="false", e.g. the API key of an extension in a text field. The attribute
     *   is read from the form XML, so an extension also sets it on the fields that it adds to another form.
     *
     * @param   Form  $form  The prepared edit form.
     *
     * @return  string[]
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function excludedNames(Form $form): array
    {
        $sensitive = static fn (string $class, \SimpleXMLElement $element): bool => (string) $element['autosave'] === 'false'
            || is_a($class, PasswordField::class, true) || is_a($class, FileField::class, true)
            || is_a($class, RulesField::class, true);

        return array_values(array_unique(self::fieldNames($form, $form->getFormControl(), [], $sensitive, true)));
    }

    /**
     * Get the names of the editor fields of a form, also in subforms. In a name, [] stands for any row of a repeatable
     * subform.
     *
     * @param   Form  $form  The prepared edit form.
     *
     * @return  string[]
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function editorNames(Form $form): array
    {
        $editor = static fn (string $class, \SimpleXMLElement $element): bool => is_a($class, EditorField::class, true);

        return array_values(array_unique(self::fieldNames($form, $form->getFormControl(), [], $editor, false)));
    }

    /**
     * Get the names of the subforms of a form that are not in another subform. Such a subform is changed as a whole.
     *
     * @param   Form  $form  The prepared edit form.
     *
     * @return  string[]
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function subformNames(Form $form): array
    {
        $subform = static fn (string $class, \SimpleXMLElement $element): bool => is_a($class, SubformField::class, true);

        return array_values(array_unique(self::fieldNames($form, $form->getFormControl(), [], $subform, false)));
    }

    /**
     * Get the names of the fields of a form or a subform whose class matches.
     *
     * A subform is read as SubformField::filter() reads it, through SubformField::loadSubForm(), so inline and
     * external (formsource) subforms are both read. A subform that is wanted itself, cannot be read, or contains
     * itself, is named as a whole when it may hold such fields.
     *
     * @param   Form      $form     The form or subform.
     * @param   string    $control  The name that the names of its fields start with.
     * @param   string[]  $sources  The sources of the subforms that contain this form.
     * @param   callable  $matches  Whether a field is wanted, given its class and its XML element.
     * @param   boolean   $whole    Whether a subform that cannot be read is named as a whole.
     *
     * @return  string[]
     *
     * @since   __DEPLOY_VERSION__
     */
    private static function fieldNames(Form $form, string $control, array $sources, callable $matches, bool $whole): array
    {
        $names = [];

        // Read the fields as Form::getFieldset() does, without creating and setting up every field. Fields of
        // subforms are read with their subform.
        foreach ($form->getXml()->xpath('//field[not(ancestor::field)]') ?: [] as $element) {
            $class   = FormHelper::loadFieldClass((string) $element['type'] ?: 'text');
            $wanted  = $matches($class ?: '', $element);
            $subform = !$wanted && $class && is_a($class, SubformField::class, true);

            if (!$subform && !$wanted) {
                continue;
            }

            // Build the control name as FormField::getName() does. Values of a multiple field are submitted below it.
            $groups   = array_map('strval', $element->xpath('ancestor::fields[@name]/@name') ?: []);
            $segments = [...$groups, (string) $element['name']];
            $name     = $control === '' ? array_shift($segments) : $control;

            foreach ($segments as $segment) {
                $name .= '[' . $segment . ']';
            }

            if (!$subform) {
                $names[] = $name;

                continue;
            }

            try {
                $field = $form->getField((string) $element['name'], $groups ? implode('.', $groups) : null);

                if (!$field instanceof SubformField || \in_array($field->formsource, $sources, true)) {
                    throw new \RuntimeException('The subform cannot be read.');
                }

                // The rows of a repeatable subform are named after the field and a number, e.g. accounts0.
                $children = self::fieldNames(
                    $field->loadSubForm(),
                    $field->multiple ? $name . '[]' : $name,
                    [...$sources, $field->formsource],
                    $matches,
                    $whole
                );
            } catch (\RuntimeException | \InvalidArgumentException) {
                $children = $whole ? [$name] : [];
            }

            array_push($names, ...$children);
        }

        return $names;
    }

    /**
     * Check the pairs sent by the browser and remove the values that are never stored.
     *
     * Only the jform values of the edit form are accepted. There can be no more pairs than PHP
     * accepts in one submitted form, because a restore submits them to the reload task of the form.
     *
     * @param   mixed     $payload   The pairs sent by the browser.
     * @param   string[]  $excluded  The names of fields whose values are never stored, as excludedNames() returns them.
     *
     * @return  array  A list of [name, value] pairs.
     *
     * @throws  AutosaveException
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function normalize(mixed $payload, array $excluded): array
    {
        $limit = (int) \ini_get('max_input_vars') ?: 1000;

        if (!\is_array($payload) || !array_is_list($payload) || \count($payload) > $limit) {
            throw new AutosaveException('invalid_payload', 'The draft values are invalid.');
        }

        $excludedPattern = self::pattern($excluded);
        $pairs           = [];

        foreach ($payload as $pair) {
            if (
                !\is_array($pair) || !array_is_list($pair) || \count($pair) !== 2
                || !\is_string($pair[0]) || !\is_string($pair[1])
                || \strlen($pair[0]) > self::MAX_NAME_LENGTH
                || preg_match('/^jform(?:\[[^\[\]]*\])+$/D', $pair[0]) !== 1
            ) {
                throw new AutosaveException('invalid_payload', 'The draft values are invalid.');
            }

            if ($excludedPattern !== null && preg_match($excludedPattern, $pair[0]) !== 0) {
                continue;
            }

            $pairs[] = $pair;
        }

        return $pairs;
    }

    /**
     * Check the names of the changed fields that the browser sent with their values, and remove the names of the
     * fields whose values are never stored.
     *
     * Every value belongs to a changed field: its name is the name of the field, or is submitted below it, as the
     * values of a subform are.
     *
     * @param   mixed     $changed   The names sent by the browser, in the order of the form.
     * @param   array     $pairs     The values, as normalize() returns them.
     * @param   string[]  $excluded  The names of fields whose values are never stored, as excludedNames() returns them.
     *
     * @return  string[]
     *
     * @throws  AutosaveException
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function changedFields(mixed $changed, array $pairs, array $excluded): array
    {
        $limit = (int) \ini_get('max_input_vars') ?: 1000;

        if (
            !\is_array($changed) || !array_is_list($changed) || $changed === [] || \count($changed) > $limit
            || \count(array_unique($changed, SORT_REGULAR)) !== \count($changed)
        ) {
            throw new AutosaveException('invalid_payload', 'The draft values are invalid.');
        }

        foreach ($changed as $name) {
            if (!\is_string($name) || \strlen($name) > self::MAX_NAME_LENGTH || preg_match('/^jform(?:\[[^\[\]]*\])+$/D', $name) !== 1) {
                throw new AutosaveException('invalid_payload', 'The draft values are invalid.');
            }
        }

        $excludedPattern = self::pattern($excluded);
        $fields          = array_values(array_filter(
            $changed,
            static fn (string $name): bool => $excludedPattern === null || preg_match($excludedPattern, $name) === 0
        ));

        if ($fields === [] || \count(self::select($pairs, $fields)) !== \count($pairs)) {
            throw new AutosaveException('invalid_payload', 'The draft values are invalid.');
        }

        return $fields;
    }

    /**
     * Get the values of some fields, in the order of the form.
     *
     * @param   array     $pairs   The values of a form, as normalize() returns them.
     * @param   string[]  $fields  The names of the fields, as changedFields() returns them.
     *
     * @return  array  A list of [name, value] pairs.
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function select(array $pairs, array $fields): array
    {
        $pattern = self::pattern($fields);

        return $pattern === null ? [] : array_values(array_filter($pairs, static fn (array $pair): bool => preg_match($pattern, $pair[0]) === 1));
    }

    /**
     * Get a pattern for the values of some fields: a name matches its own values and the values submitted below it,
     * and [] in a name matches any row of a repeatable subform.
     *
     * @param   string[]  $names  The names, e.g. jform[params][hideitems].
     *
     * @return  string|null  The pattern, or null when there are no names.
     *
     * @since   __DEPLOY_VERSION__
     */
    private static function pattern(array $names): ?string
    {
        if ($names === []) {
            return null;
        }

        $patterns = array_map(
            static fn (string $name): string => str_replace('\\[\\]', '\\[[^\\[\\]]*\\]', preg_quote($name, '~')),
            $names
        );

        return '~^(?:' . implode('|', $patterns) . ')(?:\\[|$)~D';
    }
}
