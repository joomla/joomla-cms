<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Filter
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Filter;

use Joomla\CMS\Filter\InputFilter;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for InputFilter::isSafeFile().
 *
 * The check reads the file, so every case writes a real one into the system temporary directory
 * and removes it again afterwards. It is kept in its own class because of that.
 *
 * @package     Joomla.UnitTest
 * @subpackage  Filter
 * @since       __DEPLOY_VERSION__
 */
#[TestDox('The uploaded file check')]
class InputFilterIsSafeFileTest extends UnitTestCase
{
    /**
     * The directory the fixture files are written into.
     *
     * @var    string
     * @since  __DEPLOY_VERSION__
     */
    private $directory;

    /**
     * Creates the fixture directory.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir() . '/joomla-unittest-' . uniqid();

        mkdir($this->directory);
    }

    /**
     * Removes the fixture directory.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }

        if (is_dir($this->directory)) {
            rmdir($this->directory);
        }

        parent::tearDown();
    }

    /**
     * Writes a fixture file and returns it in the shape an upload has.
     *
     * @param   string  $name     The name the file was uploaded under
     * @param   string  $content  What is in it
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    private function upload(string $name, string $content = 'some content'): array
    {
        // The name may carry characters which cannot be written to disk, so the two are kept apart
        $path = $this->directory . '/' . md5($name) . '.tmp';

        file_put_contents($path, $content);

        return [
            'name'     => $name,
            'tmp_name' => $path,
            'type'     => 'application/octet-stream',
            'error'    => 0,
            'size'     => \strlen($content),
        ];
    }

    /**
     * Names which must be refused because of their extension.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function dataForbiddenNames(): array
    {
        return [
            'a php file'               => ['payload.php'],
            'a double extension'       => ['payload.php.txt'],
            'a trailing php extension' => ['payload.txt.php'],
            'upper case'               => ['payload.PHP'],
            'a phar archive'           => ['payload.phar'],
            'a cgi script'             => ['payload.cgi'],
            'a server parsed page'     => ['payload.shtml'],
        ];
    }

    /**
     * Tests that a forbidden extension anywhere in the name is refused.
     *
     * The name is split on every dot, so burying the extension in the middle does not help.
     *
     * @param   string  $name  The uploaded name
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('dataForbiddenNames')]
    #[TestDox('refuses a forbidden extension anywhere in the name')]
    public function testForbiddenExtensionsAreRefused(string $name): void
    {
        $this->assertFalse(InputFilter::isSafeFile($this->upload($name)));
    }

    /**
     * Tests that an ordinary image is accepted.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('accepts an ordinary file')]
    public function testOrdinaryFileIsAccepted(): void
    {
        $this->assertTrue(InputFilter::isSafeFile($this->upload('holiday.jpg', 'not really an image')));
    }

    /**
     * Tests that a null byte in the name is refused.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('refuses a name with a null byte in it')]
    public function testNullByteInTheNameIsRefused(): void
    {
        $this->assertFalse(InputFilter::isSafeFile($this->upload("holiday\0.jpg")));
    }

    /**
     * Tests that php code in the content is refused whatever the file is called.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('refuses php code in the content')]
    public function testPhpInTheContentIsRefused(): void
    {
        $this->assertFalse(InputFilter::isSafeFile($this->upload('holiday.jpg', 'GIF89a <?php echo 1; ?>')));
    }

    /**
     * Tests that a halt compiler marker in the content is refused.
     *
     * It is what a phar archive starts its stub with, so an image carrying one is an archive in
     * disguise.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('refuses a halt compiler marker in the content')]
    public function testHaltCompilerInTheContentIsRefused(): void
    {
        $this->assertFalse(InputFilter::isSafeFile($this->upload('holiday.jpg', 'GIF89a __HALT_COMPILER()')));
    }

    /**
     * Tests that a short open tag only counts against the file types which could execute it.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('refuses a short open tag only in the file types which could run it')]
    public function testShortOpenTagIsOnlyRefusedForSomeTypes(): void
    {
        $this->assertFalse(InputFilter::isSafeFile($this->upload('notes.txt', 'something <? here')));
        $this->assertTrue(InputFilter::isSafeFile($this->upload('holiday.jpg', 'something <? here')));
    }

    /**
     * Tests that a forbidden extension mentioned in the content is refused.
     *
     * This is what stops an archive which carries a php file inside it.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('refuses a forbidden extension named inside the content')]
    public function testForbiddenExtensionInsideTheContentIsRefused(): void
    {
        $this->assertFalse(InputFilter::isSafeFile($this->upload('archive.zip', 'this archive holds a .php file')));
    }

    /**
     * Tests that php code split across the boundary of a read chunk is still found.
     *
     * The content is read in chunks and a short tail of the previous chunk is kept, so a marker
     * which straddles the boundary is not missed.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('finds php code which straddles the boundary of a read chunk')]
    public function testPhpAcrossAChunkBoundaryIsFound(): void
    {
        // The reader works in chunks of 128 KiB and keeps ten bytes of the previous one
        $content = str_repeat('A', 131070) . '<?php';

        $this->assertFalse(InputFilter::isSafeFile($this->upload('holiday.jpg', $content)));
    }

    /**
     * Tests that a file whose whole name is a forbidden extension is accepted.
     *
     * The name is split on the dots and the first part is dropped as the base name, so a file
     * called simply "php" has no extension left to check. This pins the current behaviour.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('accepts a file whose whole name is a forbidden extension')]
    public function testFileNamedOnlyAfterAnExtensionIsAccepted(): void
    {
        $this->assertTrue(InputFilter::isSafeFile($this->upload('php', 'some content')));
    }

    /**
     * Tests that the individual checks can be switched off.
     *
     * Note the option which turns off the content check for a forbidden extension is spelled
     * "fobidden_ext_in_content" in the source. The spelling is part of the public interface, so a
     * caller has to use it as it is.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('lets the individual checks be switched off')]
    public function testChecksCanBeSwitchedOff(): void
    {
        $archive = $this->upload('archive.zip', 'this archive holds a .php file');

        $this->assertFalse(InputFilter::isSafeFile($archive));
        $this->assertTrue(InputFilter::isSafeFile($archive, ['fobidden_ext_in_content' => false]));

        $script = $this->upload('holiday.jpg', 'GIF89a <?php echo 1; ?>');

        $this->assertFalse(InputFilter::isSafeFile($script));
        $this->assertTrue(InputFilter::isSafeFile($script, ['php_tag_in_content' => false]));
    }

    /**
     * Tests that a set of uploaded files is only safe when every one of them is.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('refuses a set of files when any one of them is unsafe')]
    public function testASetOfFilesIsOnlyAsSafeAsItsWorstMember(): void
    {
        $safe   = $this->upload('holiday.jpg', 'not really an image');
        $unsafe = $this->upload('payload.php', 'x');

        $both = [
            'name'     => [$safe['name'], $unsafe['name']],
            'tmp_name' => [$safe['tmp_name'], $unsafe['tmp_name']],
            'type'     => [$safe['type'], $unsafe['type']],
            'error'    => [$safe['error'], $unsafe['error']],
            'size'     => [$safe['size'], $unsafe['size']],
        ];

        $this->assertFalse(InputFilter::isSafeFile($both));
    }
}
