<?php

/**
 * @package        Joomla.UnitTest
 * @subpackage     SubformField
 *
 * @copyright      (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Form\Field;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Field\SubformField;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Form\FormFactory;
use Joomla\CMS\Form\FormFactoryInterface;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Test class for SubformField.
 *
 * @package     Joomla.UnitTest
 * @subpackage  Form
 * @since       __DEPLOY_VERSION__
 */
class SubformFieldTest extends \PHPUnit\Framework\TestCase
{
    /**
     * The container which was set before the test.
     *
     * @var    Container|null
     * @since  __DEPLOY_VERSION__
     */
    private $previousContainer;

    /**
     * Sets up the environment: the subform needs the form factory of the container.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function setUp(): void
    {
        $this->previousContainer = Factory::$container;

        $container = new Container();

        $formFactory = new class () extends FormFactory {
            public function createForm(string $name, array $options = []): Form
            {
                $form = parent::createForm($name, $options);

                // The fields get the user of the form, without it they would ask the application
                $form->setCurrentUser(new User());

                return $form;
            }
        };
        $formFactory->setDatabase($this->createStub(DatabaseInterface::class));

        $container->set(FormFactoryInterface::class, $formFactory);

        Factory::$container = $container;
    }

    /**
     * Restores the container.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function tearDown(): void
    {
        Factory::$container = $this->previousContainer;
    }

    /**
     * Creates a subform field with the given attributes and a form with one text field named "title".
     *
     * @param   string  $name        The name of the field, it must be unique, because subforms are cached by name
     * @param   string  $attributes  The attributes of the field element
     * @param   mixed   $value       The value of the field
     *
     * @return  SubformField
     *
     * @since   __DEPLOY_VERSION__
     */
    private function createField(string $name, string $attributes, $value): SubformField
    {
        $element = new \SimpleXMLElement(
            '<field name="' . $name . '" type="subform" ' . $attributes . '>'
            . '<form><field name="title" type="text" label="Title" /></form></field>'
        );

        $field = new SubformField();

        $this->assertTrue($field->setup($element, $value, 'params'));

        return $field;
    }

    /**
     * Gets the forms of the rows, like they are rendered.
     *
     * @param   SubformField  $field  The field
     *
     * @return  Form[]
     *
     * @since   __DEPLOY_VERSION__
     */
    private function getRowForms(SubformField $field): array
    {
        $method = new \ReflectionMethod($field, 'loadSubFormData');

        return $method->invoke($field, $field->loadSubForm());
    }

    /**
     * Gets the names of the fields of a form.
     *
     * @param   Form  $form  The form
     *
     * @return  string[]
     *
     * @since   __DEPLOY_VERSION__
     */
    private function getFieldNames(Form $form): array
    {
        return array_map(static fn ($field) => $field->fieldname, array_values($form->getGroup('')));
    }

