<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Form
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Form\Field;

use Joomla\CMS\Application\CMSWebApplicationInterface;
use Joomla\CMS\Document\Document;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Field\TimeField;
use Joomla\CMS\Language\Language;
use Joomla\CMS\WebAsset\WebAssetManager;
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
     * Sets up a language that returns the language keys untranslated.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function setUp(): void
    {
        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnArgument(0);
        $language->method('getTag')->willReturn('en-GB');

        Factory::$language = $language;
    }

    /**
     * Resets the language and the application.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function tearDown(): void
    {
        Factory::$language    = null;
        Factory::$application = null;
    }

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
     * Field attributes, submitted values and the expected result of the validation:
     * true, or the language key of the error message.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function dataValidate(): array
    {
        $range     = 'min="08:00" max="18:00"';
        $overnight = 'min="22:00" max="06:00"';

        return [
            'within the range'             => [$range, '12:00', true],
            'equal to min'                 => [$range, '08:00', true],
            'equal to max with seconds'    => [$range, '18:00:00', true],
            'before min'                   => [$range, '06:59', 'JLIB_FORM_FIELD_INVALID_MIN_TIME'],
            'after max'                    => [$range, '18:00:01', 'JLIB_FORM_FIELD_INVALID_MAX_TIME'],
            'empty value'                  => [$range, '', true],
            'only min, later time'         => ['min="08:00"', '23:59', true],
            'only min, earlier time'       => ['min="08:00"', '07:59', 'JLIB_FORM_FIELD_INVALID_MIN_TIME'],
            'only max, later time'         => ['max="18:00"', '18:30', 'JLIB_FORM_FIELD_INVALID_MAX_TIME'],
            'past midnight, late evening'  => [$overnight, '23:00', true],
            'past midnight, early morning' => [$overnight, '05:59', true],
            'past midnight, day time'      => [$overnight, '12:00', 'JLIB_FORM_FIELD_INVALID_MIN_TIME'],
            'own message'                  => [$range . ' message="COM_EXAMPLE_TOO_EARLY"', '07:00', 'COM_EXAMPLE_TOO_EARLY'],
            'no min and max'               => ['', '03:00', true],
            'invalid min is ignored'       => ['min="8"', '03:00', true],
        ];
    }

    /**
     * Tests that the submitted time must be between min and max.
     *
     * @param   string       $attributes  The attributes of the field.
     * @param   string       $value       The submitted value.
     * @param   true|string  $expected    True, or the expected error message.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('dataValidate')]
    public function testValidate(string $attributes, string $value, true|string $expected): void
    {
        $field = new TimeField();
        $field->setup(new \SimpleXMLElement('<field name="testfield" type="time" ' . $attributes . ' />'), '');

        $result = $field->validate($value);

        if ($expected === true) {
            $this->assertTrue($result);

            return;
        }

        $this->assertInstanceOf(\UnexpectedValueException::class, $result);
        $this->assertSame($expected, $result->getMessage());
    }

    /**
     * Tests that with the filter SERVER_UTC the time is checked in the server time zone,
     * not in the UTC date and time the filter made of it.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testValidateWithServerUtcFilter(): void
    {
        $app = $this->createStub(CMSWebApplicationInterface::class);
        $app->method('get')->willReturnMap([['offset', null, 'Europe/Amsterdam']]);
        Factory::$application = $app;

        $field = new TimeField();
        $field->setup(new \SimpleXMLElement('<field name="testfield" type="time" min="08:00" filter="SERVER_UTC" />'), '');

        // 06:30 UTC is 07:30 in Amsterdam (UTC+1 in December)
        $this->assertInstanceOf(\UnexpectedValueException::class, $field->validate('2026-12-10 06:30:00'));

        // 07:30 UTC is 08:30 in Amsterdam
        $this->assertTrue($field->validate('2026-12-10 07:30:00'));
    }

    /**
     * Tests that the layout writes min, max and step as attributes of the time input,
     * and adds the validation of the range.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testLayoutWritesTimeLimits(): void
    {
        $assets = $this->createMock(WebAssetManager::class);
        $assets->expects($this->once())->method('__call')->with('useScript', ['field.time'])->willReturnSelf();
        $this->setDocumentAssets($assets);

        $html = $this->renderLayout(['min' => '08:00', 'max' => '18:00:30', 'step' => 900]);

        $this->assertStringContainsString('min="08:00"', $html);
        $this->assertStringContainsString('max="18:00:30"', $html);
        $this->assertStringContainsString('step="900"', $html);
        $this->assertStringContainsString('class="form-control validate-time-range"', $html);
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
        $assets = $this->createMock(WebAssetManager::class);
        $assets->expects($this->never())->method('__call');
        $this->setDocumentAssets($assets);

        $html = $this->renderLayout(['min' => null, 'max' => null, 'step' => null]);

        $this->assertStringNotContainsString('min=', $html);
        $this->assertStringNotContainsString('max=', $html);
        $this->assertStringNotContainsString('step=', $html);
        $this->assertStringNotContainsString('validate-time-range', $html);
    }

    /**
     * Sets an application with a document that uses the given web asset manager.
     *
     * @param   WebAssetManager  $assets  The web asset manager.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    private function setDocumentAssets(WebAssetManager $assets): void
    {
        $document = $this->createStub(Document::class);
        $document->method('getWebAssetManager')->willReturn($assets);

        $app = $this->createStub(CMSWebApplicationInterface::class);
        $app->method('getDocument')->willReturn($document);

        Factory::$application = $app;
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
