<?php

/**
 * @package        Joomla.UnitTest
 * @subpackage     SubformField
 *
 * @copyright      (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Form\Field;

use Joomla\CMS\Form\Field\AccessiblemediaField;
use Joomla\CMS\Form\Field\SubformField;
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
     * Tests which layout renders the label and the control group of the field.
     *
     * @param   string  $attributes  The attributes of the field element
     * @param   string  $expected    The expected render layout
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('renderLayoutProvider')]
    public function testRenderLayout(string $attributes, string $expected)
    {
        $field = new SubformField();

        $this->assertTrue($field->setup(new \SimpleXMLElement('<field name="test" type="subform" ' . $attributes . ' />'), null));
        $this->assertSame($expected, $this->getRenderLayout($field));
    }

    /**
     * Data provider for testRenderLayout
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function renderLayoutProvider(): array
    {
        return [
            'default layout'                => ['', 'joomla.form.renderfieldset'],
            'custom layout'                 => ['layout="joomla.form.field.subform.repeatable-table"', 'joomla.form.renderfieldset'],
            'repeatable'                    => ['multiple="true"', 'joomla.form.renderfield'],
            'repeatable with custom layout' => ['multiple="true" layout="joomla.form.field.subform.repeatable-grid"', 'joomla.form.renderfield'],
        ];
    }

    /**
     * Tests that the media field keeps the normal control group.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testAccessiblemediaKeepsRenderLayout()
    {
        $field = new AccessiblemediaField();

        $this->assertTrue($field->setup(new \SimpleXMLElement('<field name="test" type="accessiblemedia" />'), '{"imagefile":"","alt_text":""}'));
        $this->assertSame('joomla.form.renderfield', $this->getRenderLayout($field));
    }

    /**
     * Gets the layout which renders the control group of the field.
     *
     * @param   SubformField  $field  The field
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    private function getRenderLayout(SubformField $field): string
    {
        $property = new \ReflectionProperty($field, 'renderLayout');

        return $property->getValue($field);
    }
}
