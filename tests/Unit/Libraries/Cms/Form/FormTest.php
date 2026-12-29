<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Form
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Form;

use Joomla\CMS\Form\Form;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Test class for Form.
 *
 * @package     Joomla.UnitTest
 * @subpackage  Form
 * @since       __DEPLOY_VERSION__
 */
class FormTest extends UnitTestCase
{
    private const BASE_XML = '<form><fieldset name="main">'
        . '<field name="imageurl" type="media" label="Top level"/>'
        . '</fieldset></form>';

    private const SUBFORM_XML = '<form><fieldset name="main">'
        . '<field name="responsive" type="subform" multiple="true"><form>'
        . '<field name="imageurl" type="media" label="Inside subform"/>'
        . '<field name="scale" type="text"/>'
        . '</form></field>'
        . '</fieldset></form>';

    /**
     * Data provider for the replace flag of Form::load().
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function replaceProvider(): array
    {
        return [
            'replace' => [true],
            'keep'    => [false],
        ];
    }

    /**
     * A field inside a loaded subform must not be merged with a top-level field of the same name.
     *
     * @param   bool  $replace  The replace flag passed to Form::load().
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('replaceProvider')]
    public function testLoadKeepsSubformFieldsWithTheNameOfAnExistingField(bool $replace): void
    {
        $form = new Form('test');
        $form->load(self::BASE_XML);

        $this->assertTrue($form->load(self::SUBFORM_XML, $replace));

        $xml = $form->getXml();

        $subformFields = array_map('strval', $xml->xpath('//field[@name="responsive"]/form/field/@name'));
        $this->assertSame(['imageurl', 'scale'], $subformFields);

        $topLevel = $xml->xpath('//field[@name="imageurl" and not(ancestor::field/form)]');
        $this->assertCount(1, $topLevel);
        $this->assertSame('Top level', (string) $topLevel[0]['label']);
    }

    /**
     * Fields selected by an XPath inside a subform must still be merged with fields of the same name.
     *
     * @param   bool  $replace  The replace flag passed to Form::load().
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('replaceProvider')]
    public function testLoadMergesFieldsSelectedInsideASubform(bool $replace): void
    {
        $form = new Form('test');
        $form->load(self::BASE_XML);

        $xml = '<form><field name="responsive" type="subform"><form><fieldset name="row">'
            . '<field name="imageurl" type="media"/>'
            . '</fieldset></form></field></form>';

        $this->assertTrue($form->load($xml, $replace, '//field/form/fieldset'));

        $this->assertCount(1, $form->getXml()->xpath('//field[@name="imageurl"]'));
    }
}
