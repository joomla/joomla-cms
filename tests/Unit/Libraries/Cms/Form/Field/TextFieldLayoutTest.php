<?php

/**
 * @package        Joomla.UnitTest
 * @subpackage     Form
 *
 * @copyright      (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Form\Field;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Test class for the layout of the text field.
 *
 * @package     Joomla.UnitTest
 * @subpackage  Form
 * @since       __DEPLOY_VERSION__
 */
class TextFieldLayoutTest extends \PHPUnit\Framework\TestCase
{
    /**
     * Test data for the testValueAttribute method
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function dataValueAttribute(): array
    {
        return [
            'string'                   => ['Joomla', 'Joomla'],
            'empty string'             => ['', ''],
            'zero'                     => ['0', '0'],
            'html is escaped'          => ['<b>"x"</b>', '&lt;b&gt;&quot;x&quot;&lt;/b&gt;'],
            'array of two values'      => [['First value', 'Second value'], 'First value, Second value'],
            'array of one value'       => [['Only value'], 'Only value'],
            'empty array'              => [[], ''],
            'html in array is escaped' => [['<i>a</i>', 'b'], '&lt;i&gt;a&lt;/i&gt;, b'],
        ];
    }

    /**
     * Tests that the value attribute is rendered, also when the stored value is an array.
     *
     * @param   mixed   $value     The value of the field
     * @param   string  $expected  The expected content of the value attribute
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('dataValueAttribute')]
    public function testValueAttribute($value, string $expected): void
    {
        $html = $this->renderLayout([
            'autocomplete'  => '',
            'autofocus'     => false,
            'class'         => '',
            'description'   => '',
            'disabled'      => false,
            'hint'          => '',
            'id'            => 'jform_test',
            'name'          => 'jform[test]',
            'onchange'      => '',
            'readonly'      => false,
            'required'      => false,
            'size'          => '',
            'spellcheck'    => true,
            'dataAttribute' => '',
            'dirname'       => '',
            'addonBefore'   => '',
            'addonAfter'    => '',
            'options'       => [],
            'charcounter'   => false,
            'value'         => $value,
        ]);

        $this->assertStringContainsString('value="' . $expected . '"', $html);
    }

    /**
     * Renders the layout of the text field.
     *
     * @param   array  $displayData  The data for the layout
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    private function renderLayout(array $displayData): string
    {
        ob_start();

        try {
            include JPATH_ROOT . '/layouts/joomla/form/field/text.php';

            return ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }
}
