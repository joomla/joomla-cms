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
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for \Joomla\CMS\Filter\InputFilter.
 *
 * This covers only what the CMS adds on top of the filter package: the stripping of supplementary
 * unicode characters, the sanitising of base64 encoded SVGs in attributes, the punycode conversion
 * of mailto links, the instance cache and the check of uploaded files. The general cleaning matrix
 * belongs to the tests of the filter package and is deliberately not repeated here.
 *
 * @package     Joomla.UnitTest
 * @subpackage  Filter
 * @since       6.2.0
 */
#[TestDox('The CMS input filter')]
class InputFilterTest extends UnitTestCase
{
    /**
     * A four byte character, which is what the stripping is aimed at.
     *
     * @var    string
     * @since  __DEPLOY_VERSION__
     */
    private const EMOJI = "\u{1F600}";

    /**
     * The character the stripping puts in its place.
     *
     * @var    string
     * @since  __DEPLOY_VERSION__
     */
    private const REPLACEMENT = "\xE2\xAF\x91";

    /**
     * An SVG carrying both a script element and an event handler.
     *
     * @var    string
     * @since  __DEPLOY_VERSION__
     */
    private const DANGEROUS_SVG = '<svg xmlns="http://www.w3.org/2000/svg">'
        . '<script>alert(1)</script>'
        . '<circle cx="5" cy="5" r="4" onload="steal()"/>'
        . '</svg>';

    /**
     * The directory the uploaded fixture files are written into, created on first use.
     *
     * @var    string|null
     * @since  __DEPLOY_VERSION__
     */
    private $directory;

