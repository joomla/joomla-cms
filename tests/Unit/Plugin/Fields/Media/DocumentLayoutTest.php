<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Media
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Plugin\Fields\Media;

use Joomla\Registry\Registry;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for the Media (Document) custom field layout.
 *
 * @since  __DEPLOY_VERSION__
 */
#[TestDox('The Media (Document) field layout')]
class DocumentLayoutTest extends UnitTestCase
{
    /**
     * Site-relative directory that holds throw-away files for a test.
     *
     * @var    string
     * @since  __DEPLOY_VERSION__
     */
    private $relativeDir;

    /**
     * Absolute path of the throw-away directory used by a single test.
     *
     * @var    string
     * @since  __DEPLOY_VERSION__
     */
    private $absoluteDir;

    /**
     * Creates an isolated directory under the site root. The layout resolves
     * local files with is_file() against JPATH_SITE, so the fixture has to
     * live there.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->relativeDir = 'tmp/document-layout-' . bin2hex(random_bytes(4));
        $this->absoluteDir = JPATH_SITE . \DIRECTORY_SEPARATOR . str_replace('/', \DIRECTORY_SEPARATOR, $this->relativeDir);

        mkdir($this->absoluteDir, 0777, true);
    }

    /**
     * Removes the throw-away directory created in setUp().
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function tearDown(): void
    {
        if (is_dir($this->absoluteDir)) {
            foreach (glob($this->absoluteDir . \DIRECTORY_SEPARATOR . '*') ?: [] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }

            rmdir($this->absoluteDir);
        }

        parent::tearDown();
    }

    /**
     * Media Manager stores spaces as %20. The layout must decode that for the
     * filesystem lookup, otherwise is_file() fails and nothing is rendered.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('renders a download link when the stored local path encodes spaces as %20')]
    public function testRendersLocalFileWhenStoredPathEncodesSpaces()
    {
        $storedPath = $this->createLocalFile('my document.pdf');

        $this->assertFileExists($this->absoluteDir . \DIRECTORY_SEPARATOR . 'my document.pdf');
        $this->assertFileDoesNotExist($this->absoluteDir . \DIRECTORY_SEPARATOR . 'my%20document.pdf');

        $html = $this->renderLayout([
            'file'     => $storedPath,
            'linktext' => 'Download',
        ]);

        $this->assertNotSame('', $html);
        $this->assertStringContainsString('href="' . $storedPath . '"', $html);
        $this->assertStringContainsString('>Download</a>', $html);
    }

    /**
     * The {filename} placeholder must show the decoded file name. Without that
     * replacement the link still renders, but the visible text contains %20.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('replaces {filename} with the decoded file name')]
    public function testReplacesFilenamePlaceholderWithDecodedName()
    {
        $storedPath = $this->createLocalFile('my document.pdf');

        $this->assertFileExists($this->absoluteDir . \DIRECTORY_SEPARATOR . 'my document.pdf');
        $this->assertFileDoesNotExist($this->absoluteDir . \DIRECTORY_SEPARATOR . 'my%20document.pdf');

        $html = $this->renderLayout([
            'file'     => $storedPath,
            'linktext' => 'Download {filename}',
        ]);

        $this->assertStringContainsString('>Download my document.pdf</a>', $html);
        $this->assertStringNotContainsString('my%20document.pdf</a>', $html);
    }

    /**
     * Paths without spaces must keep working after the %20 decode was added.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('renders a download link for a local file whose name has no spaces')]
    public function testRendersLocalFileWithoutSpaces()
    {
        $storedPath = $this->createLocalFile('mydocument.pdf');

        $this->assertFileExists($this->absoluteDir . \DIRECTORY_SEPARATOR . 'mydocument.pdf');

        $html = $this->renderLayout([
            'file'     => $storedPath,
            'linktext' => 'Download {filename}',
        ]);

        $this->assertStringContainsString('href="' . $storedPath . '"', $html);
        $this->assertStringContainsString('>Download mydocument.pdf</a>', $html);
    }

    /**
     * Creates a throw-away file and returns the path Media Manager would store:
     * spaces encoded as %20, relative to the site root.
     *
     * @param   string  $fileName  File name, which may contain spaces
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    private function createLocalFile(string $fileName): string
    {
        file_put_contents($this->absoluteDir . \DIRECTORY_SEPARATOR . $fileName, '%PDF-1.4');

        return $this->relativeDir . '/' . str_replace(' ', '%20', $fileName);
    }

    /**
     * Renders the document field layout the same way FieldsPlugin does:
     * include the template with $field and $fieldParams in scope.
     *
     * @param   array  $value  The decoded field value
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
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