    /**
     * Fields added to the form of the subform are in the existing rows too.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testAddedFieldIsInExistingRows()
    {
        $field = $this->createField('addedfield', 'multiple="true"', [['title' => 'One'], ['title' => 'Two']]);

        $field->loadSubForm()->load('<form><field name="extra" type="text" label="Extra" /></form>');

        $rows = $this->getRowForms($field);

        $this->assertCount(2, $rows);

        foreach ($rows as $row) {
            $this->assertSame(['title', 'extra'], $this->getFieldNames($row));
        }

        // The values are bound to the fields of the rows
        $this->assertSame('One', $rows[0]->getValue('title'));
        $this->assertSame('Two', $rows[1]->getValue('title'));
    }

    /**
     * The value of an added field is bound in the existing rows.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testValueOfAddedFieldIsBound()
    {
        $field = $this->createField('addedvalue', 'multiple="true"', [['title' => 'One', 'extra' => 'A'], ['title' => 'Two', 'extra' => 'B']]);

        $field->loadSubForm()->load('<form><field name="extra" type="text" label="Extra" /></form>');

        $rows = $this->getRowForms($field);

        $this->assertSame('A', $rows[0]->getValue('extra'));
        $this->assertSame('B', $rows[1]->getValue('extra'));
    }

    /**
     * Changed attributes and removed fields of the subform apply to the existing rows.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testChangedAndRemovedFieldsApplyToExistingRows()
    {
        $field = $this->createField('changedfield', 'multiple="true"', [['title' => 'One'], ['title' => 'Two']]);

        $template = $field->loadSubForm();
        $template->load('<form><field name="extra" type="text" label="Extra" /><field name="other" type="text" label="Other" /></form>');
        $template->setFieldAttribute('title', 'label', 'Changed');
        $template->removeField('other');

        foreach ($this->getRowForms($field) as $row) {
            $this->assertSame(['title', 'extra'], $this->getFieldNames($row));
            $this->assertSame('Changed', $row->getFieldAttribute('title', 'label'));
        }
    }

    /**
     * The rows which are shown because of the minimum have the changes too.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testMinimumRowsHaveTheChanges()
    {
        $field = $this->createField('minrows', 'multiple="true" min="2"', [['title' => 'One']]);

        $field->loadSubForm()->load('<form><field name="extra" type="text" label="Extra" /></form>');

        $rows = $this->getRowForms($field);

        $this->assertCount(2, $rows);

        foreach ($rows as $row) {
            $this->assertSame(['title', 'extra'], $this->getFieldNames($row));
        }
    }

    /**
     * Without changes the rows are built from the form of the field, with the control of the row.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testRowsWithoutChanges()
    {
        $field = $this->createField('unchanged', 'multiple="true"', [['title' => 'One'], ['title' => 'Two']]);

        $rows = $this->getRowForms($field);

        $this->assertCount(2, $rows);
        $this->assertSame(['title'], $this->getFieldNames($rows[0]));
        $this->assertSame('params[unchanged][unchanged0][title]', $rows[0]->getField('title')->name);
        $this->assertSame('params[unchanged][unchanged1][title]', $rows[1]->getField('title')->name);
        $this->assertSame('Two', $rows[1]->getValue('title'));
    }

    /**
     * A subform which is not repeatable has the changes too.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testSingleSubformHasTheChanges()
    {
        $field = $this->createField('singleform', '', ['title' => 'One', 'extra' => 'A']);

        $field->loadSubForm()->load('<form><field name="extra" type="text" label="Extra" /></form>');

        $rows = $this->getRowForms($field);

        $this->assertCount(1, $rows);
        $this->assertSame(['title', 'extra'], $this->getFieldNames($rows[0]));
        $this->assertSame('A', $rows[0]->getValue('extra'));
    }

    /**
     * The template and the rows are not the same form, so the values of a row are not in the template.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testRowsAreNotTheTemplate()
    {
        $field = $this->createField('nottemplate', 'multiple="true"', [['title' => 'One']]);

        $template = $field->loadSubForm();
        $rows     = $this->getRowForms($field);

        $this->assertNotSame($template, $rows[0]);
        $this->assertNull($template->getValue('title'));
    }

    /**
     * The form of a row which was prepared by name before is used, so changing a single row still works.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testPreparedRowFormIsUsed()
    {
        $field = $this->createField('preparedrow', 'multiple="true"', [['title' => 'One'], ['title' => 'Two']]);

        $template = $field->loadSubForm();
        $prepared = Form::getInstance($template->getName() . '1', $template->getXml()->asXML(), ['control' => 'params[preparedrow][preparedrow1]']);
        $prepared->load('<form><field name="onlysecond" type="text" label="Only second" /></form>');

        $rows = $this->getRowForms($field);

        $this->assertSame(['title'], $this->getFieldNames($rows[0]));
        $this->assertSame(['title', 'onlysecond'], $this->getFieldNames($rows[1]));
    }

    /**
     * The rows have the changes when the form of the field is loaded from a file.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testFormFromFileHasTheChanges()
    {
        $element = new \SimpleXMLElement(
            '<field name="fromfile" type="subform" multiple="true" formsource="plugins/system/redirect/form/excludes.xml" />'
        );

        $field = new SubformField();

        $this->assertTrue($field->setup($element, [['term' => 'one'], ['term' => 'two']], 'params'));

        $field->loadSubForm()->load('<form><field name="extra" type="text" label="Extra" /></form>');

        $rows = $this->getRowForms($field);

        $this->assertCount(2, $rows);

        foreach ($rows as $row) {
            $this->assertSame(['term', 'regexp', 'extra'], $this->getFieldNames($row));
        }

        $this->assertSame('two', $rows[1]->getValue('term'));
    }

    /**
     * Creates a form with a repeatable subform field inside the group "params", like the form of a plugin.
     *
     * @param   string  $name  The name of the subform field, it must be unique, because subforms are cached by name
     *
     * @return  Form
     *
     * @since   __DEPLOY_VERSION__
     */
    private function createGroupedForm(string $name): Form
    {
        $form = Factory::$container->get(FormFactoryInterface::class)->createForm('grouped' . $name, ['control' => 'jform']);

        $form->load(
            '<form><fields name="params"><fieldset name="basic">'
            . '<field name="' . $name . '" type="subform" multiple="true">'
            . '<form><field name="title" type="text" label="Title" /></form>'
            . '</field></fieldset></fields></form>'
        );

        // Like a plugin does it in onContentPrepareForm
        $field = $form->getField($name, 'params');

        $this->assertInstanceOf(SubformField::class, $field);

        $field->loadSubForm()->load('<form><field name="extra" type="text" label="Extra" /></form>');

        return $form;
    }

    /**
     * The values of a field which was added to a subform are kept when the data of the form is filtered,
     * if the subform field is in a group.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testFilterKeepsAddedFieldOfSubformInGroup()
    {
        $form = $this->createGroupedForm('filterrows');

        $data = ['params' => ['filterrows' => [
            'filterrows0' => ['title' => 'One', 'extra' => 'A'],
            'filterrows1' => ['title' => 'Two', 'extra' => 'B'],
        ]]];

        $this->assertSame($data, $form->filter($data));
    }

    /**
     * Data which is not in the subform is still removed when the data of the form is filtered.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testFilterRemovesUnknownFieldOfSubformInGroup()
    {
        $form = $this->createGroupedForm('filterunknown');

        $filtered = $form->filter(['params' => ['filterunknown' => ['filterunknown0' => ['title' => 'One', 'extra' => 'A', 'unknown' => 'X']]]]);

        $this->assertSame(['title' => 'One', 'extra' => 'A'], $filtered['params']['filterunknown']['filterunknown0']);
    }

    /**
     * Without a value there are no rows, only the template for the add button.
     *
     * @param   mixed  $value  The value of the field
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('emptyValueProvider')]
    public function testNoValueNoRows($value)
    {
        $field = $this->createField('norows' . md5(serialize($value)), 'multiple="true"', $value);

        $this->assertCount(0, $this->getRowForms($field));
    }

    /**
     * Data provider for testNoValueNoRows
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function emptyValueProvider(): array
    {
        return [
            'null'  => [null],
            'array' => [[]],
        ];
    }
}
