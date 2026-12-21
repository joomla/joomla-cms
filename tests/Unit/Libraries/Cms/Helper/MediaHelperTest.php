<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Helper
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Helper;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Component\ComponentRecord;
use Joomla\CMS\Factory;
use Joomla\CMS\Helper\MediaHelper;
use Joomla\CMS\Language\Language;
use Joomla\Registry\Registry;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for MediaHelper.
 *
 * @package     Joomla.UnitTest
 * @subpackage  Helper
 *
 * @since       6.2.1
 */
#[TestDox('The MediaHelper')]
class MediaHelperTest extends UnitTestCase
{
    /**
     * Resets the component parameters seeded by a test.
     *
     * @return  void
     *
     * @since   6.2.1
     */
    protected function tearDown(): void
    {
        $this->setMediaParams(null);

        parent::tearDown();
    }

    /**
     * File names that pass with the default com_media parameters.
     *
     * @return  array
     *
     * @since   6.2.1
     */
    public static function allowedFileNameProvider(): array
    {
        return [
            'simple image'         => ['x.gif'],
            'upper case extension' => ['x.GIF'],
            'dots in the name'     => ['holiday.2026.gif'],
            'document'             => ['report.final.pdf'],
        ];
    }

    /**
     * File names that are refused with the default com_media parameters.
     *
     * @return  array
     *
     * @since   6.2.1
     */
    public static function refusedFileNameProvider(): array
    {
        return [
            'no extension'             => ['image'],
            'empty extension'          => ['image.'],
            'executable extension'     => ['x.php'],
            'php before gif'           => ['x.php.gif'],
            'upper case php'           => ['x.PHP.gif'],
            'phtml before jpg'         => ['x.phtml.jpg'],
            'executable in the middle' => ['x.tar.php.png'],
            'blocked media executable' => ['x.js.png'],
            'not an allowed extension' => ['x.zip'],
        ];
    }

    /**
     * @param   string  $fileName  The file name
     *
     * @return  void
     *
     * @since   6.2.1
     */
    #[DataProvider('allowedFileNameProvider')]
    #[TestDox('accepts the file name $fileName')]
    public function testCheckFileNameAcceptsAllowedNames(string $fileName)
    {
        $this->setMediaParams(new Registry());

        $this->assertTrue(MediaHelper::checkFileName($fileName));
    }

    /**
     * @param   string  $fileName  The file name
     *
     * @return  void
     *
     * @since   6.2.1
     */
    #[DataProvider('refusedFileNameProvider')]
    #[TestDox('refuses the file name $fileName')]
    public function testCheckFileNameRefusesNames(string $fileName)
    {
        $this->setMediaParams(new Registry());

        $this->assertFalse(MediaHelper::checkFileName($fileName));
    }

    /**
     * @return  void
     *
     * @since   6.2.1
     */
    #[TestDox('accepts a buried executable extension only when it is explicitly allowed')]
    public function testCheckFileNameHonoursAllowedExecutables()
    {
        $this->setMediaParams(new Registry());

        $this->assertFalse(MediaHelper::checkFileName('x.js.gif'));
        $this->assertTrue(MediaHelper::checkFileName('x.js.gif', 'com_media', ['js']));
        $this->assertFalse(MediaHelper::checkFileName('x.php.js.gif', 'com_media', ['js']));
    }

    /**
     * @return  void
     *
     * @since   6.2.1
     */
    #[TestDox('uses the configured allowed and ignored extensions of the component')]
    public function testCheckFileNameUsesComponentParameters()
    {
        $this->setMediaParams(new Registry(['restrict_uploads_extensions' => 'gif', 'ignore_extensions' => 'foo']));

        $this->assertTrue(MediaHelper::checkFileName('x.gif'));
        $this->assertTrue(MediaHelper::checkFileName('x.foo'));
        $this->assertFalse(MediaHelper::checkFileName('x.jpg'));
        $this->assertFalse(MediaHelper::checkFileName('x.php.foo'));
    }

