<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Media
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Plugin\Fields\Media;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\Registry\Registry;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for the Media (Document) custom field layout.
 *
 * @since  6.2.1
 */
#[TestDox('The Media (Document) field layout')]
class DocumentLayoutTest extends UnitTestCase
{
    /**
     * Relative paths of files created for a test.
     *
     * @var    string[]
     * @since  __DEPLOY_VERSION__
     */
    private $createdFiles = [];

    /**
     * @return  void
     *
     * @since   6.2.1
     */
    protected function setUp(): void
    {
        parent::setUp();

        // Text::_() resolves the language through the Factory; return the default download label.
        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnCallback(
            static function ($string) {
                if ($string === 'JLIB_FORM_FIELD_PARAM_ACCESSIBLEMEDIA_PARAMS_LINKTEXT_DEFAULT_VALUE') {
                    return 'Download {filename}';
                }

                return $string;
            }
        );
        (new \ReflectionProperty(Factory::class, 'language'))->setValue(null, $language);
    }

    /**
     * @return  void
     *
     * @since   6.2.1
     */
    protected function tearDown(): void
    {
        foreach ($this->createdFiles as $relativePath) {
            $absolutePath = JPATH_SITE . '/' . $relativePath;

            if (is_file($absolutePath)) {
                unlink($absolutePath);
            }
        }

        $this->createdFiles = [];

        (new \ReflectionProperty(Factory::class, 'language'))->setValue(null, null);

        parent::tearDown();
    }

    /**
     * @return  void
     *
     * @since   6.2.1
     */
    #[TestDox('renders a download link for a local file whose stored path encodes spaces as %20')]
    public function testRendersLocalFileWithEncodedSpaces()
    {
        $this->createLocalFile('files/my document.pdf');

        $html = $this->renderLayout([
            'file'     => 'files/my%20document.pdf',
            'linktext' => 'Download {filename}',
        ]);

        $this->assertStringContainsString('href="files/my%20document.pdf"', $html);
        $this->assertStringContainsString('>Download my document.pdf</a>', $html);
        $this->assertStringNotContainsString('my%20document.pdf</a>', $html);
    }

    /**
     * @return  void
     *
     * @since   6.2.1
     */
    #[TestDox('renders a download link for a local file whose name has no spaces')]
    public function testRendersLocalFileWithoutSpaces()
    {
        $this->createLocalFile('files/mydocument.pdf');

        $html = $this->renderLayout([
            'file'     => 'files/mydocument.pdf',
            'linktext' => 'Download {filename}',
        ]);

        $this->assertStringContainsString('href="files/mydocument.pdf"', $html);
        $this->assertStringContainsString('>Download mydocument.pdf</a>', $html);
    }

    /**
     * @return  void
     *
     * @since   6.2.1
     */
    #[TestDox('uses the default link text and decoded filename when linktext is omitted')]
    public function testUsesDefaultLinkTextWithDecodedFilename()
    {
        $this->createLocalFile('files/my document.pdf');

        $html = $this->renderLayout([
            'file' => 'files/my%20document.pdf',
        ]);

        $this->assertStringContainsString('>Download my document.pdf</a>', $html);
    }

    /**
     * @return  void
     *
     * @since   6.2.1
     */
    #[TestDox('still finds a local file when the stored value includes the media adapter fragment')]
    public function testRendersLocalFileWithAdapterFragment()
    {
        $this->createLocalFile('files/my document.pdf');

        $html = $this->renderLayout([
            'file'     => 'files/my%20document.pdf#joomlaImage://local-files/my document.pdf',
            'linktext' => 'Download {filename}',
        ]);

        $this->assertNotSame('', $html);
        $this->assertStringContainsString('href="files/my%20document.pdf#joomlaImage://local-files/my document.pdf"', $html);
    }

    /**
     * @return  void
     *
     * @since   6.2.1
     */
    #[TestDox('renders nothing when the local file is missing')]
    public function testRendersNothingWhenLocalFileIsMissing()
    {
        $html = $this->renderLayout([
            'file'     => 'files/missing%20document.pdf',
            'linktext' => 'Download {filename}',
        ]);

        $this->assertSame('', $html);
    }

    /**
     * @return  void
     *
     * @since   6.2.1
     */
    #[TestDox('does not treat an encoded traversal sequence as a parent directory')]
    public function testDoesNotDecodeEncodedTraversalSequences()
    {
        $html = $this->renderLayout([
            'file'     => 'files/%2e%2e/index.php',
            'linktext' => 'Download {filename}',
        ]);

        $this->assertSame('', $html);
    }

    /**
     * Creates a throw-away file under the site root.
     *
     * @param   string  $relativePath  Path relative to the site root
     *
     * @return  void
     *
     * @since   6.2.1
     */
    private function createLocalFile(string $relativePath): void
    {
        $absolutePath = JPATH_SITE . '/' . $relativePath;
        $directory    = \dirname($absolutePath);

        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        file_put_contents($absolutePath, '%PDF-1.4');
        $this->createdFiles[] = $relativePath;
    }

    /**
     * Renders the document field layout.
     *
     * @param   array  $value  The field value
     *
     * @return  string
     *
     * @since   6.2.1
     */
    private function renderLayout(array $value): string
    {
        $field       = (object) ['value' => $value];
        $fieldParams = new Registry();

        ob_start();
        include JPATH_PLUGINS . '/fields/media/tmpl/document.php';

        return (string) ob_get_clean();
    }
}
