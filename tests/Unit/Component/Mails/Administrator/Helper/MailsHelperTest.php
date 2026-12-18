<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  com_mails
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Component\Mails\Administrator\Helper;

use Joomla\CMS\Language\Language;
use Joomla\Component\Mails\Administrator\Helper\MailsHelper;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * Test class for the com_mails helper
 *
 * @package     Joomla.UnitTest
 * @subpackage  com_mails
 * @since       __DEPLOY_VERSION__
 */
#[CoversMethod(MailsHelper::class, 'loadTranslationFiles')]
class MailsHelperTest extends UnitTestCase
{
    /**
     * The translations are loaded into every language object, also when the extension was
     * already loaded into another language object before.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testLoadTranslationFilesIntoDifferentLanguageObjects()
    {
        $german  = $this->createLanguage('de-DE');
        $english = $this->createLanguage('en-GB');
        $other   = $this->createLanguage('en-GB');

        $german->expects($this->atLeastOnce())->method('load');
        $english->expects($this->atLeastOnce())->method('load');
        $other->expects($this->atLeastOnce())->method('load');

        MailsHelper::loadTranslationFiles('com_test_different', $german);
        MailsHelper::loadTranslationFiles('com_test_different', $english);
        MailsHelper::loadTranslationFiles('com_test_different', $other);
    }

    /**
     * The translations are loaded only once into the same language object.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testLoadTranslationFilesOnlyOnceIntoTheSameLanguageObject()
    {
        $language = $this->createLanguage('en-GB');

        // Loads the site and the administrator language file once
        $language->expects($this->exactly(2))->method('load');

        MailsHelper::loadTranslationFiles('com_test_same', $language);
        MailsHelper::loadTranslationFiles('com_test_same', $language);
    }

    /**
     * Creates a language mock for the given tag.
     *
     * @param   string  $tag  The language tag
     *
     * @return  Language&MockObject
     *
     * @since   __DEPLOY_VERSION__
     */
    private function createLanguage(string $tag): Language&MockObject
    {
        $language = $this->createMock(Language::class);
        $language->method('getTag')->willReturn($tag);
        $language->method('load')->willReturn(true);
        $language->method('hasKey')->willReturn(true);

        return $language;
    }
}