    /**
     * File names and their sanitized form for each combination of the File Name Format and Unicode File Names options.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function sanitizeFileNameProvider(): array
    {
        $original = ['filename_format' => 'original', 'unicode_filenames' => 0];
        $unicode  = ['filename_format' => 'original', 'unicode_filenames' => 1];
        $url      = ['filename_format' => 'url', 'unicode_filenames' => 1];
        $urlAscii = ['filename_format' => 'url', 'unicode_filenames' => 0];

        return [
            // As Uploaded without Unicode, the defaults for an updated site
            'as uploaded: spaces and capitals are kept' => [$original, 'My Holiday Photo 2025.JPG', 'My Holiday Photo 2025.jpg'],
            'as uploaded: underscores are kept'         => [$original, 'my_holiday__photo.jpg', 'my_holiday__photo.jpg'],
            'as uploaded: special characters'           => [$original, 'report (final) & copy!.pdf', 'report final copy.pdf'],
            'as uploaded: repeated white space'         => [$original, "  a \t b  .png", 'a b.png'],
            'as uploaded: accents are transliterated'   => [$original, 'Café Crème.jpg', 'Cafe Creme.jpg'],
            'as uploaded: leading dot'                  => [$original, '.hidden.jpg', 'hidden.jpg'],
            'as uploaded: double dots'                  => [$original, 'a..b.jpg', 'a.b.jpg'],
            'as uploaded: path separators'              => [$original, '../etc/passwd.jpg', 'etcpasswd.jpg'],
            'as uploaded: leading underscore is kept'   => [$original, '_MG_1234.JPG', '_MG_1234.jpg'],
            'as uploaded: outer separators are kept'    => [$original, ' -draft_ .jpg', '-draft_.jpg'],
            'as uploaded: dot before an underscore'     => [$original, '._photo.jpg', '_photo.jpg'],
            'as uploaded: nothing usable left'          => [$original, '!!!.jpg', null],
            'as uploaded: only separators'              => [$original, '_-_.jpg', null],
            // As Uploaded with Unicode
            'unicode: cyrillic is kept'                => [$unicode, 'Запрос Фото.png', 'Запрос Фото.png'],
            'unicode: leading underscore is kept'      => [$unicode, '_Фото.png', '_Фото.png'],
            'unicode: decomposed accents are composed' => [$unicode, "Cafe\u{0301}.jpg", 'Café.jpg'],
            // URL-Friendly with Unicode, the defaults for a new installation
            'url: spaces and capitals'  => [$url, 'My Holiday Photo 2025.JPG', 'my-holiday-photo-2025.jpg'],
            'url: underscores'          => [$url, 'my_holiday__photo.jpg', 'my-holiday-photo.jpg'],
            'url: special characters'   => [$url, 'report (final) & copy!.pdf', 'report-final-copy.pdf'],
            'url: repeated separators'  => [$url, '  a -- b  .png', 'a-b.png'],
            'url: cyrillic is kept'     => [$url, 'Запрос Фото.png', 'запрос-фото.png'],
            'url: arabic is kept'       => [$url, 'صورة جديدة.png', 'صورة-جديدة.png'],
            'url: accents are kept'     => [$url, 'Café Crème.jpg', 'café-crème.jpg'],
            'url: no extension'         => [$url, 'Read Me', 'read-me'],
            'url: extension is cleaned' => [$url, 'photo.J P G', 'photo.jpg'],
            'url: leading underscore'   => [$url, '_MG_1234.JPG', 'mg-1234.jpg'],
            'url: nothing usable left'  => [$url, '!!!.jpg', null],
            // URL-Friendly without Unicode
            'url ascii: accents are transliterated' => [$urlAscii, 'Café Crème.jpg', 'cafe-creme.jpg'],
        ];
    }

    /**
     * @param   array    $options   The Media Manager options
     * @param   string   $fileName  The file name to sanitize
     * @param   ?string  $expected  The expected result, null for a generated fallback name
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('sanitizeFileNameProvider')]
    #[TestDox('sanitizes the file name "$fileName"')]
    public function testSanitizeFileName(array $options, string $fileName, ?string $expected)
    {
        $params = new Registry($options);
        $result = MediaHelper::sanitizeFileName($fileName, $params);

        if ($expected === null) {
            $this->assertMatchesRegularExpression('/^file-[0-9a-f]{8}\.jpg$/', $result);
        } else {
            $this->assertSame($expected, $result);
        }

        // Sanitizing a sanitized name doesn't change it, the model and the adapter both sanitize
        $this->assertSame($result, MediaHelper::sanitizeFileName($result, $params));
    }

    /**
     * File systems limit a file name to 255 bytes, a letter outside ASCII takes two to four of them.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('shortens a name that is too long for the file system and keeps the extension')]
    public function testSanitizeFileNameShortensLongNames()
    {
        $params = new Registry(['filename_format' => 'url', 'unicode_filenames' => 1]);

        // 251 bytes are left for the name: 125 Cyrillic letters of two bytes, 83 Chinese characters of three bytes
        $this->assertSame(str_repeat('я', 125) . '.jpg', MediaHelper::sanitizeFileName(str_repeat('я', 200) . '.jpg', $params));
        $this->assertSame(str_repeat('中', 83) . '.jpg', MediaHelper::sanitizeFileName(str_repeat('中', 100) . '.jpg', $params));

        // A name that fits is not changed
        $this->assertSame(str_repeat('a', 251) . '.jpg', MediaHelper::sanitizeFileName(str_repeat('a', 251) . '.jpg', $params));

        // The shortened name doesn't end with a separator, so it stays the same when it is sanitized again
        $result = MediaHelper::sanitizeFileName(str_repeat('a', 250) . ' b.jpg', $params);
        $this->assertSame(str_repeat('a', 250) . '.jpg', $result);
        $this->assertSame($result, MediaHelper::sanitizeFileName($result, $params));
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('treats an unknown file name format as As Uploaded')]
    public function testSanitizeFileNameWithUnknownFormat()
    {
        $this->assertSame('My Photo.jpg', MediaHelper::sanitizeFileName('My Photo.JPG', new Registry(['filename_format' => 'foo'])));
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('transliterates other scripts when Unicode file names are disabled')]
    public function testSanitizeFileNameTransliteratesOtherScripts()
    {
        if (!\function_exists('transliterator_transliterate')) {
            $this->markTestSkipped('The intl extension is needed to transliterate Cyrillic');
        }

        $this->assertSame('zapros.png', MediaHelper::sanitizeFileName('запрос.png', new Registry(['filename_format' => 'url'])));
    }

    /**
     * File::makeSafe() transliterated with intl before this option existed. The transliterator of the
     * active language may lower case the name, as ru-RU does, so it only gets what intl couldn't convert.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('transliterates like before and independent of the language of the user')]
    public function testSanitizeFileNameTransliteratesLikeBefore()
    {
        if (!\function_exists('transliterator_transliterate')) {
            $this->markTestSkipped('The intl extension is needed to transliterate like File::makeSafe()');
        }

        $language = $this->createStub(Language::class);
        $language->method('getTransliterator')->willReturn(static fn (string $value): string => mb_strtolower($value));

        $application = $this->createStub(CMSApplication::class);
        $application->method('getLanguage')->willReturn($language);

        $previous             = Factory::$application;
        Factory::$application = $application;

        try {
            $params = new Registry(['filename_format' => 'original', 'unicode_filenames' => 0]);

            $this->assertSame('Angstrom Strasse.jpg', MediaHelper::sanitizeFileName('Ångström Straße.jpg', $params));
            $this->assertSame('Zapros Foto.png', MediaHelper::sanitizeFileName('Запрос Фото.png', $params));
            $this->assertSame('My Holiday Photo 2025.jpg', MediaHelper::sanitizeFileName('My Holiday Photo 2025.JPG', $params));
        } finally {
            Factory::$application = $previous;
        }
    }

    /**
     * An updated site has no stored values for the options, so the Media options form shows the defaults
     * from config.xml. Those must match the behaviour before the options existed, otherwise saving the
     * Media options would change how uploaded files are named.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('keeps the previous behaviour in the Media options form when no value is stored, as on an updated site')]
    public function testOptionsFormDefaultsKeepPreviousBehaviour()
    {
        $config = simplexml_load_file(JPATH_ADMINISTRATOR . '/components/com_media/config.xml');

        $this->assertSame('original', (string) $config->xpath('//field[@name="filename_format"]')[0]['default']);
        $this->assertSame('0', (string) $config->xpath('//field[@name="unicode_filenames"]')[0]['default']);
    }

    /**
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function installationSqlProvider(): array
    {
        return [
            'MySQL'      => ['installation/sql/mysql/base.sql'],
            'PostgreSQL' => ['installation/sql/postgresql/base.sql'],
        ];
    }

    /**
     * @param   string  $file  The installation SQL file, relative to the root
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('installationSqlProvider')]
    #[TestDox('uses URL-friendly Unicode file names for a new installation in $file')]
    public function testNewInstallationsUseUrlFriendlyUnicodeFileNames(string $file)
    {
        $sql   = file_get_contents(JPATH_ROOT . '/' . $file);
        $found = preg_match("/'com_media', 'component', 'com_media',[^\\n]*?'(\\{[^\\n]*?\\})'/", $sql, $matches);

        $this->assertSame(1, $found, 'The com_media row was not found in ' . $file);

        $params = json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('url', $params['filename_format'] ?? null);
        $this->assertSame('1', $params['unicode_filenames'] ?? null);
    }

    /**
     * File names, contents and whether canUpload() accepts them.
     *
     * The content of a .jpg file is appended to a valid JPEG, other files consist of the content only
     * and are checked with their extension allowed and without the MIME check, so that only the content scan decides.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function uploadContentProvider(): array
    {
        return [
            'clean image'                    => ['image.jpg', '', true],
            'PHP tag after the image'        => ['image.jpg', '<?php echo 1;', false],
            'phar stub after the image'      => ['image.jpg', '__HALT_COMPILER(); ?>', false],
            'XMP packet after the image'     => ['image.jpg', '<?xpacket begin="" id="W5M0MpCehiHzreSzNTczkc9d"?>', true],
            'XML prolog in a text file'      => ['notes.txt', '<?xml version="1.0"?>', true],
            'short echo tag in a text file'  => ['notes.txt', '<?= 1 ?>', true],
            'PHP tag in a text file'         => ['notes.txt', '<?php echo 1;', false],
            'script file name in an archive' => ['archive.zip', 'PK tool.py my.plugin.xml', true],
            'PHP tag in an archive'          => ['archive.zip', 'PK <?php echo 1;', false],
        ];
    }

    /**
     * @param   string   $name      The file name
     * @param   string   $content   The content, for a .jpg file appended to a valid JPEG
     * @param   boolean  $expected  Whether the upload is accepted
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('uploadContentProvider')]
    #[TestDox('scans the content of an upload for PHP code and phar stubs')]
    public function testCanUploadScansTheContent(string $name, string $content, bool $expected)
    {
        $isImage = str_ends_with($name, '.jpg');
        $bytes   = '';

        if ($isImage) {
            $image = imagecreatetruecolor(4, 4);

            ob_start();
            imagejpeg($image);
            $bytes = ob_get_clean();
        }

        $tmpName = tempnam(sys_get_temp_dir(), 'jmedia');
        file_put_contents($tmpName, $bytes . $content);

        $messages = [];
        $app      = $this->createStub(CMSApplication::class);
        $app->method('enqueueMessage')->willReturnCallback(
            function ($message) use (&$messages) {
                $messages[] = $message;
            }
        );

        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnArgument(0);

        $languageProperty     = new \ReflectionProperty(Factory::class, 'language');
        $previousLanguage     = $languageProperty->getValue();
        $previousApplication  = Factory::$application;
        Factory::$application = $app;
        $languageProperty->setValue(null, $language);

        $this->setMediaParams(new Registry($isImage ? [] : ['restrict_uploads' => 0, 'restrict_uploads_extensions' => 'txt,zip']));

        try {
            $result = (new MediaHelper())->canUpload(
                ['name' => $name, 'size' => filesize($tmpName), 'tmp_name' => $tmpName]
            );
        } finally {
            unlink($tmpName);

            Factory::$application = $previousApplication;
            $languageProperty->setValue(null, $previousLanguage);
        }

        $this->assertSame($expected, $result);
        $this->assertSame($expected ? [] : ['JLIB_MEDIA_ERROR_WARNIEXSS'], $messages);
    }

    /**
     * Seeds the com_media parameters so ComponentHelper never queries the database.
     *
     * @param   ?Registry  $params  The parameters, null resets the component cache
     *
     * @return  void
     *
     * @since   6.2.1
     */
    private function setMediaParams(?Registry $params): void
    {
        $components = new \ReflectionProperty(ComponentHelper::class, 'components');

        if ($params === null) {
            $components->setValue(null, []);

            return;
        }

        $record = new ComponentRecord(['option' => 'com_media', 'enabled' => 1]);
        $record->setParams($params);

        $components->setValue(null, ['com_media' => $record]);
    }
}
