<?php

/**
 * @package     Joomla.Site
 * @subpackage  com_contact
 *
 * @copyright   (C) 2020 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Component\Contact\Site\Model;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Helper\TagsHelper;
use Joomla\CMS\Language\Associations;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Table\Table;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;
use Joomla\Utilities\ArrayHelper;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Contact Component Contact Model
 *
 * @since  4.0.0
 */
class FormModel extends \Joomla\Component\Contact\Administrator\Model\ContactModel
{
    /**
     * Model typeAlias string. Used for version history.
     *
     * @var    string
     *
     * @since  4.0.0
     */
    public $typeAlias = 'com_contact.contact';

    /**
     * Name of the form
     *
     * @var    string
     *
     * @since  4.0.0
     */
    protected $formName = 'form';

    /**
     * Method to get the row form.
     *
     * @param   array    $data      Data for the form.
     * @param   boolean  $loadData  True if the form is to load its own data (default case), false if not.
     *
     * @return  Form|boolean  A Form object, false on failure
     *
     * @since   4.0.0
     */
    public function getForm($data = [], $loadData = true)
    {
        $form = parent::getForm($data, $loadData);

        // Prevent messing with article language and category when editing existing contact with associations
        if ($id = $this->getState('contact.id') && Associations::isEnabled()) {
            $associations = Associations::getAssociations('com_contact', '#__contact_details', 'com_contact.item', $id);

            // Make fields read only
            if (!empty($associations)) {
                $form->setFieldAttribute('language', 'readonly', 'true');
                $form->setFieldAttribute('language', 'filter', 'unset');
            }
        }

        return $form;
    }

    /**
     * Method to get contact data.
     *
     * @param   integer  $itemId  The id of the contact.
     *
     * @return  \stdClass|false  Contact item data object on success, false on failure.
     *
     * @throws  \Exception
     *
     * @since   4.0.0
     */
    public function getItem($itemId = null)
    {
        $itemId = (int) (!empty($itemId)) ? $itemId : $this->getState('contact.id');

        // Get a row instance.
        $table = $this->getTable();

        // Attempt to load the row.
        try {
            if (!$table->load($itemId)) {
                return false;
            }
        } catch (\Exception $e) {
            Factory::getApplication()->enqueueMessage($e->getMessage());

            return false;
        }

        $properties = $table->getProperties();
        $value      = ArrayHelper::toObject($properties);

        // Convert field to Registry.
        $value->params = new Registry($value->params);

        // Convert the metadata field to an array.
        $registry        = new Registry($value->metadata);
        $value->metadata = $registry->toArray();

        if ($itemId) {
            $value->tags = new TagsHelper();
            $value->tags->getTagIds($value->id, 'com_contact.contact');
            $value->metadata['tags'] = $value->tags;
        }

        return $value;
    }

    /**
     * Get the return URL.
     *
     * @return  string  The return URL.
     *
     * @since   4.0.0
     */
    public function getReturnPage()
    {
        return base64_encode($this->getState('return_page', ''));
    }

    /**
     * Method to save the form data.
     *
     * @param   array  $data  The form data.
     *
     * @return  boolean  True on success.
     *
     * @since   4.0.0
     *
     * @throws  \Exception
     */
    public function save($data)
    {
        // Associations are not edited in frontend ATM so we have to inherit them
        if (
            Associations::isEnabled() && !empty($data['id'])
            && $associations = Associations::getAssociations('com_contact', '#__contact_details', 'com_contact.item', $data['id'])
        ) {
            foreach ($associations as $tag => $associated) {
                $associations[$tag] = (int) $associated->id;
            }

            $data['associations'] = $associations;
        }

        return parent::save($data);
    }

    /**
     * Method to auto-populate the model state.
     *
     * Note. Calling getState in this method will result in recursion.
     *
     * @return  void
     *
     * @since   4.0.0
     *
     * @throws  \Exception
     */
    protected function populateState()
    {
        $app   = Factory::getApplication();
        $input = $app->getInput();

        // Load state from the request.
        $pk = $input->getInt('id');
        $this->setState('contact.id', $pk);

        $this->setState('contact.catid', $input->getInt('catid'));

        $return = $input->get('return', '', 'base64');
        $this->setState('return_page', base64_decode($return));

        // Load the parameters.
        $params = $app->getParams();
        $this->setState('params', $params);

        $this->setState('layout', $input->getString('layout'));
    }

