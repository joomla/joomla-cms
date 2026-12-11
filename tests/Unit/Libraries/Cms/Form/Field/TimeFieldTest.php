<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Form
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Form\Field;

use Joomla\CMS\Form\Field\TimeField;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Test class for TimeField.
 *
 * @package     Joomla.UnitTest
 * @subpackage  Form
 * @since       __DEPLOY_VERSION__
 */
class TimeFieldTest extends UnitTestCase
{
    /**
     * Min and max values from the form XML and the value the field should keep.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function dataTimeLimits(): array
    {
        return [
            'hours and minutes'          => ['08:00', '08:00'],
            'hours, minutes and seconds' => ['17:30:15', '17:30:15'],
            'surrounding whitespace'     => [' 09:15 ', '09:15'],
            'midnight'                   => ['00:00', '00:00'],
            'last minute of the day'     => ['23:59', '23:59'],
            'integer only'               => ['8', null],
            'hour without leading zero'  => ['8:00', null],
            'hour out of range'          => ['24:00', null],
            'minutes out of range'       => ['12:60', null],
            'seconds out of range'       => ['12:00:60', null],
            'twelve-hour notation'       => ['8:00 PM', null],
            'markup'                     => ['08:00" onfocus="alert(1)', null],
            'empty string'               => ['', null],
        ];
    }

    /**
     * Tests that min and max from the form XML are kept as time strings.
     *
     * @param   string       $limit     The min or max attribute in the form XML.
     * @param   string|null  $expected  The value the field should keep.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('dataTimeLimits')]
    public function testSetupKeepsValidTimeLimits(string $limit, ?string $expected): void
    {
        $field   = new TimeField();
        $element = new \SimpleXMLElement('<field name="testfield" type="time" />');
        $element->addAttribute('min', $limit);
        $element->addAttribute('max', $limit);

        $this->assertTrue($field->setup($element, ''));
        $this->assertSame($expected, $field->min);
        $this->assertSame($expected, $field->max);
    }

    /**
     * Tests that min and max set on the field object are kept as time strings.
     *
     * @param   string       $limit     The min or max value to set.
     * @param   string|null  $expected  The value the field should keep.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('dataTimeLimits')]
    public function testSetKeepsValidTimeLimits(string $limit, ?string $expected): void
    {
        $field = new TimeField();

        $field->min = $limit;
        $field->max = $limit;

        $this->assertSame($expected, $field->min);
        $this->assertSame($expected, $field->max);
    }

    /**
     * Tests that missing min, max and step attributes stay null.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testSetupWithoutLimits(): void
    {
        $field = new TimeField();

        $this->assertTrue($field->setup(new \SimpleXMLElement('<field name="testfield" type="time" />'), ''));
        $this->assertNull($field->min);
        $this->assertNull($field->max);
        $this->assertNull($field->step);
    }

    /**
     * Tests that step stays a number of seconds.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testStepIsAnInteger(): void
    {
        $field = new TimeField();

        $this->assertTrue($field->setup(new \SimpleXMLElement('<field name="testfield" type="time" step="900" />'), ''));
        $this->assertSame(900, $field->step);

        $field->step = '60';
        $this->assertSame(60, $field->step);
    }

    /**
     * Tests that the layout writes min, max and step as attributes of the time input.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testLayoutWritesTimeLimits(): void
    {
        $html = $this->renderLayout(['min' => '08:00', 'max' => '18:00:30', 'step' => 900]);

        $this->assertStringContainsString('min="08:00"', $html);
        $this->assertStringContainsString('max="18:00:30"', $html);
        $this->assertStringContainsString('step="900"', $html);
    }

    /**
     * Tests that the layout leaves out min, max and step when they are not set.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testLayoutWithoutTimeLimits(): void
    {
        $html = $this->renderLayout(['min' => null, 'max' => null, 'step' => null]);

        $this->assertStringNotContainsString('min=', $html);
        $this->assertStringNotContainsString('max=', $html);
        $this->assertStringNotContainsString('step=', $html);
    }

    /**
     * Renders the time field layout with the given data.
     *
     * @param   array  $data  The layout data to add to the defaults.
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    private function renderLayout(array $data): string
    {
        $displayData = array_merge(
            [
                'autofocus'     => false,
                'class'         => '',
                'dataAttribute' => '',
                'description'   => '',
                'disabled'      => false,
                'hint'          => '',
                'id'            => 'testfield',
                'name'          => 'testfield',
                'onchange'      => '',
                'readonly'      => false,
                'required'      => false,
                'value'         => '',
            ],
            $data
        );

        ob_start();
        include JPATH_ROOT . '/layouts/joomla/form/field/time.php';

        return ob_get_clean();
    }
}