    /**
     * Empties the instance cache, which is keyed by the constructor arguments and shared with the
     * rest of the suite.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function setUp(): void
    {
        parent::setUp();

        (new \ReflectionProperty(InputFilter::class, 'instances'))->setValue(null, []);
    }

    /**
     * Removes the uploaded fixture files.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function tearDown(): void
    {
        if ($this->directory !== null && is_dir($this->directory)) {
            foreach (glob($this->directory . '/*') ?: [] as $file) {
                unlink($file);
            }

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
        if ($this->directory === null) {
            $this->directory = sys_get_temp_dir() . '/joomla-unittest-' . uniqid();

            mkdir($this->directory);
        }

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
     * Decodes the SVG out of an attribute the filter has produced.
     *
     * @param   string  $attribute  The attribute
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    private function decodeSvg(string $attribute): string
    {
        $this->assertMatchesRegularExpression('/base64,(.*)"/U', $attribute);

        preg_match('/base64,(.*)"/U', $attribute, $matches);

        return base64_decode($matches[1]);
    }

    /**
     * Runs an image with the given source attribute through the html filter.
     *
     * @param   string  $attribute  The source attribute
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    private function cleanImage(string $attribute): string
    {
        // The img element and its src attribute have to survive the filter package before the SVG handling can run
        $filter = new InputFilter(['img'], ['src'], 0, 0);

        return $filter->clean('<img ' . $attribute . '>', 'html');
    }

    /**
     * Builds an image source attribute around an SVG.
     *
     * @param   string  $svg  The SVG
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    private function svgAttribute(string $svg): string
    {
        return 'src="data:image/svg+xml;base64,' . base64_encode($svg) . '"';
    }

    /**
     * Tests that the script element and the event handler inside an embedded SVG are removed and the drawing survives.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('removes scripts and event handlers from an embedded SVG and keeps the drawing')]
    public function testDangerousPartsAreRemovedFromAnEmbeddedSvg(): void
    {
        $svg = $this->decodeSvg($this->cleanImage($this->svgAttribute(self::DANGEROUS_SVG)));

        $this->assertStringNotContainsString('script', $svg);
        $this->assertStringNotContainsString('alert', $svg);
        $this->assertStringNotContainsString('onload', $svg);
        $this->assertStringNotContainsString('steal', $svg);
        $this->assertStringContainsString('<circle', $svg);
        $this->assertStringContainsString('r="4"', $svg);
    }

    /**
     * Tests that an SVG with nothing dangerous in it comes through intact.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('lets a harmless embedded SVG through')]
    public function testHarmlessSvgSurvives(): void
    {
        $harmless = '<svg xmlns="http://www.w3.org/2000/svg"><rect width="10" height="10"/></svg>';

        $svg = $this->decodeSvg($this->cleanImage($this->svgAttribute($harmless)));

        $this->assertStringContainsString('<rect', $svg);
        $this->assertStringContainsString('width="10"', $svg);
    }

    /**
     * Tests that an SVG written with single quotes is sanitised too.
     *
     * The filter package normalises the quoting of every attribute before the SVG handling runs, so
     * a single quoted data uri reaches it in the double quoted form its pattern expects.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('sanitises an embedded SVG which was written with single quotes')]
    public function testSingleQuotedSvgIsAlsoSanitised(): void
    {
        $attribute = "src='data:image/svg+xml;base64," . base64_encode(self::DANGEROUS_SVG) . "'";

        $svg = $this->decodeSvg($this->cleanImage($attribute));

        $this->assertStringNotContainsString('script', $svg);
        $this->assertStringNotContainsString('onload', $svg);
    }

    /**
     * Tests that an attribute without a data uri is left as it was.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('leaves an attribute without a data uri alone')]
    public function testAttributeWithoutADataUriIsUnchanged(): void
    {
        $this->assertSame('<img src="plain.jpg" />', $this->cleanImage('src="plain.jpg"'));
    }

    /**
     * Tests that a four byte character is replaced when the stripping is switched on.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('replaces a four byte character when the stripping is on')]
    public function testFourByteCharacterIsReplaced(): void
    {
        $filter = new InputFilter([], [], 0, 0, 1, 1);

        $this->assertSame('hi ' . self::REPLACEMENT . ' there', $filter->clean('hi ' . self::EMOJI . ' there'));
    }

    /**
     * Tests that a four byte character is left alone when the stripping is off.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('keeps a four byte character when the stripping is off')]
    public function testFourByteCharacterIsKeptByDefault(): void
    {
        $filter = new InputFilter([], [], 0, 0, 1, 0);

        $this->assertSame('hi ' . self::EMOJI . ' there', $filter->clean('hi ' . self::EMOJI . ' there'));
    }

    /**
     * Tests that the stripping reaches into nested arrays and into the properties of an object.
     *
     * The stripping itself hands an object back untouched, but clean() walks into the object and
     * cleans every property on its own, so the properties are stripped all the same.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('replaces four byte characters inside arrays and objects')]
    public function testStrippingReachesIntoArraysAndObjects(): void
    {
        $filter = new InputFilter([], [], 0, 0, 1, 1);

        $this->assertSame(
            ['a' => self::REPLACEMENT, 'b' => ['c' => self::REPLACEMENT]],
            $filter->clean(['a' => self::EMOJI, 'b' => ['c' => self::EMOJI]])
        );

        $object = (object) ['property' => 'x' . self::EMOJI];

        $this->assertSame($object, $filter->clean($object), 'The object itself is handed back');
        $this->assertSame('x' . self::REPLACEMENT, $object->property);
    }

    /**
     * Tests that the instance cache hands back the same object for the same arguments.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('caches an instance per set of arguments')]
    public function testInstancesAreCachedPerArguments(): void
    {
        $this->assertSame(InputFilter::getInstance(), InputFilter::getInstance());
        $this->assertNotSame(InputFilter::getInstance(), InputFilter::getInstance([], [], 0, 0, 1, 1));
    }

    /**
     * Provides uploaded files, the options of the check and whether the file counts as safe.
     *
     * Note the option which turns off the content check for a forbidden extension is spelled
     * "fobidden_ext_in_content" in the source. The spelling is part of the public interface, so a
     * caller has to use it as it is.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function isSafeFileProvider(): array
    {
        return [
            // A forbidden extension anywhere in the name; the name is split on every dot
            'a php file'               => ['payload.php', 'some content', [], false],
            'a double extension'       => ['payload.php.txt', 'some content', [], false],
            'a trailing php extension' => ['payload.txt.php', 'some content', [], false],
            'upper case'               => ['payload.PHP', 'some content', [], false],
            'a phar archive'           => ['payload.phar', 'some content', [], false],
            'a cgi script'             => ['payload.cgi', 'some content', [], false],
            'a server parsed page'     => ['payload.shtml', 'some content', [], false],

            // The first part of the name is dropped as the base name, so "php" has no extension left to check
            'a name which is only a forbidden extension' => ['php', 'some content', [], true],

            'an ordinary file'             => ['holiday.jpg', 'not really an image', [], true],
            'a null byte in the name'      => ["holiday\0.jpg", 'some content', [], false],
            'php code in the content'      => ['holiday.jpg', 'GIF89a <?php echo 1; ?>', [], false],
            'a halt compiler marker'       => ['holiday.jpg', 'GIF89a __HALT_COMPILER()', [], false],
            'a short tag in a text file'   => ['notes.txt', 'something <? here', [], false],
            'a short tag in an image'      => ['holiday.jpg', 'something <? here', [], true],
            'an archive naming a php file' => ['archive.zip', 'this archive holds a .php file', [], false],

            // The individual checks can be switched off
            'php code with the tag check off' => [
                'holiday.jpg',
                'GIF89a <?php echo 1; ?>',
                ['php_tag_in_content' => false],
                true,
            ],
            'an archive naming a php file with the content check off' => [
                'archive.zip',
                'this archive holds a .php file',
                ['fobidden_ext_in_content' => false],
                true,
            ],
        ];
    }

    /**
     * Tests the check of a single uploaded file.
     *
     * @param   string  $name      The name the file was uploaded under
     * @param   string  $content   What is in it
     * @param   array   $options   The options of the check
     * @param   bool    $expected  Whether the file counts as safe
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('isSafeFileProvider')]
    #[TestDox('decides whether an uploaded file is safe')]
    public function testIsSafeFile(string $name, string $content, array $options, bool $expected): void
    {
        $this->assertSame($expected, InputFilter::isSafeFile($this->upload($name, $content), $options));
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

    /**
     * Provides texts with and without mailto links and the result of the punycode conversion.
     *
     * @return  array
     *
     * @since   6.2.0
     */
    public static function emailToPunycodeProvider(): array
    {
        return [
            'ascii address is unchanged' => ['<a href="mailto:test@example.com">x</a>', '<a href="mailto:test@example.com">x</a>'],
            'ascii address with query'   => ['<a href="mailto:test@example.com?subject=a">x</a>', '<a href="mailto:test@example.com?subject=a">x</a>'],
            'utf-8 domain is converted'  => ['<a href="mailto:test@exämple.com">x</a>', '<a href="mailto:test@xn--exmple-cua.com">x</a>'],
            'utf-8 domain with query'    => ['<a href="mailto:test@exämple.com?subject=a">x</a>', '<a href="mailto:test@xn--exmple-cua.com?subject=a">x</a>'],
            'sub domain is converted'    => ['<a href="mailto:test@mail.exämple.com">x</a>', '<a href="mailto:test@mail.xn--exmple-cua.com">x</a>'],
            'umlaut domain is converted' => ['<a href="mailto:test@müller.de">x</a>', '<a href="mailto:test@xn--mller-kva.de">x</a>'],
            'every address is converted' => [
                '<a href="mailto:a@ä.de">1</a><a href="mailto:b@ö.de">2</a>',
                '<a href="mailto:a@xn--4ca.de">1</a><a href="mailto:b@xn--nda.de">2</a>',
            ],
            'plain text is unchanged'           => ['plain text here', 'plain text here'],
            'text without mailto is unchanged'  => ['Contact test@exämple.com today', 'Contact test@exämple.com today'],
            'unterminated address is unchanged' => ['"mailto:test@exämple.com', '"mailto:test@exämple.com'],
        ];
    }