    /**
     * Allows preprocessing of the JForm object.
     *
     * @param   Form    $form   The form object
     * @param   array   $data   The data to be merged into the form object
     * @param   string  $group  The plugin group to be executed
     *
     * @return  void
     *
     * @since   4.0.0
     */
    protected function preprocessForm(Form $form, $data, $group = 'contact')
    {
        if (!Multilanguage::isEnabled()) {
            $form->setFieldAttribute('language', 'type', 'hidden');
            $form->setFieldAttribute('language', 'default', '*');
        }

        $id       = (int) (\is_object($data) ? ($data->id ?? 0) : ($data['id'] ?? 0)) ?: (int) $this->getState('contact.id');
        $category = $this->getFixedCategory();

        // The menu item can set the category of new contacts
        if (!$id && $category) {
            $form->setFieldAttribute('catid', 'default', $category);
            $form->setFieldAttribute('catid', 'readonly', 'true');

            if (Multilanguage::isEnabled() && ($language = $this->getCategoryLanguage($category)) !== '*') {
                $form->setFieldAttribute('language', 'default', $language);
                $form->setFieldAttribute('language', 'readonly', 'true');
            }

            // The Fields plugin needs the category for the custom fields
            if (\is_object($data) && empty($data->catid)) {
                $data->catid = $category;
            }
        }

        $contact = $this->getRestrictedContact($data);

        // Without the category field the Fields plugin needs the stored category for the custom fields
        if ($contact && $contact->id && !$this->showPublishingOptions() && \is_array($data)) {
            $data['catid'] = (int) $contact->catid;
        }

        parent::preprocessForm($form, $data, $group);

        if ($contact) {
            $this->applyFrontendEditOptions($form, !$contact->id);
        }
    }

    /**
     * Gets the category set by the menu item for new contacts.
     *
     * @return  integer  The category id, 0 if the category can be chosen.
     *
     * @since   __DEPLOY_VERSION__
     */
    public function getFixedCategory(): int
    {
        $params = $this->getState('params');

        return $params->get('enable_category') == 1 ? (int) $params->get('catid') : 0;
    }

    /**
     * Gets the language of a category.
     *
     * @param   int  $categoryId  The category id
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    private function getCategoryLanguage(int $categoryId): string
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('language'))
            ->from($db->quoteName('#__categories'))
            ->where($db->quoteName('id') . ' = :categoryId')
            ->bind(':categoryId', $categoryId, ParameterType::INTEGER);
        $db->setQuery($query);

        return $db->loadResult() ?: '*';
    }

    /**
     * Gets the contact if the frontend editing options apply to it.
     *
     * @param   array|object  $data  The data to be merged into the form object
     *
     * @return  Table|null  The stored or an empty new contact, null if the options do not apply.
     *
     * @since   __DEPLOY_VERSION__
     */
    private function getRestrictedContact($data): ?Table
    {
        $id    = (int) (\is_object($data) ? ($data->id ?? 0) : ($data['id'] ?? 0)) ?: (int) $this->getState('contact.id');
        $table = $this->getTable();

        if ($id && !$table->load($id)) {
            return null;
        }

        // By default the options do not apply to users with the edit permission
        $asset = $id ? 'com_contact.category.' . (int) $table->catid : 'com_contact';

        if (!$this->getState('params')->get('edit_apply_to', 0) && $this->getCurrentUser()->authorise('core.edit', $asset)) {
            return null;
        }

        return $table;
    }

    /**
     * Checks if the frontend editing options keep the publishing options.
     *
     * @return  boolean
     *
     * @since   __DEPLOY_VERSION__
     */
    private function showPublishingOptions(): bool
    {
        $params = $this->getState('params');

        return !$params->get('edit_simple_form', 0) && $params->get('edit_publishing_options', 1);
    }

