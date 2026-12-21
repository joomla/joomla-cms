<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Form
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Form\Field;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Component\ComponentRecord;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Field\LanguageField;
use Joomla\CMS\Language\Language;
use Joomla\Registry\Registry;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Test class for LanguageField.
 *
 * @since  __DEPLOY_VERSION__
 */
#[CoversMethod(LanguageField::class, 'setup')]
class LanguageFieldTest extends UnitTestCase
{
    /**
     * Saved global application instance.
     *
     * @var    mixed
     * @since  __DEPLOY_VERSION__
     */
    private $savedApp;

    /**
     * Saved ComponentHelper::$components cache.
     *
     * @var    array
     * @since  __DEPLOY_VERSION__
     */
    private array $savedComponents = [];

    /**
     * Setup test environment.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->savedApp = Factory::$application;

        $ref                   = new \ReflectionProperty(ComponentHelper::class, 'components');
        $this->savedComponents = $ref->getValue();

        $record          = new ComponentRecord();
        $record->enabled = true;
        $record->setParams(new Registry(['site' => 'cs-CZ', 'administrator' => 'pl-PL']));
        $ref->setValue(null, ['com_languages' => $record]);
    }

    /**
     * Restore global state.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function tearDown(): void
    {
        Factory::$application = $this->savedApp;

        $ref = new \ReflectionProperty(ComponentHelper::class, 'components');
        $ref->setValue(null, $this->savedComponents);

        parent::tearDown();
    }

    /**
     * Data provider for symbolic and explicit language field values.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function getSetupValueData(): array
    {
        return [
            'active resolves active app language' => ['active', 'en-GB', 'en-GB'],
            'auto resolves active app language'   => ['auto', 'de-DE', 'de-DE'],
            'site resolves configured site lang'  => ['site', 'en-GB', 'cs-CZ'],
            'frontend resolves site lang'         => ['frontend', 'en-GB', 'cs-CZ'],
            'zero resolves site lang'             => ['0', 'en-GB', 'cs-CZ'],
            'admin resolves configured admin'     => ['admin', 'en-GB', 'pl-PL'],
            'administrator resolves admin'        => ['administrator', 'en-GB', 'pl-PL'],
            'backend resolves admin'              => ['backend', 'en-GB', 'pl-PL'],
            'one resolves admin'                  => ['1', 'en-GB', 'pl-PL'],
            'saved language tag is preserved'     => ['de-DE', 'en-GB', 'de-DE'],
            'empty default is preserved'          => ['', 'en-GB', ''],
            'wildcard is preserved'               => ['*', 'en-GB', '*'],
        ];
    }

    /**
     * Tests that LanguageField::setup() resolves symbolic defaults before layout data is collected.
     *
     * @param   string  $inputValue  Value passed into setup().
     * @param   string  $activeLang  Active application language tag.
     * @param   string  $expected    Expected resolved field value.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('getSetupValueData')]
    public function testSetupResolvesSymbolicValuesBeforeRender(string $inputValue, string $activeLang, string $expected): void
    {
        $language = $this->createStub(Language::class);
        $language->method('getTag')->willReturn($activeLang);

        $app = $this->createStub(CMSApplication::class);
        $app->method('getLanguage')->willReturn($language);

        Factory::$application = $app;

        $field = new class () extends LanguageField {
            public function exposeLayoutData(): array
            {
                return $this->collectLayoutData();
            }
        };

        $element = new \SimpleXMLElement('<field name="language" type="language" client="site" default="active" />');

        $this->assertTrue($field->setup($element, $inputValue, 'params'));
        $this->assertSame($expected, $field->__get('value'));
        $this->assertSame($expected, $field->exposeLayoutData()['value']);
    }
}