    /**
     * Tests that the domains of mailto links are converted to punycode and everything else is left alone.
     *
     * @param   string  $input     The text to filter
     * @param   string  $expected  The expected result
     *
     * @return  void
     *
     * @since   6.2.0
     */
    #[DataProvider('emailToPunycodeProvider')]
    #[TestDox('Test that emailToPunycode converts mailto addresses and leaves everything else alone')]
    public function testEmailToPunycode(string $input, string $expected): void
    {
        $this->assertSame($expected, (new InputFilter())->emailToPunycode($input));
    }

    /**
     * Tests that the punycode conversion runs in linear time for long runs of dots.
     *
     * @return  void
     *
     * @since   6.2.0
     */
    #[TestDox('Test that emailToPunycode runs in linear time for long runs of dots')]
    public function testEmailToPunycodeLongDotRun(): void
    {
        $filter = new InputFilter();
        $input  = '"mailto:a@' . str_repeat('.', 400000);

        $start  = microtime(true);
        $result = $filter->emailToPunycode($input);
        $time   = microtime(true) - $start;

        $this->assertSame($input, $result);
        // A quadratic pattern needs many seconds for this input, a linear one a few milliseconds
        $this->assertLessThan(1.0, $time);
    }

    /**
     * Tests that the punycode conversion runs in linear time for many repeated mailto prefixes.
     *
     * @return  void
     *
     * @since   6.2.1
     */
    #[TestDox('Test that emailToPunycode runs in linear time for many repeated mailto prefixes')]
    #[RunInSeparateProcess]
    public function testEmailToPunycodeRepeatedPrefix(): void
    {
        // With JIT the quadratic case aborts early (JIT stack limit), without JIT it runs for seconds.
        // Own process: PHP caches the compiled pattern, so pcre.jit must be off before its first use.
        ini_set('pcre.jit', '0');

        $filter = new InputFilter();
        $input  = str_repeat('"mailto:', 12500) . 'a@b.c';

        $start  = microtime(true);
        $result = $filter->emailToPunycode($input);
        $time   = microtime(true) - $start;

        $this->assertSame($input, $result);
        $this->assertLessThan(1.0, $time);
    }
}