    /**
     * Applies the simple form and the edit_* options.
     *
     * @param   Form  $form   The form object
     * @param   bool  $isNew  True for a new contact
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    private function applyFrontendEditOptions(Form $form, bool $isNew): void
    {
        $params = $this->getState('params');

        // Simple form: contact data and tags, without alias, publishing, language and metadata fields
        if ($params->get('edit_simple_form', 0)) {
            // The view shows the simple form in its own layout
            $this->setState('contact.simple_form', true);
            $form->removeField('alias');
        }

        $fieldsets = [
            'publishing' => $this->showPublishingOptions(),
            'language'   => !$params->get('edit_simple_form', 0),
            'metadata'   => !$params->get('edit_simple_form', 0) && $params->get('edit_metadata_options', 1),
        ];

        // Tags have their own option and stay, a new contact needs the category
        $keep = $isNew ? ['tags', 'catid'] : ['tags'];

        foreach (array_keys($fieldsets, false) as $fieldset) {
            foreach ($form->getFieldset($fieldset) as $field) {
                if (!\in_array($field->fieldname, $keep, true)) {
                    $form->removeField($field->fieldname, $field->group ?: null);
                }
            }
        }

        if (!$params->get('edit_address_fields', 1)) {
            foreach (['address', 'suburb', 'state', 'postcode', 'country'] as $field) {
                $form->removeField($field);
            }
        }

        // The version note belongs to the versions
        if (!$params->get('edit_contenthistory', 1)) {
            $form->removeField('version_note');
        }

        // Contact fields only, fields without a stored edit_* option are shown
        foreach ($form->getGroup('') as $field) {
            // A new contact needs the name
            if ($field->group || ($isNew && $field->fieldname === 'name')) {
                continue;
            }

            $option = (int) $params->get('edit_' . $field->fieldname, 1);

            // A new contact has no value to read yet
            switch ($isNew && $option === 2 ? 0 : $option) {
                case 0:
                    $form->removeField($field->fieldname);
                    break;

                case 2:
                    // Disabled fields are not posted, the form validation refuses a posted value
                    $form->setFieldAttribute($field->fieldname, 'readonly', 'true');
                    $form->setFieldAttribute($field->fieldname, 'disabled', 'true');
                    $form->setFieldAttribute($field->fieldname, 'required', 'false');
                    break;
            }
        }
    }

    /**
     * Method to validate the form data, saving keeps category and tags the form does not offer.
     *
     * @param   Form    $form   The form to validate against.
     * @param   array   $data   The data to validate.
     * @param   string  $group  The name of the field group to validate.
     *
     * @return  array|boolean  Array of filtered data if valid, false otherwise.
     *
     * @since   __DEPLOY_VERSION__
     */
    public function validate($form, $data, $group = null)
    {
        $data = parent::validate($form, $data, $group);

        if ($data === false) {
            return false;
        }

        // New contacts get the defaults of removed fields
        if (empty($data['id'])) {
            if (!$form->getField('published') && $this->canEditState((object) $data)) {
                $data['published'] = 1;
            }

            if (!$form->getField('language')) {
                $category         = $this->getFixedCategory();
                $language         = $category ? $this->getCategoryLanguage($category) : Factory::getApplication()->getLanguage()->getTag();
                $data['language'] = Multilanguage::isEnabled() ? $language : '*';
            }
        }

        // Saving needs the category, also without the category field
        if (!empty($data['id']) && !$form->getField('catid')) {
            $table = $this->getTable();
            $table->load((int) $data['id']);
            $data['catid'] = (int) $table->catid;
        }

        // Without tags in the data the existing tags would be removed on save
        if (!empty($data['id']) && (!$form->getField('tags') || $form->getFieldAttribute('tags', 'disabled') === 'true')) {
            $tagIds       = (new TagsHelper())->getTagIds((int) $data['id'], 'com_contact.contact');
            $data['tags'] = $tagIds ? explode(',', $tagIds) : [];
        }

        return $data;
    }

    /**
     * Method to get a table object, load it if necessary.
     *
     * @param   string  $name     The table name. Optional.
     * @param   string  $prefix   The class prefix. Optional.
     * @param   array   $options  Configuration array for model. Optional.
     *
     * @return  bool|Table  A Table object
     *
     * @since   4.0.0

     * @throws  \Exception
     */
    public function getTable($name = 'Contact', $prefix = 'Administrator', $options = [])
    {
        return parent::getTable($name, $prefix, $options);
    }
}
